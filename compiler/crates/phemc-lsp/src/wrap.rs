//! Wrap with Element: the selected markup goes into a new `<div>`. The linked edit of the tag
//! names (see `tags.rs`) then changes the two names of the new tag together.

use crate::indent::{indent_at, kept_from, lines};
use phemc_syntax::markup::Node;
use phemc_syntax::Span;

/// The name of the new element.
pub const WRAPPER: &str = "div";

/// The text that replaces `span`, the markup of `nodes`, in a new element. Markup on one line
/// stays on one line. Markup on more lines goes on its own lines, with one more indent. A line
/// whose white space is content (in a `<pre>`, an attribute value, Twig code) keeps its indent.
pub fn wrap(text: &str, span: Span, nodes: &[Node]) -> String {
    let content = &text[span.start..span.end];
    if !content.contains('\n') {
        return format!("<{WRAPPER}>{content}</{WRAPPER}>");
    }

    let nl = if text.contains("\r\n") { "\r\n" } else { "\n" };
    let indent = indent_at(text, span.start);
    let unit = if indent.contains('\t') { "\t" } else { "    " };

    let mut out = format!("<{WRAPPER}>{nl}{indent}{unit}");
    for (i, line) in lines(content, &kept_from(nodes, span.start)).iter().enumerate() {
        if i > 0 {
            out.push_str(nl);
        }

        // A blank line keeps only its line break.
        if i == 0 || !line.moves {
            out.push_str(line.text);
        } else if !line.text.trim().is_empty() {
            out.push_str(unit);
            out.push_str(line.text);
        }
    }

    out.push_str(&format!("{nl}{indent}</{WRAPPER}>"));

    out
}

#[cfg(test)]
mod tests {
    use super::*;
    use phemc_syntax::php::lex;

    /// The text with the markup of `selected` in a new element. The selection is one node of the
    /// markup literal of `text`.
    fn wrapped(text: &str, selected: &str) -> String {
        let start = text.find(selected).unwrap();
        let span = Span::new(start, start + selected.len());
        let lexed = lex(text).unwrap();
        let nodes = crate::selection::selected(text, &lexed.markups, span.start, span.end).unwrap().nodes;

        format!("{}{}{}", &text[..start], wrap(text, span, &nodes), &text[span.end..])
    }

    #[test]
    fn wraps_markup_on_one_line() {
        assert_eq!(wrapped("<?phem\nreturn <p><span>{{ name }}</span></p>;", "<span>{{ name }}</span>"), "<?phem\nreturn <p><div><span>{{ name }}</span></div></p>;");
    }

    #[test]
    fn wraps_markup_on_more_lines_with_one_more_indent() {
        let text = "<?phem\nreturn (\n        <ul>\n            <li>One</li>\n\n            <li>Two</li>\n        </ul>\n);\n";
        let expected = "<?phem\nreturn (\n        <div>\n            <ul>\n                <li>One</li>\n\n                <li>Two</li>\n            </ul>\n        </div>\n);\n";

        assert_eq!(wrapped(text, "<ul>\n            <li>One</li>\n\n            <li>Two</li>\n        </ul>"), expected);
    }

    #[test]
    fn keeps_the_tabs_and_the_line_breaks() {
        let text = "<?phem\r\nreturn (\r\n\t<ul>\r\n\t\t<li>One</li>\r\n\t</ul>\r\n);";

        assert_eq!(wrapped(text, "<ul>\r\n\t\t<li>One</li>\r\n\t</ul>"), "<?phem\r\nreturn (\r\n\t<div>\r\n\t\t<ul>\r\n\t\t\t<li>One</li>\r\n\t\t</ul>\r\n\t</div>\r\n);");
    }

    #[test]
    fn keeps_the_white_space_that_is_content() {
        let text = "<?phem\nreturn (\n    <div>\n        <pre>a\n  b\n</pre>\n        <p title=\"one\n  two\">x</p>\n    </div>\n);";
        let expected = "<?phem\nreturn (\n    <div>\n        <div>\n            <pre>a\n  b\n</pre>\n            <p title=\"one\n  two\">x</p>\n        </div>\n    </div>\n);";

        assert_eq!(wrapped(text, "<pre>a\n  b\n</pre>\n        <p title=\"one\n  two\">x</p>"), expected);
    }
}
