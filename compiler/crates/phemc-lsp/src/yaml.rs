//! A small reader of YAML mappings, for the translation files and the Symfony config. It gives
//! the scalar values of the nested mappings, with their keys joined by `.`, as the Symfony
//! translator does. It skips the sequences, the flow collections, the anchors and the tags.

/// The scalar values of the mappings of `text`, in the order of the text: the full key and the
/// value.
pub fn flatten(text: &str) -> Vec<(String, String)> {
    let text = text.strip_prefix('\u{feff}').unwrap_or(text);
    let mut out: Vec<(String, String)> = Vec::new();
    let mut parents: Vec<(usize, String)> = Vec::new();
    let mut block: Option<Block> = None;
    // The indent of the key of the last scalar, and its index in `out`: a line with more indent
    // continues the scalar.
    let mut last: Option<(usize, usize)> = None;

    for line in text.lines() {
        let content = line.trim_start_matches(' ').trim_end();
        let indent = line.len() - line.trim_start_matches(' ').len();

        if let Some(b) = &mut block {
            if content.is_empty() || indent > b.indent {
                b.lines.push(line.trim_end().to_string());
                continue;
            }

            out.push(block.take().unwrap().value());
        }

        if content.is_empty() || content.starts_with('#') || content.starts_with("---") || content.starts_with('%') {
            continue;
        }

        // A line of a multi-line plain or quoted scalar.
        if let Some((_, i)) = last.filter(|(key_indent, _)| indent > *key_indent) {
            let more = content.trim_matches(['\'', '"']);
            out[i].1 = format!("{} {more}", out[i].1);
            continue;
        }

        last = None;
        while parents.last().is_some_and(|(i, _)| *i >= indent) {
            parents.pop();
        }

        if content == "-" || content.starts_with("- ") {
            continue;
        }

        let Some((key, rest)) = key(content) else { continue };

        let full = parents.iter().map(|(_, k)| k.as_str()).chain([key.as_str()]).collect::<Vec<_>>().join(".");
        let rest = rest.trim();

        if rest.is_empty() || rest.starts_with('#') {
            parents.push((indent, key));
            continue;
        }

        if let Some(style) = rest.chars().next().filter(|c| matches!(c, '|' | '>')) {
            block = Some(Block { key: full, indent, folded: style == '>', lines: vec![] });
            continue;
        }

        if rest.starts_with(['{', '[', '&', '*', '!']) {
            continue;
        }

        let value = if rest.starts_with(['\'', '"']) {
            match quoted(rest) {
                Some((value, _)) => value,
                None => rest.trim_matches(['\'', '"']).to_string(),
            }
        } else {
            rest.find(" #").map_or(rest, |p| &rest[..p]).trim_end().to_string()
        };

        out.push((full, value));
        last = Some((indent, out.len() - 1));
    }

    if let Some(b) = block {
        out.push(b.value());
    }

    out
}

/// A block scalar (`|` or `>`) and its lines.
struct Block {
    key: String,
    /// The indent of the key: the lines of the scalar have more indent.
    indent: usize,
    folded: bool,
    lines: Vec<String>,
}

impl Block {
    fn value(self) -> (String, String) {
        let indent = self.lines.iter().filter(|l| !l.is_empty()).map(|l| l.len() - l.trim_start_matches(' ').len()).min().unwrap_or(0);
        let lines: Vec<&str> = self.lines.iter().map(|l| l.get(indent..).unwrap_or("")).collect();

        let text = if self.folded {
            lines.iter().fold(String::new(), |text, l| match (text.is_empty(), l.is_empty()) {
                (_, true) => text + "\n",
                (true, false) => l.to_string(),
                (false, false) if text.ends_with('\n') => text + l,
                (false, false) => text + " " + l,
            })
        } else {
            lines.join("\n")
        };

        (self.key, text.trim_end().to_string())
    }
}

