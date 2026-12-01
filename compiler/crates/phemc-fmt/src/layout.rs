//! The walker of a markup literal: it gives the edits of the indentation, of the attributes and
//! of the Twig delimiters.

use crate::twig::{output_span, padding};
use crate::whitespace::{leading, line_start, reflow};
use crate::Edit;
use phemc_syntax::markup::{AttrKind, AttrValue, Element, ExprPart, Node, Text, TwigExpr};
use phemc_syntax::Span;
use std::collections::HashMap;

/// The elements whose content stays as written.
const KEPT_ELEMENTS: &[&str] = &["pre", "textarea", "script", "style"];

/// The Twig blocks whose body is markup that renders in place. The body of the other blocks
/// stays as written: `{% set %}`, `{% trans %}` and `{% apply %}` capture their text (the
/// whitespace is part of the value, of the message, or of the input of a filter such as `nl2br`),
/// and the tags of an extension can do the same.
const FORMATTED_BLOCKS: &[&str] = &["if", "for", "with", "autoescape", "block", "embed", "cache", "guard", "sandbox", "macro", "spaceless"];

pub struct Layout<'a> {
    src: &'a str,
    unit: String,
    pub edits: Vec<Edit>,
    /// The new indent of each line start that the walker changed, so a nested literal gets the
    /// base indent of its start line in the output.
    indents: HashMap<usize, String>,
}

impl<'a> Layout<'a> {
    pub fn new(src: &'a str, unit: String) -> Self {
        Self { src, unit, edits: Vec::new(), indents: HashMap::new() }
    }

    /// Formats a markup literal. Its base indent is the indent of the line where it starts.
    pub fn literal(&mut self, root: &Node) {
        let base = self.indent_of_line(root.span().start);

        self.node(root, &base, 0);
    }

    fn node(&mut self, node: &Node, base: &str, depth: usize) {
        match node {
            Node::Element(element) => {
                self.start_tag(element, base, depth);

                if !is_kept(element) {
                    self.children(&element.children, base, depth + 1, depth);
                }
            }
            Node::Fragment(fragment) => self.children(&fragment.children, base, depth + 1, depth),
            Node::Block(block) => {
                let formatted = FORMATTED_BLOCKS.contains(&block.name());
                for branch in &block.branches {
                    self.twig(branch.tag.span);

                    if formatted {
                        self.children(&branch.children, base, depth + 1, depth);
                    }
                }

                self.twig(block.close.span);
            }
            Node::Output(output) => {
                self.twig(output.span);
                self.expr(&output.expr);
            }
            Node::Tag(tag) => self.twig(tag.span),
            // The text before them sets their first line. The rest stays as written.
            Node::Text(_) | Node::HtmlComment(_) | Node::TwigComment(_) | Node::Verbatim(_) => {}
        }
    }

    /// The children of an element, of a fragment or of a branch, at `depth`. The last line of
    /// the last text is at `close_depth`: the closing tag, a branch tag or the end tag follows it.
    fn children(&mut self, nodes: &[Node], base: &str, depth: usize, close_depth: usize) {
        for (i, node) in nodes.iter().enumerate() {
            match node {
                Node::Text(text) => {
                    let next_depth = if i + 1 == nodes.len() { close_depth } else { depth };
                    self.text(text, base, depth, next_depth);
                }
                _ => self.node(node, base, depth),
            }
        }
    }

    /// Indents each line of a text. A row of blank lines becomes one blank line. The last line
    /// gets `next_depth` when only whitespace follows its start.
    fn text(&mut self, text: &Text, base: &str, depth: usize, next_depth: usize) {
        let bytes = text.text.as_bytes();

        let mut i = 0;
        while i < bytes.len() {
            if !bytes[i].is_ascii_whitespace() {
                i += 1;
                continue;
            }

            let start = i;
            while i < bytes.len() && bytes[i].is_ascii_whitespace() {
                i += 1;
            }

            let ws = &text.text[start..i];
            if !ws.contains('\n') {
                continue;
            }

            let line_depth = if i == bytes.len() { next_depth } else { depth };
            let span = Span::new(text.span.start + start, text.span.start + i);
            self.reindent(span, &self.indent(base, line_depth));
        }
    }

    /// The whitespace of a start tag: one space between the attributes, the continuation lines at
    /// `depth + 1`, and a `>` or `/>` on its own line at `depth`.
    fn start_tag(&mut self, element: &Element, base: &str, depth: usize) {
        let mut last = element.name_span.end;
        for attr in &element.attrs {
            let ws = Span::new(attr.span.start - attr.ws_before.len(), attr.span.start);
            if attr.ws_before.contains('\n') {
                self.reindent(ws, &self.indent(base, depth + 1));
            } else if !attr.ws_before.is_empty() {
                self.edits.push(Edit { span: ws, text: " ".to_string() });
            }

            match &attr.kind {
                AttrKind::Spread(_) => self.twig(attr.span),
                AttrKind::Plain { value: AttrValue::Expr(expr), .. } => {
                    self.twig(output_span(self.src, expr.span));
                    self.expr(expr);
                }
                AttrKind::Plain { .. } => {}
            }

            last = attr.span.end;
        }

        // The whitespace before the `>` or the `/>`.
        let close = element.start_tag.end - if element.self_closing { 2 } else { 1 };
        let ws = Span::new(last, close);
        let text = ws.text(self.src);
        if text.contains('\n') {
            self.reindent(ws, &self.indent(base, depth));
        } else {
            let spaced = if element.self_closing { " " } else { "" };
            self.edits.push(Edit { span: ws, text: spaced.to_string() });
        }
    }

    /// Formats the markup literals of a Twig expression. The code stays as written.
    fn expr(&mut self, expr: &TwigExpr) {
        for part in &expr.parts {
            if let ExprPart::Markup(node) = part {
                self.literal(node);
            }
        }
    }

    fn twig(&mut self, span: Span) {
        self.edits.extend(padding(self.src, span));
    }

    /// Replaces a whitespace run with line breaks, and keeps the new indent of its last line.
    fn reindent(&mut self, ws: Span, indent: &str) {
        let text = ws.text(self.src);
        let line = ws.start + text.rfind('\n').map_or(0, |nl| nl + 1);

        self.indents.insert(line, indent.to_string());
        self.edits.push(Edit { span: ws, text: reflow(text, indent) });
    }

    fn indent(&self, base: &str, depth: usize) -> String {
        format!("{base}{}", self.unit.repeat(depth))
    }

    /// The indent of the line of `offset` in the output.
    fn indent_of_line(&self, offset: usize) -> String {
        let line = line_start(self.src, offset);

        match self.indents.get(&line) {
            Some(indent) => indent.clone(),
            None => leading(self.src, line).to_string(),
        }
    }
}

/// An HTML element whose content stays as written: `<pre>`, `<textarea>`, `<script>` and
/// `<style>`. A component with the same name formats.
fn is_kept(element: &Element) -> bool {
    !element.is_component() && KEPT_ELEMENTS.contains(&element.name.as_str())
}
