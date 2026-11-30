//! Helpers for the whitespace of the source.

/// A whitespace run that contains line breaks, with at most one blank line, and `indent` after
/// the last line break. The line breaks keep their style (`\n` or `\r\n`).
pub fn reflow(ws: &str, indent: &str) -> String {
    let newline = if ws.contains("\r\n") { "\r\n" } else { "\n" };
    let breaks = ws.matches('\n').count().min(2);

    format!("{}{indent}", newline.repeat(breaks))
}

/// The offset of the start of the line of `offset`.
pub fn line_start(src: &str, offset: usize) -> usize {
    src[..offset].rfind('\n').map_or(0, |nl| nl + 1)
}

/// The spaces and tabs at the start of the line that starts at `line_start`.
pub fn leading(src: &str, line_start: usize) -> &str {
    let rest = &src[line_start..];
    let len = rest.find(|c: char| c != ' ' && c != '\t').unwrap_or(rest.len());

    &rest[..len]
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn reflows_a_whitespace_run() {
        assert_eq!(reflow("\n  ", "    "), "\n    ");
        assert_eq!(reflow("  \n\t\t", "\t"), "\n\t");
        assert_eq!(reflow("\n\n", "  "), "\n\n  ", "one blank line stays");
        assert_eq!(reflow("\n  \n \n\n    ", "  "), "\n\n  ", "three blank lines become one");
        assert_eq!(reflow("\r\n\r\n\r\n  ", " "), "\r\n\r\n ", "the line breaks keep their style");
    }

    #[test]
    fn finds_the_start_and_the_indent_of_a_line() {
        let src = "a\n  \tb c\nd";
        let c = src.find('c').unwrap();

        assert_eq!(line_start(src, c), 2);
        assert_eq!(leading(src, 2), "  \t");
        assert_eq!(line_start(src, 0), 0);
        assert_eq!(leading(src, 0), "");
    }
}
