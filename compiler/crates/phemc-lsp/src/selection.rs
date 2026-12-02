//! The markup nodes of a selection, for the refactor actions. A selection covers complete sibling
//! nodes of one markup literal: the white space around them does not count. An empty selection
//! (a cursor) selects the element whose open tag has the cursor.

use phemc_syntax::markup::{AttrKind, AttrValue, ExprPart, Node, StrPart, TwigExpr};
use phemc_syntax::php::MarkupLiteral;
use phemc_syntax::Span;

/// The elements whose text is not markup.
const RAW_TEXT: &[&str] = &["script", "style", "textarea"];

/// The selected nodes, in the order of the text.
#[derive(Debug)]
pub struct Selected {
    /// The start of the markup literal.
    pub literal: usize,
    /// From the start of the first node to the end of the last node.
    pub span: Span,
    pub nodes: Vec<Node>,
}

/// The nodes of the selection `start..end` in the markup literals of the file. `None` when the
/// selection is not in a markup literal, or when it cuts a node.
pub fn selected(text: &str, markups: &[MarkupLiteral], start: usize, end: usize) -> Option<Selected> {
    let (start, end) = trim(text, start, end);
    let literal = markups.iter().find(|m| m.span.start <= start && end <= m.span.end)?;

    let nodes = if start == end { at_cursor(&literal.root, start).map(|n| vec![n.clone()]) } else { covered(&literal.root, start, end) }?;
    let span = Span::new(nodes[0].span().start, nodes[nodes.len() - 1].span().end);

    Some(Selected { literal: literal.span.start, span, nodes })
}

/// The selection without the white space at its start and at its end.
fn trim(text: &str, start: usize, end: usize) -> (usize, usize) {
    let Some(selected) = text.get(start..end) else { return (start, start) };

    let lead = selected.len() - selected.trim_start().len();
    let trail = selected.len() - selected.trim_end().len();

    if lead == selected.len() {
        return (start, start);
    }

    (start + lead, end - trail)
}

/// The span of a node without its white space. `None` for a blank text node.
fn trimmed(node: &Node) -> Option<Span> {
    let span = node.span();
    let Node::Text(t) = node else { return Some(span) };

    if t.text.trim().is_empty() {
        return None;
    }

    let lead = t.text.len() - t.text.trim_start().len();
    let trail = t.text.len() - t.text.trim_end().len();

    Some(Span::new(span.start + lead, span.end - trail))
}

/// The node itself, or the run of sibling nodes in it, that the selection covers.
fn covered(node: &Node, start: usize, end: usize) -> Option<Vec<Node>> {
    if trimmed(node) == Some(Span::new(start, end)) {
        return Some(vec![node.clone()]);
    }

    let span = node.span();
    if start < span.start || span.end < end {
        return None;
    }

    // The text of a raw element is code (`<script>`, `<style>`) or a value (`<textarea>`).
    if matches!(node, Node::Element(e) if !e.is_component() && RAW_TEXT.contains(&e.name.to_ascii_lowercase().as_str())) {
        return None;
    }

    for list in lists(node) {
        // A node of the list has the selection: search in it.
        if let Some(inner) = list.iter().find(|n| n.span().start <= start && end <= n.span().end) {
            return covered(inner, start, end);
        }

        if let Some(run) = run(list, start, end) {
            return Some(run);
        }
    }

    None
}

/// The nodes of `list` from the node that starts at `start` to the node that ends at `end`.
fn run(list: &[Node], start: usize, end: usize) -> Option<Vec<Node>> {
    let first = list.iter().position(|n| trimmed(n).is_some_and(|s| s.start == start))?;
    let last = list.iter().rposition(|n| trimmed(n).is_some_and(|s| s.end == end))?;
    if last < first {
        return None;
    }

    Some(list[first..=last].to_vec())
}

/// The innermost element whose open tag has `offset`.
fn at_cursor(node: &Node, offset: usize) -> Option<&Node> {
    let span = node.span();
    if offset < span.start || span.end < offset {
        return None;
    }

    for list in lists(node) {
        if let Some(inner) = list.iter().find_map(|n| at_cursor(n, offset)) {
            return Some(inner);
        }
    }

    match node {
        Node::Element(e) if e.start_tag.start <= offset && offset <= e.start_tag.end => Some(node),
        _ => None,
    }
}

