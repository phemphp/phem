//! Reads the text of a Stimulus controller file: its class, its parent, its `static targets` and
//! its `static values`. The reader knows the forms of the source files (`static targets = [...]`)
//! and of the builds of the packages (`default_1.targets = [...]`). It does not run the code.

use regex::Regex;
use std::sync::LazyLock;

static CLASS: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"export\s+default\s+class\b(?:\s+\w+)?\s+extends\s+(\w+)").unwrap());
static TARGETS: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"(?:\bstatic\s+|\w\.)targets\s*=\s*\[").unwrap());
static VALUES: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"(?:\bstatic\s+|\w\.)values\s*=\s*\{").unwrap());
static TARGET: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"["']([\w-]+)["']"#).unwrap());
static PLAIN: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"^["']?(\w+)["']?\s*:\s*(String|Boolean|Number|Array|Object)$"#).unwrap());
static TYPED: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"(?s)^["']?(\w+)["']?\s*:\s*\{\s*type\s*:\s*(String|Boolean|Number|Array|Object)\b.*\}$"#).unwrap());

/// What a controller file declares. The offsets are byte offsets in the file.
#[derive(Debug, Default, PartialEq)]
pub struct Statics {
    /// The offset of `export default class`.
    pub class: Option<usize>,
    /// The parent class (not `Controller`) and the module of its import: `./menu_controller.js`.
    pub parent: Option<String>,
    /// The first paragraph of the doc comment of the class.
    pub doc: String,
    /// The names and the offsets of the targets.
    pub targets: Vec<(String, usize)>,
    /// The values: the name in kebab case (`swipe-direction`), the Stimulus type and the offset.
    pub values: Vec<(String, String, usize)>,
    /// The entries of `static values` that the reader does not know: `...positionValues()`.
    pub unknown: Vec<String>,
}

