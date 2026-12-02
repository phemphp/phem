//! The indent of the selected markup, for the refactors. A refactor changes the indent of the
//! lines of the markup, but not of a line whose white space is content: a line in a `<pre>`, a
//! `<textarea>`, a `<script>` or a `<style>`, in an attribute value, or in Twig code (a string).

use phemc_syntax::markup::{AttrKind, AttrValue, Node};
use phemc_syntax::Span;

/// The elements whose text keeps its white space, as `phemc fmt` keeps it.
const KEPT_ELEMENTS: &[&str] = &["pre", "textarea", "script", "style"];

/// A line of the selected markup, without its line break.
pub struct Line<'a> {
    pub text: &'a str,
    /// False for a line that starts in a kept range: its white space is content.
    pub moves: bool,
}

/// The white space at the start of the line of `offset`.
pub fn indent_at(text: &str, offset: usize) -> &str {
    let line = text[..offset].rfind('\n').map_or(0, |i| i + 1);
    let rest = &text[line..];

    &rest[..rest.len() - rest.trim_start_matches([' ', '\t']).len()]
}

/// The byte ranges of the nodes whose white space is content.
pub fn kept(nodes: &[Node]) -> Vec<Span> {
    let mut out = Vec::new();
    for node in nodes {
        kept_in(node, &mut out);
    }

    out
}

fn kept_in(node: &Node, out: &mut Vec<Span>) {
    match node {
        Node::Element(e) => {
            if !e.is_component() && KEPT_ELEMENTS.contains(&e.name.to_ascii_lowercase().as_str()) {
                out.push(Span::new(e.start_tag.end, e.span.end));
                return;
            }

            out.extend(e.attrs.iter().filter(|a| !matches!(a.kind, AttrKind::Plain { value: AttrValue::None, .. })).map(|a| a.span));
            e.children.iter().for_each(|c| kept_in(c, out));
        }
        Node::Fragment(f) => f.children.iter().for_each(|c| kept_in(c, out)),
        Node::Output(o) => out.push(o.span),
        Node::Tag(t) => out.push(t.span),
        Node::Verbatim(t) => out.push(t.span),
        Node::Block(b) => {
            for br in &b.branches {
                out.push(br.tag.span);
                br.children.iter().for_each(|c| kept_in(c, out));
            }

            out.push(b.close.span);
        }
        Node::Text(_) | Node::HtmlComment(_) | Node::TwigComment(_) => {}
    }
}

/// The lines of `content`. `kept` has offsets in `content`. The first line always moves.
pub fn lines<'a>(content: &'a str, kept: &[Span]) -> Vec<Line<'a>> {
    let mut out = Vec::new();
    let mut offset = 0;
    for (i, raw) in content.split('\n').enumerate() {
        let moves = i == 0 || !kept.iter().any(|k| k.start < offset && offset < k.end);
        out.push(Line { text: raw.strip_suffix('\r').unwrap_or(raw), moves });
        offset += raw.len() + 1;
    }

    out
}

/// The kept ranges of `nodes`, with offsets from `start`.
pub fn kept_from(nodes: &[Node], start: usize) -> Vec<Span> {
    kept(nodes).into_iter().map(|k| Span::new(k.start.saturating_sub(start), k.end.saturating_sub(start))).collect()
}

/// The width of the white space at the start of `line`.
pub fn width(line: &str) -> usize {
    line.len() - line.trim_start_matches([' ', '\t']).len()
}