/// The lists of child nodes of a node: the children of an element or a fragment, the children of
/// each branch of a Twig block, and the markup in the Twig code.
pub fn lists(node: &Node) -> Vec<&[Node]> {
    fn markup<'n>(x: &'n TwigExpr, out: &mut Vec<&'n [Node]>) {
        for p in &x.parts {
            if let ExprPart::Markup(m) = p {
                out.push(std::slice::from_ref(&**m));
            }
        }
    }


    let mut out = Vec::new();
    match node {
        Node::Element(e) => {
            for a in &e.attrs {
                match &a.kind {
                    AttrKind::Spread(x) | AttrKind::Plain { value: AttrValue::Expr(x), .. } => markup(x, &mut out),
                    AttrKind::Plain { value: AttrValue::Quoted { parts, .. }, .. } => {
                        for p in parts {
                            if let StrPart::Expr(x) = p {
                                markup(x, &mut out);
                            }
                        }
                    }
                    AttrKind::Plain { value: AttrValue::None, .. } => {}
                }
            }

            out.push(&e.children);
        }
        Node::Fragment(f) => out.push(&f.children),
        Node::Block(b) => out.extend(b.branches.iter().map(|br| br.children.as_slice())),
        Node::Output(o) => markup(&o.expr, &mut out),
        Node::Text(_) | Node::HtmlComment(_) | Node::Verbatim(_) | Node::TwigComment(_) | Node::Tag(_) => {}
    }

    out
}

#[cfg(test)]
mod tests {
    use super::*;
    use phemc_syntax::php::lex;

    /// The text of the selected nodes. The selection is between the two `|` of `text`.
    fn select(text: &str) -> Option<String> {
        let start = text.find('|').unwrap();
        let end = text.rfind('|').unwrap() - 1;
        let text = text.replace('|', "");
        let lexed = lex(&text).unwrap();

        selected(&text, &lexed.markups, start, end.max(start)).map(|s| text[s.span.start..s.span.end].to_string())
    }

    #[test]
    fn selects_an_element_and_its_white_space() {
        assert_eq!(select("<?phem\nreturn <div> |<span>{{ a }}</span> |</div>;").as_deref(), Some("<span>{{ a }}</span>"));
    }

    #[test]
    fn selects_a_run_of_siblings() {
        assert_eq!(select("<?phem\nreturn <div>|<b>1</b> text <i>2</i>|<hr /></div>;").as_deref(), Some("<b>1</b> text <i>2</i>"));
    }

    #[test]
    fn selects_the_root_of_the_literal() {
        assert_eq!(select("<?phem\nreturn |<p>{{ a }}</p>|;").as_deref(), Some("<p>{{ a }}</p>"));
    }

    #[test]
    fn selects_in_a_twig_block() {
        assert_eq!(select("<?phem\nreturn <ul>{% for i in items %}|<li>{{ i }}</li>|{% endfor %}</ul>;").as_deref(), Some("<li>{{ i }}</li>"));
    }

    #[test]
    fn selects_the_element_of_the_cursor() {
        assert_eq!(select("<?phem\nreturn <div><sp||an>{{ a }}</span></div>;").as_deref(), Some("<span>{{ a }}</span>"));
        assert_eq!(select("<?phem\nreturn <div><span>{{ |a| }}</span></div>;"), None, "a cut node");
        assert_eq!(select("<?phem\nreturn <div><span>{{ a }}</span></div>;\n$a = |1|;"), None, "PHP code");
    }

    #[test]
    fn refuses_the_text_of_a_raw_element() {
        assert_eq!(select("<?phem\nreturn <div><script>|let a = 1;|</script></div>;"), None);
        assert_eq!(select("<?phem\nreturn <div>|<script>let a = 1;</script>|</div>;").as_deref(), Some("<script>let a = 1;</script>"));
    }

    #[test]
    fn refuses_a_cut_node() {
        assert_eq!(select("<?phem\nreturn <div><b>1|</b><i>2</i>|</div>;"), None);
        assert_eq!(select("<?phem\nreturn <div><b>|1</b><i>|2</i></div>;"), None);
    }
}
