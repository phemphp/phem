//! The document highlight: the names in the current file of the declaration at the cursor. They
//! are the names that the rename changes ([`Usages::occurrences_in`]): the declaration, the tags,
//! the closing tags, the imports, the PHP names, the Twig names and the Twig handlers.
//!
//! The declaration and an assignment of a property or a prop in the PHP code
//! (`$this->count = 1`, `++$count`) write the value. The other names read it: also an attribute
//! of a tag (`<Card title="Hello" />`).

use crate::classes::Index;
use crate::references::{target_at, DeclKind, Usages};
use crate::scanner::{scan, Context};

/// A name to highlight: its byte range, and whether it writes the value.
#[derive(Clone, Debug, PartialEq)]
pub struct Highlight {
    pub range: (usize, usize),
    pub write: bool,
}

/// The names to highlight in the current source of `index`, in the order of the text. Empty
/// when no declaration is at `offset`.
pub fn highlights(usages: &Usages, index: &Index, offset: usize) -> Vec<Highlight> {
    let Some(target) = target_at(index, offset) else { return Vec::new() };

    let file = &index.current.file;
    let text = index.current.text.as_str();
    let variable = matches!(target.kind, DeclKind::Property | DeclKind::Prop);

    let mut list: Vec<Highlight> = usages
        .occurrences_in(file, &target)
        .into_iter()
        .map(|r| Highlight { write: variable && in_php(text, r.range.0) && assigns(text, r.range), range: r.range })
        .collect();

    if target.location.file == *file {
        list.push(Highlight { range: target.range(), write: true });
    }

    list.sort_by_key(|h| h.range);
    list.dedup_by_key(|h| h.range);
    list
}

/// Whether `offset` of a text is in the PHP code, not in a string or a comment.
fn in_php(text: &str, offset: usize) -> bool {
    matches!(scan(&text[..offset]).context, Some(Context::Php { string: false, comment: false }))
}

/// Whether the name at `range` of a text gets a new value: an assignment (`=`, `+=`, `??=`), an
/// increment or a decrement (`++`, `--`), before or after the name.
fn assigns(text: &str, (start, end): (usize, usize)) -> bool {
    let after = text[end..].trim_start();
    if after.starts_with("++") || after.starts_with("--") {
        return true;
    }

    // `=`, but not `==` and `=>`.
    let operator = after.trim_start_matches(['+', '-', '*', '/', '.', '%', '?', '&', '|', '^', '<', '>']);
    let compound = &after[..after.len() - operator.len()];
    if operator.starts_with('=') && !operator.starts_with("==") && !operator.starts_with("=>") && matches!(compound, "" | "+" | "-" | "*" | "/" | "." | "%" | "**" | "??" | "&" | "|" | "^" | "<<" | ">>") {
        return true;
    }

    // The receiver before the name: `$`, `$this->`, `$this?->`, `self::$`, `static::$`.
    let before = text[..start].strip_suffix('$').unwrap_or(&text[..start]);
    let before = match before.strip_suffix("->").or_else(|| before.strip_suffix("::")) {
        Some(b) => b.strip_suffix('?').unwrap_or(b).trim_end_matches(|c: char| c.is_ascii_alphanumeric() || c == '_' || c == '$' || c == '\\'),
        None => before,
    };
    let before = before.trim_end();

    before.ends_with("++") || before.ends_with("--")
}

#[cfg(test)]
mod tests {
    use super::assigns;

    fn at(text: &str, name: &str) -> bool {
        let start = text.find(name).unwrap();

        assigns(text, (start, start + name.len()))
    }

    #[test]
    fn an_assignment_writes_the_value() {
        assert!(at("$this->count = 1;", "count"));
        assert!(at("$this->count += 1;", "count"));
        assert!(at("$this->count ??= 1;", "count"));
        assert!(at("$this->count .= 'a';", "count"));
        assert!(at("$this->count **= 2;", "count"));
        assert!(at("$this->count++;", "count"));
        assert!(at("++$this->count;", "count"));
        assert!(at("--$this?->count;", "count"));
        assert!(at("++self::$count;", "count"));
        assert!(at("$count = 1;", "count"));
        assert!(at("++$count;", "count"));
    }

    #[test]
    fn a_comparison_and_a_read_do_not_write_the_value() {
        assert!(!at("$this->count == 1", "count"));
        assert!(!at("$this->count === 1", "count"));
        assert!(!at("$this->count <= 1", "count"));
        assert!(!at("$this->count >= 1", "count"));
        assert!(!at("$this->count != 1", "count"));
        assert!(!at("['count' => 1]", "count"));
        assert!(!at("{{ count }}", "count"));
        assert!(!at("$a = $this->count + 1;", "count"));
        assert!(!at("$x = $this->count;", "count"));
    }
}