/// The key of a `key: value` line, and the text after the colon.
fn key(content: &str) -> Option<(String, &str)> {
    if content.starts_with(['\'', '"']) {
        let (key, rest) = quoted(content)?;
        let rest = rest.trim_start().strip_prefix(':')?;
        return (rest.is_empty() || rest.starts_with([' ', '\t'])).then_some((key, rest));
    }

    let bytes = content.as_bytes();
    let colon = (0..bytes.len()).find(|&i| bytes[i] == b':' && matches!(bytes.get(i + 1), None | Some(b' ' | b'\t')))?;
    let key = content[..colon].trim_end();
    if key.is_empty() || key.starts_with(['?', '#']) {
        return None;
    }

    Some((key.to_string(), &content[colon + 1..]))
}

/// A quoted string at the start of `text`, and the text after it.
fn quoted(text: &str) -> Option<(String, &str)> {
    let quote = text.chars().next()?;
    let mut value = String::new();
    let mut chars = text.char_indices().skip(1).peekable();

    while let Some((i, c)) = chars.next() {
        match c {
            '\'' if quote == '\'' => {
                if chars.peek().is_some_and(|(_, n)| *n == '\'') {
                    chars.next();
                    value.push('\'');
                } else {
                    return Some((value, &text[i + 1..]));
                }
            }
            '"' if quote == '"' => return Some((value, &text[i + 1..])),
            '\\' if quote == '"' => {
                let (_, e) = chars.next()?;
                match e {
                    'n' => value.push('\n'),
                    't' => value.push('\t'),
                    'r' => value.push('\r'),
                    '0' => value.push('\0'),
                    'u' | 'x' => {
                        let len = if e == 'u' { 4 } else { 2 };
                        let hex: String = (0..len).filter_map(|_| chars.next().map(|(_, h)| h)).collect();
                        value.extend(u32::from_str_radix(&hex, 16).ok().and_then(char::from_u32));
                    }
                    other => value.push(other),
                }
            }
            c => value.push(c),
        }
    }

    None
}

#[cfg(test)]
mod tests {
    use super::*;

    fn pairs(text: &str) -> Vec<(String, String)> {
        flatten(text)
    }

    fn p(k: &str, v: &str) -> (String, String) {
        (k.to_string(), v.to_string())
    }

    #[test]
    fn flatten_joins_the_nested_keys() {
        let text = "# Comment\ncart:\n    empty: Your cart is empty # a comment\n    total: 'Total: %amount%'\n    item:\n        one: \"One \\\"item\\\"\"\nsimple: yes\n";
        assert_eq!(pairs(text), [p("cart.empty", "Your cart is empty"), p("cart.total", "Total: %amount%"), p("cart.item.one", "One \"item\""), p("simple", "yes")]);
    }

    #[test]
    fn flatten_reads_the_quoted_keys_with_dots() {
        assert_eq!(pairs("'cart.empty': Empty\n\"a b\": 'It''s'\n"), [p("cart.empty", "Empty"), p("a b", "It's")]);
    }

    #[test]
    fn flatten_reads_the_block_scalars() {
        let text = "intro: |\n    Line one\n    Line two\nfolded: >-\n    Part one\n    part two\n\n    Next\nafter: x\n";
        assert_eq!(pairs(text), [p("intro", "Line one\nLine two"), p("folded", "Part one part two\nNext"), p("after", "x")]);
    }

    #[test]
    fn flatten_continues_a_multi_line_scalar() {
        assert_eq!(pairs("long: First part\n    second part\nnext: y\n"), [p("long", "First part second part"), p("next", "y")]);
    }

    #[test]
    fn flatten_skips_the_sequences_and_the_flow_collections() {
        let text = "framework:\n    default_locale: fr\n    translator:\n        paths:\n            - '%kernel.project_dir%/i18n'\n        fallbacks: [en]\n        default_path: '%kernel.project_dir%/translations'\n";
        assert_eq!(pairs(text), [p("framework.default_locale", "fr"), p("framework.translator.default_path", "%kernel.project_dir%/translations")]);
    }

    #[test]
    fn flatten_skips_a_byte_order_mark() {
        assert_eq!(pairs("\u{feff}cart:\n    empty: Empty\n"), [p("cart.empty", "Empty")]);
    }

    #[test]
    fn flatten_reads_a_url_as_a_value() {
        assert_eq!(pairs("link: https://example.com/a\n"), [p("link", "https://example.com/a")]);
    }
}