pub fn read(src: &str) -> Statics {
    let mut statics = Statics::default();

    if let Some(class) = CLASS.captures(src) {
        let at = class.get(0).unwrap().start();
        statics.class = Some(at);
        statics.doc = doc_before(&src[..at]);

        let parent = &class[1];
        if parent != "Controller" {
            let import = Regex::new(&format!(r#"import\s+{parent}\s+from\s+["']([^"']+)["']"#)).unwrap();
            statics.parent = import.captures(src).map(|m| m[1].to_string());
        }
    }

    if let Some(m) = TARGETS.find(src) {
        let open = m.end();
        let close = src[open..].find(']').map_or(src.len(), |i| open + i);
        for target in TARGET.captures_iter(&src[open..close]) {
            let name = target.get(1).unwrap();
            statics.targets.push((name.as_str().to_string(), open + name.start()));
        }
    }

    if let Some(m) = VALUES.find(src) {
        let open = m.end() - 1;
        for (at, entry) in entries(block(src, open)) {
            match PLAIN.captures(&entry).or_else(|| TYPED.captures(&entry)) {
                Some(m) => statics.values.push((kebab(&m[1]), m[2].to_string(), open + 1 + at)),
                None => statics.unknown.push(entry),
            }
        }
    }

    statics
}

/// The text of the block that starts at the `{` at `open`, without its braces. A block with no
/// end goes to the end of the text.
pub fn block(src: &str, open: usize) -> &str {
    let mut depth = 0;
    for (i, c) in src[open..].char_indices() {
        match c {
            '{' => depth += 1,
            '}' => {
                depth -= 1;
                if depth == 0 {
                    return &src[open + 1..open + i];
                }
            }
            _ => {}
        }
    }

    &src[(open + 1).min(src.len())..]
}

/// The entries of the text of an object literal, split at the commas of the top level, with the
/// offset of each one in the text. The comments do not count.
pub fn entries(body: &str) -> Vec<(usize, String)> {
    let mut list: Vec<(usize, String)> = vec![];
    let mut current = String::new();
    let mut start = None;
    let mut depth = 0;
    let mut quote = None;
    let mut chars = body.char_indices().peekable();

    let mut push = |current: &mut String, start: &mut Option<usize>| {
        if let Some(at) = start.take() {
            list.push((at, current.trim().to_string()));
        }

        current.clear();
    };

    while let Some((i, c)) = chars.next() {
        match (quote, c) {
            (Some(q), _) if c == q => quote = None,
            (Some(_), _) => {}
            (None, '/') if chars.peek().is_some_and(|(_, n)| *n == '/') => {
                while chars.next_if(|(_, n)| *n != '\n').is_some() {}
                continue;
            }
            (None, '/') if chars.peek().is_some_and(|(_, n)| *n == '*') => {
                let mut last = ' ';
                for (_, n) in chars.by_ref() {
                    if last == '*' && n == '/' {
                        break;
                    }

                    last = n;
                }

                continue;
            }
            (None, '"' | '\'' | '`') => quote = Some(c),
            (None, '(' | '{' | '[') => depth += 1,
            (None, ')' | '}' | ']') => depth -= 1,
            (None, ',') if depth == 0 => {
                push(&mut current, &mut start);
                continue;
            }
            _ => {}
        }

        if start.is_none() && !c.is_whitespace() {
            start = Some(i);
        }

        current.push(c);
    }

    push(&mut current, &mut start);

    list
}

/// `swipeDirection` → `swipe-direction`, as Stimulus names the attribute of a value.
pub fn kebab(name: &str) -> String {
    let mut out = String::new();
    for c in name.chars() {
        if c.is_ascii_uppercase() {
            out.push('-');
        }

        out.push(c.to_ascii_lowercase());
    }

    out
}

/// The first paragraph of the `/** ... */` comment at the end of `src`, without the tags.
fn doc_before(src: &str) -> String {
    let src = src.trim_end();
    let Some(body) = src.strip_suffix("*/") else { return String::new() };
    let Some(start) = body.rfind("/**") else { return String::new() };

    let mut paragraph = Vec::new();
    for line in body[start + 3..].lines() {
        let line = line.trim().trim_start_matches('*').trim();
        if line.starts_with('@') || (line.is_empty() && !paragraph.is_empty()) {
            break;
        }

        if !line.is_empty() {
            paragraph.push(line);
        }
    }

    paragraph.join(" ")
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn reads_a_source_file() {
        let src = "import { Controller } from '@hotwired/stimulus';\n\n/**\n * Copies text to the clipboard.\n *\n * More text.\n */\nexport default class extends Controller {\n    static targets = ['source', \"feedback\"];\n    static values = {\n        // The text.\n        text: String,\n        swipeDirection: { type: String, default: 'left' },\n        'max': Number,\n        ...positionValues(),\n    };\n}\n";
        let statics = read(src);

        assert_eq!(statics.class, src.find("export default"));
        assert_eq!(statics.parent, None);
        assert_eq!(statics.doc, "Copies text to the clipboard.");
        assert_eq!(statics.targets, [("source".to_string(), src.find("source").unwrap()), ("feedback".to_string(), src.find("feedback").unwrap())]);

        let values: Vec<(&str, &str, &str)> = statics.values.iter().map(|(n, t, at)| (n.as_str(), t.as_str(), &src[*at..*at + 4])).collect();
        assert_eq!(values, [("text", "String", "text"), ("swipe-direction", "String", "swip"), ("max", "Number", "'max")]);
        assert_eq!(statics.unknown, ["...positionValues()"]);
    }

    #[test]
    fn reads_the_parent_and_a_build() {
        let src = "import Menu from \"./menu_controller.js\";\nexport default class ContextMenu extends Menu {}\n";
        assert_eq!(read(src).parent.as_deref(), Some("./menu_controller.js"));
        assert_eq!(read(src).doc, "");

        let build = "class default_1 extends Controller {}\ndefault_1.targets = [\"canvas\"];\ndefault_1.values = { view: Object };\nexport { default_1 as default };\n";
        let statics = read(build);
        assert_eq!(statics.class, None);
        assert_eq!(statics.targets.iter().map(|t| t.0.as_str()).collect::<Vec<_>>(), ["canvas"]);
        assert_eq!(statics.values.iter().map(|v| (v.0.as_str(), v.1.as_str())).collect::<Vec<_>>(), [("view", "Object")]);
    }

    #[test]
    fn a_file_with_no_controller_has_no_statics() {
        assert_eq!(read("export function f() {}"), Statics::default());
        assert_eq!(read("static values = { open: Boolean"), Statics { values: vec![("open".into(), "Boolean".into(), 18)], ..Statics::default() });
    }
}
