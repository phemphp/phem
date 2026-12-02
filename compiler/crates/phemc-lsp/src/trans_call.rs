//! A Twig string that is a translation key: `'key'|trans`, `'key'|trans({}, 'admin')` and
//! `t('key')`, `t('key', {}, 'admin')`. It finds the string and its domain.

use regex::Regex;
use std::sync::LazyLock;

macro_rules! re {
    ($name:ident, $re:expr) => {
        static $name: LazyLock<Regex> = LazyLock::new(|| Regex::new($re).unwrap());
    };
}

re!(T_CALL, r"(?:^|[^\w.$])t\s*\(\s*$");
re!(TRANS_FILTER, r"^\s*\|\s*trans\b\s*(\()?");
re!(DEFAULT_DOMAIN, r#"\{%-?\s*trans_default_domain\s+(?:'([^']*)'|"([^"]*)")"#);
re!(NAMED_ARG, r"^(\w+)\s*(?::|=)");

/// The translation key string at the cursor.
#[derive(Debug, PartialEq)]
pub struct TransKey {
    /// The offset of the closing quote, or `None` when the string has no end yet.
    pub close: Option<usize>,
    /// The domain of the key. `None`: an expression gives the domain, so it can be any domain.
    pub domain: Option<String>,
}

/// The translation key string of the Twig code at `offset` of `text`. `literal` is the start of
/// the markup literal (the template), `start` is the offset after the Twig delimiter, and `quote`
/// is the offset of the open quote of the string.
pub fn trans_key(text: &str, literal: usize, start: usize, quote: usize, offset: usize) -> Option<TransKey> {
    let close = closing_quote(text, offset, text.as_bytes()[quote]);
    let after = close.map_or("", |c| &text[c + 1..]);

    let domain = if T_CALL.is_match(&text[start..quote]) {
        // `after` starts after the first argument, so the domain is the third item.
        domain_arg(&call_args(after), 2)
    } else {
        let m = TRANS_FILTER.captures(after)?;
        match m.get(1) {
            Some(paren) => domain_arg(&call_args(&after[paren.end()..]), 1),
            None => Arg::Missing,
        }
    };

    let domain = match domain {
        Arg::Missing => Some(default_domain(&text[literal.min(quote)..quote])),
        Arg::Literal(d) => Some(d),
        Arg::Expression => None,
    };

    Some(TransKey { close, domain })
}

/// The closing quote of the string, from `from` on. The Twig delimiter ends the search.
fn closing_quote(text: &str, from: usize, quote: u8) -> Option<usize> {
    let b = text.as_bytes();
    let mut i = from;
    while i < b.len() {
        match b[i] {
            b'\\' => i += 1,
            c if c == quote => return Some(i),
            b'}' | b'%' if b.get(i + 1) == Some(&b'}') => return None,
            _ => {}
        }

        i += 1;
    }

    None
}

/// The arguments of a call, from the text after its open parenthesis, up to its closing
/// parenthesis.
fn call_args(rest: &str) -> Vec<&str> {
    let b = rest.as_bytes();
    let mut args = vec![];
    let mut depth = 0usize;
    let mut quote = None;
    let mut arg_start = 0;
    let mut i = 0;

    while i < b.len() {
        let c = b[i];
        match quote {
            Some(_) if c == b'\\' => i += 1,
            Some(q) if c == q => quote = None,
            Some(_) => {}
            None => match c {
                b'\'' | b'"' => quote = Some(c),
                b'(' | b'[' | b'{' => depth += 1,
                b')' | b']' | b'}' if depth > 0 => depth -= 1,
                b',' if depth == 0 => {
                    args.push(rest[arg_start..i].trim());
                    arg_start = i + 1;
                }
                b')' => {
                    args.push(rest[arg_start..i].trim());
                    return args;
                }
                b']' | b'}' => break,
                _ => {}
            },
        }

        i += 1;
    }

    // A call with no closing parenthesis yet: its last argument ends at the Twig delimiter
    // (`}}`, `%}`, `-}}`, `~}}`).
    let last = rest[arg_start..i.min(rest.len())].trim().trim_end_matches(['-', '~', '%']).trim_end();
    if !last.is_empty() {
        args.push(last);
    }

    args
}

enum Arg {
    Missing,
    Literal(String),
    Expression,
}

/// The domain argument: the named argument `domain`, or the positional argument at `index`.
fn domain_arg(args: &[&str], index: usize) -> Arg {
    let named = args.iter().find_map(|a| named_arg(a).filter(|(name, _)| *name == "domain").map(|(_, value)| value));
    let positional = args.get(index).copied().filter(|a| named_arg(a).is_none());

    match named.or(positional).map(str::trim) {
        None | Some("" | "null") => Arg::Missing,
        Some(arg) => literal(arg).map_or(Arg::Expression, Arg::Literal),
    }
}

/// The name and the value of a named argument: `domain: 'admin'` or `domain = 'admin'`. A
/// comparison (`domain == 'a' ? ...`) is not a named argument.
fn named_arg(arg: &str) -> Option<(&str, &str)> {
    let c = NAMED_ARG.captures(arg)?;
    let end = c.get(0).unwrap().end();
    if arg[end..].starts_with('=') {
        return None;
    }

    Some((c.get(1).unwrap().as_str(), arg[end..].trim()))
}

/// The value of a string literal with no escape.
fn literal(arg: &str) -> Option<String> {
    let quote = arg.chars().next().filter(|c| matches!(c, '\'' | '"'))?;
    let inner = arg.strip_prefix(quote)?.strip_suffix(quote)?;

    (!inner.contains([quote, '\\'])).then(|| inner.to_string())
}

/// The domain of the last `{% trans_default_domain %}` before the string, or `messages`.
fn default_domain(before: &str) -> String {
    DEFAULT_DOMAIN.captures_iter(before).last().and_then(|c| c.get(1).or(c.get(2))).map_or_else(|| "messages".to_string(), |m| m.as_str().to_string())
}

#[cfg(test)]
mod tests {
    use super::*;

    /// The key at the cursor `‸` in the Twig code `code` (after `{{ `).
    fn key(code: &str) -> Option<TransKey> {
        let text = format!("{{{{ {}", code.replace('‸', ""));
        let offset = code.find('‸').unwrap() + 3;
        let quote = text[..offset].rfind(['\'', '"']).unwrap();
        trans_key(&text, 0, 2, quote, offset)
    }

    fn domain(code: &str) -> Option<String> {
        key(code).unwrap().domain
    }

    #[test]
    fn trans_key_finds_the_filter_and_its_domain() {
        assert_eq!(domain("'cart.‸'|trans }}"), Some("messages".into()));
        assert_eq!(domain("\"cart.‸\" | trans() }}"), Some("messages".into()));
        assert_eq!(domain("'user.‸'|trans({'%n%': n}, 'admin') }}"), Some("admin".into()));
        assert_eq!(domain("'user.‸'|trans({}, \"admin\", 'fr') }}"), Some("admin".into()));
        assert_eq!(domain("'user.‸'|trans(domain: 'admin') }}"), Some("admin".into()));
        assert_eq!(domain("'user.‸'|trans({}, null) }}"), Some("messages".into()));
        assert_eq!(domain("'user.‸'|trans({}, dom) }}"), None, "an expression");
    }

    #[test]
    fn trans_key_finds_the_t_function_and_its_domain() {
        assert_eq!(domain("t('cart.‸') }}"), Some("messages".into()));
        assert_eq!(domain("t('cart.‸', {'%n%': n}, 'admin') }}"), Some("admin".into()));
        assert_eq!(domain("t('cart.‸', domain: 'admin') }}"), Some("admin".into()));
        assert_eq!(domain("x|default(t('cart.‸')) }}"), Some("messages".into()));
    }

    #[test]
    fn trans_key_uses_the_default_domain_of_the_template() {
        let text = "{% trans_default_domain 'admin' %}<p>{{ 'a'|trans }}</p>";
        let quote = text.find("'a'").unwrap();
        assert_eq!(trans_key(text, 0, text.find("{{").unwrap() + 2, quote, quote + 1).unwrap().domain, Some("admin".into()));
    }

    #[test]
    fn trans_key_ignores_the_default_domain_of_another_template() {
        let text = "return <p>{% trans_default_domain 'admin' %}</p>;\nreturn <p>{{ 'a'|trans }}</p>;";
        let literal = text.rfind("<p>").unwrap();
        let quote = text.find("'a'").unwrap();
        assert_eq!(trans_key(text, literal, text.find("{{").unwrap() + 2, quote, quote + 1).unwrap().domain, Some("messages".into()));
    }

    #[test]
    fn trans_key_reads_an_expression_domain_with_a_colon_or_an_equal_sign() {
        assert_eq!(domain("'a‸'|trans({}, admin ? 'admin' : 'messages') }}"), None);
        assert_eq!(domain("'a‸'|trans({}, domain == 'a' ? 'a' : 'b') }}"), None);
        assert_eq!(domain("'a‸'|trans({}, locale: 'fr') }}"), Some("messages".into()), "another named argument");
        assert_eq!(domain("'a‸'|trans(domain = 'admin') }}"), Some("admin".into()));
    }

    #[test]
    fn trans_key_reads_the_last_argument_of_an_open_call() {
        assert_eq!(domain("'user.‸'|trans({}, 'admin' }}"), Some("admin".into()));
        assert_eq!(domain("'user.‸'|trans({}, 'admin' -}}"), Some("admin".into()));
        assert_eq!(domain("t('user.‸', {}, 'admin'"), Some("admin".into()));
    }

    #[test]
    fn trans_key_gives_the_closing_quote() {
        assert_eq!(key("'cart.‸empty'|trans }}").unwrap().close, Some(14));
        assert_eq!(key("t('cart.‸ }}").unwrap().close, None);
    }

    #[test]
    fn trans_key_needs_the_filter_or_the_function() {
        assert!(key("'cart.‸' }}").is_none());
        assert!(key("'cart.‸'|upper }}").is_none());
        assert!(key("'cart.‸'|translate }}").is_none());
        assert!(key("x.t('cart.‸') }}").is_none());
        assert!(key("'a' ~ 'b‸' }}").is_none());
    }
}
