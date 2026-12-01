//! The formatter of the markup of `.phem` files.
//!
//! It formats the markup literals of a source, and the PHP code stays as written. It indents
//! the markup from the line where each literal starts, puts one space inside the Twig delimiters
//! (`{{ x }}`, `{% if a %}`), puts one space between the attributes and in `<input />`, and
//! makes a row of blank lines one blank line. It never adds a line break. The text inside a line,
//! `<pre>`, `<textarea>`, `<script>`, `<style>`, `{% verbatim %}`, the body of `{% set %}`,
//! `{% trans %}` and `{% apply %}`, the comments, the quoted attribute values and the Twig code
//! stay as written.
//!
//! `phemc fmt` and the language server (`textDocument/formatting`) use it.

mod layout;
mod twig;
mod whitespace;

use layout::Layout;
pub use phemc_syntax::{Diagnostic, Span};

/// The indent unit of one depth.
#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum Indent {
    Spaces(usize),
    Tab,
}

impl Indent {
    fn unit(self) -> String {
        match self {
            Indent::Spaces(n) => " ".repeat(n),
            Indent::Tab => "\t".to_string(),
        }
    }
}

#[derive(Clone, Copy, Debug)]
pub struct Options {
    pub indent: Indent,
}

/// A replacement of the bytes `span` of the source.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct Edit {
    pub span: Span,
    pub text: String,
}

/// The edits that format the markup of `src`, sorted and without overlap. An error when the
/// file does not lex or parse (the first diagnostic of `phemc_syntax::php::lex`).
pub fn edits(src: &str, options: &Options) -> Result<Vec<Edit>, Diagnostic> {
    let lexed = phemc_syntax::php::lex(src)?;

    let mut layout = Layout::new(src, options.indent.unit());
    for markup in &lexed.markups {
        layout.literal(&markup.root);
    }

    let mut edits: Vec<Edit> = layout.edits.into_iter().filter(|e| e.span.text(src) != e.text).collect();
    edits.sort_by_key(|e| (e.span.start, e.span.end));
    debug_assert!(edits.windows(2).all(|w| w[0].span.end <= w[1].span.start), "the edits overlap");

    Ok(edits)
}

/// The formatted text: `edits()` applied to `src`.
pub fn format(src: &str, options: &Options) -> Result<String, Diagnostic> {
    let mut out = src.to_string();
    for edit in edits(src, options)?.iter().rev() {
        out.replace_range(edit.span.start..edit.span.end, &edit.text);
    }

    Ok(out)
}
