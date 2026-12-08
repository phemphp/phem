//! The Twig items that the `getFilters()`, `getFunctions()` and `getTests()` methods of a Twig
//! extension declare: `new TwigFilter('money', [$this, 'formatMoney'], ['needs_environment' => true])`.
//!
//! The scan keeps the PHP method of the callable as a name (`App\Twig\AppRuntime::money`): the
//! index finds the method later, in this file or in the file of its class (a runtime).

use crate::app_index::TwigKind;
use crate::decl::{Class, Parsed};
use crate::types::resolve_name;
use regex::Regex;
use std::sync::LazyLock;

static NEW: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"\bnew\s+\\?(?:Twig\\)?Twig(Filter|Function|Test)\s*\(").unwrap());
static NAME: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"^\s*(?:'([^'\\]*)'|"([^"\\$]*)")\s*$"#).unwrap());
// `[$this, 'm']`, `[self::class, 'm']`, `[AppRuntime::class, 'm']`.
static ARRAY: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"^\[\s*(\$this|[\\\w]+::class)\s*,\s*['"](\w+)['"]\s*\]$"#).unwrap());
// `$this->m(...)`, `self::m(...)`, `Attributes::bind(...)`.
static FIRST_CLASS: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"^(\$this->|[\\\w]+::)(\w+)\(\s*\.\.\.\s*\)$").unwrap());
// `'App\Twig\AppRuntime::m'`.
static STRING: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"^['"]([\\\w]+)::(\w+)['"]$"#).unwrap());

/// A Twig item of a `new TwigFilter()`, `new TwigFunction()` or `new TwigTest()`.
#[derive(Clone, Debug, PartialEq)]
pub struct Declared {
    pub kind: TwigKind,
    pub name: String,
    /// The offset of the name, after the quote.
    pub offset: usize,
    /// The class and the name of the PHP method of the callable. `None` for a PHP function
    /// (`'abs'`), a closure, or no callable (a node class).
    pub method: Option<(String, String)>,
    /// The text of the options (`['needs_environment' => true]`), or empty.
    pub options: String,
}

/// Whether the code can declare a Twig item: the scan parses only these files.
pub fn may_declare(code: &str) -> bool {
    code.contains("TwigFilter") || code.contains("TwigFunction") || code.contains("TwigTest")
}

/// The Twig items of the `getFilters()`, `getFunctions()` and `getTests()` methods of the classes
/// of a parsed file.
pub fn declared(code: &str, parsed: &Parsed) -> Vec<Declared> {
    // The comments are spaces: a commented-out item is not an item. The offsets do not change.
    let code = &without_comments(code);

    let mut list = Vec::new();
    for class in &parsed.classes {
        for method in &class.methods {
            let Some((start, end)) = method.body else { continue };
            if !["getFilters", "getFunctions", "getTests"].iter().any(|m| m.eq_ignore_ascii_case(&method.name)) {
                continue;
            }

            let body = &code[start..end.min(code.len())];
            for m in NEW.captures_iter(body) {
                let kind = match &m[1] {
                    "Filter" => TwigKind::Filter,
                    "Function" => TwigKind::Function,
                    _ => TwigKind::Test,
                };

                let open = start + m.get(0).unwrap().end();
                let args = arguments(code, open);
                let Some(&(name_start, name_end)) = args.first() else { continue };
                let Some(name) = NAME.captures(&code[name_start..name_end]) else { continue };
                let literal = name.get(1).or_else(|| name.get(2)).unwrap();

                let method = args.get(1).and_then(|&(s, e)| callable_method(parsed, class, code[s..e].trim()));
                let options = args.get(2..).map_or(String::new(), |rest| rest.iter().map(|&(s, e)| code[s..e].trim()).collect::<Vec<_>>().join(", "));

                list.push(Declared { kind, name: literal.as_str().to_string(), offset: name_start + literal.start(), method, options });
            }
        }
    }

    list
}

/// The class and the name of the method of a callable. `$this`, `self` and `static` are the class
/// of the extension, and `parent` is its parent class.
fn callable_method(parsed: &Parsed, class: &Class, callable: &str) -> Option<(String, String)> {
    let (owner, method) = if let Some(m) = ARRAY.captures(callable) {
        (m[1].trim_end_matches("::class").to_string(), m[2].to_string())
    } else if let Some(m) = FIRST_CLASS.captures(callable) {
        (m[1].trim_end_matches("->").trim_end_matches("::").to_string(), m[2].to_string())
    } else if let Some(m) = STRING.captures(callable) {
        // `'App\\Twig\\AppRuntime::m'` is `App\Twig\AppRuntime::m` in PHP.
        (format!("\\{}", m[1].replace("\\\\", "\\").trim_start_matches('\\')), m[2].to_string())
    } else {
        return None;
    };

    let owner = match owner.to_ascii_lowercase().as_str() {
        "$this" | "self" | "static" => class.fqn.clone(),
        "parent" => resolve_name(parsed, class.extends.first()?)?,
        _ => resolve_name(parsed, &owner)?,
    };

    Some((owner, method))
}

/// The code with a space for each byte of a comment (`// `, `# `, `/* */`), and the same offsets.
/// A `#[` is an attribute, not a comment. A comment ends before a `?>`.
fn without_comments(code: &str) -> String {
    let mut bytes = code.as_bytes().to_vec();
    let mut i = 0;
    while i < bytes.len() {
        match bytes[i] {
            quote @ (b'\'' | b'"' | b'`') => {
                i += 1;
                while i < bytes.len() && bytes[i] != quote {
                    i += if bytes[i] == b'\\' { 2 } else { 1 };
                }
            }
            b'/' if bytes.get(i + 1) == Some(&b'*') => {
                let end = code[i + 2..].find("*/").map_or(bytes.len(), |e| i + 2 + e + 2);
                blank(&mut bytes, i, end);
                i = end;
                continue;
            }
            b'#' if bytes.get(i + 1) != Some(&b'[') => {
                i = blank_line(code, &mut bytes, i);
                continue;
            }
            b'/' if bytes.get(i + 1) == Some(&b'/') => {
                i = blank_line(code, &mut bytes, i);
                continue;
            }
            _ => {}
        }

        i += 1;
    }

    // Only ASCII bytes became spaces, so the code is still UTF-8.
    String::from_utf8(bytes).unwrap_or_else(|_| code.to_string())
}

/// Blanks a line comment that starts at `start`, and gives the offset of its end.
fn blank_line(code: &str, bytes: &mut [u8], start: usize) -> usize {
    let rest = &code[start..];
    let end = start + [rest.find('\n'), rest.find("?>")].into_iter().flatten().min().unwrap_or(rest.len());
    blank(bytes, start, end);

    end
}

/// Spaces in place of the bytes of a range, except the line breaks.
fn blank(bytes: &mut [u8], start: usize, end: usize) {
    let end = end.min(bytes.len());
    for b in &mut bytes[start..end] {
        if *b != b'\n' {
            *b = b' ';
        }
    }
}

/// The ranges of the arguments of a call: `open` is the offset after the `(`. The commas in
/// brackets and in strings do not split an argument.
fn arguments(code: &str, open: usize) -> Vec<(usize, usize)> {
    let bytes = code.as_bytes();
    let mut list = Vec::new();
    let mut depth = 0;
    let mut start = open;
    let mut i = open;
    while i < bytes.len() {
        match bytes[i] {
            quote @ (b'\'' | b'"') => {
                i += 1;
                while i < bytes.len() && bytes[i] != quote {
                    i += if bytes[i] == b'\\' { 2 } else { 1 };
                }
            }
            b'(' | b'[' | b'{' => depth += 1,
            b')' | b']' | b'}' if depth > 0 => depth -= 1,
            b')' => {
                if !code[start..i].trim().is_empty() {
                    list.push((start, i));
                }

                return list;
            }
            b',' if depth == 0 => {
                list.push((start, i));
                start = i + 1;
            }
            _ => {}
        }

        i += 1;
    }

    list
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::decl::parse;

    fn scan(code: &str) -> Vec<Declared> {
        declared(code, &parse(code))
    }

    #[test]
    fn reads_the_items_of_an_extension() {
        let code = r#"<?php
namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class AppExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('money', [$this, 'formatMoney'], ['needs_environment' => true]),
            new TwigFilter("slug", [AppRuntime::class, 'slug']),
            new TwigFilter('abs', 'abs'),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('initials', $this->initials(...)),
            new \Twig\TwigFunction('avatar', Avatar::render(...), ['is_safe' => ['html']]),
            new TwigFunction('legacy', 'App\Twig\AppRuntime::legacy'),
            new TwigFunction('node', null, ['node_class' => Node::class]),
        ];
    }

    public function other(): array
    {
        return [new TwigFunction('ignored', 'strlen')];
    }
}
"#;
        let list = scan(code);
        let summary: Vec<_> = list.iter().map(|d| (d.kind, d.name.as_str(), d.method.clone(), d.options.as_str())).collect();
        let method = |c: &str, m: &str| Some((c.to_string(), m.to_string()));
        assert_eq!(
            summary,
            [
                (TwigKind::Filter, "money", method("App\\Twig\\AppExtension", "formatMoney"), "['needs_environment' => true]"),
                (TwigKind::Filter, "slug", method("App\\Twig\\AppRuntime", "slug"), ""),
                (TwigKind::Filter, "abs", None, ""),
                (TwigKind::Function, "initials", method("App\\Twig\\AppExtension", "initials"), ""),
                (TwigKind::Function, "avatar", method("App\\Twig\\Avatar", "render"), "['is_safe' => ['html']]"),
                (TwigKind::Function, "legacy", method("App\\Twig\\AppRuntime", "legacy"), ""),
                (TwigKind::Function, "node", None, "['node_class' => Node::class]"),
            ]
        );
        assert_eq!(&code[list[0].offset..list[0].offset + 5], "money");
        assert_eq!(&code[list[1].offset..list[1].offset + 4], "slug");
    }

    #[test]
    fn a_comment_gives_no_item() {
        let code = r#"<?php
namespace App\Twig;

final class AppExtension extends BaseExtension
{
    public function getFilters(): array
    {
        return [
            // new TwigFilter('old', [$this, 'old']), don't use it
            # new TwigFilter('hash', 'strlen'),
            /* new TwigFilter('block', 'strlen'), */
            new TwigFilter('money', [$this, 'money'] /* it's money, (a) */, ['is_safe' => ['html']]),
            new TwigFilter('url', 'App\\Twig\\AppRuntime::url'),
            new TwigFilter('base', parent::base(...)),
            new TwigFilter('slash', '//'),
        ];
    }
}
"#;
        let list = scan(code);
        let summary: Vec<_> = list.iter().map(|d| (d.name.as_str(), d.method.clone(), d.options.as_str())).collect();
        let method = |c: &str, m: &str| Some((c.to_string(), m.to_string()));
        assert_eq!(
            summary,
            [
                ("money", method("App\\Twig\\AppExtension", "money"), "['is_safe' => ['html']]"),
                ("url", method("App\\Twig\\AppRuntime", "url"), ""),
                ("base", method("App\\Twig\\BaseExtension", "base"), ""),
                ("slash", None, ""),
            ]
        );
        assert_eq!(&code[list[0].offset..list[0].offset + 5], "money");
    }

    #[test]
    fn a_name_that_is_not_a_literal_gives_no_item() {
        let code = "<?php\nfinal class X\n{\n    public function getFunctions(): array\n    {\n        return [new TwigFunction(self::NAME, 'strlen'), new TwigFunction(\"a$b\", 'strlen')];\n    }\n}\n";
        assert!(scan(code).is_empty());
    }
}
