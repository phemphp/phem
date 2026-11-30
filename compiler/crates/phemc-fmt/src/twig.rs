//! The padding of the Twig delimiters: `{{x}}` becomes `{{ x }}`.

use crate::Edit;
use phemc_syntax::Span;

/// The edits that put one space inside the delimiters of the `{{ }}` or `{% %}` at `span`. A `-`
/// or `~` modifier stays next to its delimiter. A padding with a line break and an empty
/// expression stay as written.
pub fn padding(src: &str, span: Span) -> Vec<Edit> {
    let mut start = span.start + 2;
    if start < span.end && is_modifier(src, start) {
        start += 1;
    }

    let mut end = span.end - 2;
    if end > start && is_modifier(src, end - 1) {
        end -= 1;
    }

    if end <= start {
        return vec![];
    }

    let inner = &src[start..end];
    let trimmed = inner.trim();
    if trimmed.is_empty() {
        return vec![];
    }

    let lead = inner.len() - inner.trim_start().len();
    let trail = inner.len() - inner.trim_end().len();

    let mut edits = Vec::new();
    for ws in [Span::new(start, start + lead), Span::new(end - trail, end)] {
        let text = ws.text(src);
        if text != " " && !text.contains('\n') {
            edits.push(Edit { span: ws, text: " ".to_string() });
        }
    }

    edits
}

/// The span of the `{{ }}` around the expression at `inner` (the text between the delimiters
/// and their modifiers).
pub fn output_span(src: &str, inner: Span) -> Span {
    let start = if inner.start >= 3 && is_modifier(src, inner.start - 1) && &src[inner.start - 3..inner.start - 1] == "{{" {
        inner.start - 3
    } else {
        inner.start - 2
    };

    let end = if is_modifier(src, inner.end) { inner.end + 3 } else { inner.end + 2 };

    Span::new(start, end)
}

/// True when the byte at `i` is a whitespace control modifier: `-` or `~`.
fn is_modifier(src: &str, i: usize) -> bool {
    matches!(src.as_bytes()[i], b'-' | b'~')
}

#[cfg(test)]
mod tests {
    use super::*;

    fn padded(src: &str) -> String {
        let mut out = src.to_string();
        for edit in padding(src, Span::new(0, src.len())).iter().rev() {
            out.replace_range(edit.span.start..edit.span.end, &edit.text);
        }

        out
    }

    #[test]
    fn puts_one_space_inside_the_delimiters() {
        assert_eq!(padded("{{x}}"), "{{ x }}");
        assert_eq!(padded("{{   x  }}"), "{{ x }}");
        assert_eq!(padded("{%if a%}"), "{% if a %}");
        assert_eq!(padded("{{ x }}"), "{{ x }}");
        assert_eq!(padded("{{...props}}"), "{{ ...props }}");
    }

    #[test]
    fn keeps_the_modifiers_next_to_their_delimiters() {
        assert_eq!(padded("{{-x-}}"), "{{- x -}}");
        assert_eq!(padded("{{~ x ~}}"), "{{~ x ~}}");
        assert_eq!(padded("{%-  endif-%}"), "{%- endif -%}");
        assert_eq!(padded("{{x--}}"), "{{ x- -}}");
    }

    #[test]
    fn keeps_a_padding_with_a_line_break_and_an_empty_expression() {
        assert_eq!(padded("{{ x|map(i => i)\n}}"), "{{ x|map(i => i)\n}}");
        assert_eq!(padded("{{\n  x}}"), "{{\n  x }}");
        assert_eq!(padded("{{ }}"), "{{ }}");
        assert_eq!(padded("{{}}"), "{{}}");
        assert_eq!(padded("{{-}}"), "{{-}}");
    }
}
