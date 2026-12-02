//! A small, tolerant lexer for `.phem` files, for the editor. It follows the rules of the
//! TextMate grammar: a markup literal starts where a PHP (or Twig) expression starts, and it ends
//! when its root element closes. Unlike the compiler lexer, it accepts a file that the user types:
//! the text can stop anywhere.
//!
//! [`scan`] reads all the text and returns:
//! - the context of the end of the text (the cursor, when the text is the part of the document
//!   before the cursor);
//! - the masks: the byte ranges that are not PHP code (strings, comments, and markup literals);
//! - the delimiters: the byte ranges of the Twig delimiters in markup (`{{`, `}}`, `{%`, `%}`);
//! - the controllers: the `data-controller` value of each element that is open at the end of the
//!   text;
//! - the elements that are open at the end of the text, and the pairs of tags that the text
//!   closes (for the tag editing);
//! - the block comments, and the names of the markup.

use phemc_syntax::php::{OPEN_TAG, PHP_OPEN_TAG};

/// Where the end of the text is.
#[derive(Clone, Debug, PartialEq)]
pub enum Context {
    /// PHP code, or a PHP string or comment.
    Php { string: bool, comment: bool },
    /// Text in an element.
    Text,
    /// An HTML or a Twig comment in markup.
    Comment,
    /// `<name`: the name of an open tag. `start` is the offset of the name.
    TagName { partial: String, start: usize },
    /// The attributes of a tag. `partial` is the attribute name at the end, or empty.
    Attr { tag: String, attrs: Vec<String>, partial: String },
    /// A quoted attribute value. `quote` is the offset of the quote.
    AttrValue { tag: String, attr: Option<String>, quote: usize },
    /// `</name`. `partial` is `None` after the name (`</name ...`).
    CloseTag { partial: Option<String>, start: usize, expected: Option<String> },
    /// The content of `<script>` or `<style>`.
    Raw,
    Twig(TwigContext),
}

/// The end of the text is in Twig code.
#[derive(Clone, Debug, PartialEq)]
pub struct TwigContext {
    /// `{{` or `{%`.
    pub open: &'static str,
    /// The offset after the delimiter.
    pub start: usize,
    /// The start of the markup literal.
    pub literal: Option<usize>,
    /// The offset of the quote, in a string.
    pub quote: Option<usize>,
    /// The tag and the attribute of a value: `name={{ ...`.
    pub tag: Option<String>,
    pub attr: Option<String>,
}

impl TwigContext {
    pub fn in_string(&self) -> bool {
        self.quote.is_some()
    }
}

#[derive(Debug, Default)]
pub struct Scan {
    pub context: Option<Context>,
    pub masks: Vec<(usize, usize)>,
    pub delimiters: Vec<(usize, usize)>,
    /// The literal value of `data-controller` of each element that is open at the end of the
    /// text, the innermost last. The value is empty for an element with no `data-controller`, or
    /// with Twig code in its value. In an `Attr` or an `AttrValue` context, the last entry is the
    /// current tag.
    pub controllers: Vec<String>,
    /// The elements that are open at the end of the text, the innermost last.
    pub elements: Vec<Element>,
    /// The elements that close with a closing tag of the same name, in the order of the closing
    /// tags.
    pub pairs: Vec<TagPair>,
    /// The byte ranges of the closed block comments: `/* */` in the PHP code, `<!-- -->` and
    /// `{# #}` in the markup.
    pub comments: Vec<(usize, usize)>,
    /// The byte ranges of the names of the markup, in the order of the text: the tag names
    /// (`Card.footer`, `Common\Card`), the attribute names, and the names of the Twig code that
    /// are not in a string.
    pub names: Vec<(usize, usize)>,
}

/// An element with an open tag `<name ...>`.
#[derive(Clone, Debug, PartialEq)]
pub struct Element {
    pub name: String,
    /// The offset of the name.
    pub start: usize,
    /// The offset after the `>` of the open tag, or `None` while the text stops in the tag.
    pub end: Option<usize>,
    /// The literal value of `data-controller` (see [`Scan::controllers`]).
    controller: String,
}

/// The byte ranges of the names of an open tag and of its closing tag.
#[derive(Clone, Copy, Debug, PartialEq)]
pub struct TagPair {
    pub open: (usize, usize),
    pub close: (usize, usize),
}

pub fn scan(text: &str) -> Scan {
    let mut s = Scanner { t: text.as_bytes(), i: 0, out: Scan::default(), literal: None, open: Vec::new() };
    let _ = s.php();
    s.out.controllers = s.open.iter().map(|e| e.controller.clone()).collect();
    s.out.elements = s.open;
    s.out
}

/// The text with all the masks replaced by spaces. The offsets and the line breaks do not change.
pub fn mask_text(text: &str, masks: &[(usize, usize)]) -> Vec<u8> {
    let mut code = text.as_bytes().to_vec();
    for &(start, end) in masks {
        for c in &mut code[start.min(text.len())..end.min(text.len())] {
            if *c != b'\n' {
                *c = b' ';
            }
        }
    }

    code
}

/// The masked code of a text: strings, comments, and markup are spaces.
pub fn code_of(text: &str) -> Vec<u8> {
    mask_text(text, &scan(text).masks)
}

/// A markup literal can start after one of these characters or words.
const START_CHARS: &[u8] = b"([,=>?:!.|&";
const START_WORDS: &[&str] = &["return", "yield", "echo", "print", "and", "or", "xor", "not", "in"];

/// The scan stops: the end of the text is in the context of [`Scan::context`].
struct Stop;

type Step<T = ()> = Result<T, Stop>;

/// The last character or word of code.
#[derive(Clone, PartialEq)]
enum Last {
    None,
    Char(u8),
    Word(String),
    Value,
}

impl Last {
    fn starts_expression(&self) -> bool {
        match self {
            Last::Char(c) => START_CHARS.contains(c),
            Last::Word(w) => START_WORDS.contains(&w.as_str()),
            _ => false,
        }
    }
}

pub(crate) fn is_word_start(c: u8) -> bool {
    c.is_ascii_alphabetic() || c == b'_' || c >= 0x80
}

pub(crate) fn is_word_char(c: u8) -> bool {
    c.is_ascii_alphanumeric() || c == b'_' || c >= 0x80
}

fn is_name_char(c: u8) -> bool {
    c.is_ascii_alphanumeric() || matches!(c, b'_' | b'.' | b':' | b'\\' | b'-')
}

struct Scanner<'a> {
    t: &'a [u8],
    i: usize,
    out: Scan,
    /// The start of the current markup literal.
    literal: Option<usize>,
    /// The open elements (see `Scan::elements`).
    open: Vec<Element>,
}

impl Scanner<'_> {
    fn eof(&mut self, context: Context) -> Stop {
        self.out.context = Some(context);
        Stop
    }

    fn at(&self, n: usize) -> Option<u8> {
        self.t.get(self.i + n).copied()
    }

    fn starts_with(&self, s: &str) -> bool {
        self.t[self.i.min(self.t.len())..].starts_with(s.as_bytes())
    }

    fn text(&self, start: usize, end: usize) -> String {
        String::from_utf8_lossy(&self.t[start..end]).into_owned()
    }

    fn find(&self, needle: &str, from: usize) -> Option<usize> {
        let n = needle.as_bytes();
        self.t.get(from..)?.windows(n.len()).position(|w| w == n).map(|p| from + p)
    }

    /// Moves to the end of `close`. If `close` is not there, the scan stops.
    fn skip_to(&mut self, close: &str, context: Context) -> Step {
        match self.find(close, self.i) {
            Some(end) => {
                self.i = end + close.len();
                Ok(())
            }
            None => {
                self.i = self.t.len();
                Err(self.eof(context))
            }
        }
    }

    /// Moves past a quoted string. The current character is the quote.
    fn skip_quoted(&mut self, context: Context) -> Step {
        let quote = self.t[self.i];
        self.i += 1;
        while self.i < self.t.len() {
            let c = self.t[self.i];
            self.i += 1;
            if c == b'\\' {
                self.i += 1;
            } else if c == quote {
                return Ok(());
            }
        }

        self.i = self.t.len();
        Err(self.eof(context))
    }

    /// Moves past a comment from `open` to `close`, and records it when it is closed.
    fn comment(&mut self, open: &str, close: &str, context: Context) -> Step {
        let start = self.i;
        self.i += open.len();
        self.skip_to(close, context)?;

        self.out.comments.push((start, self.i));
        Ok(())
    }

    /// Runs `f` and records the range that it reads as a mask, also when the scan stops in it.
    fn mask(&mut self, start: usize, f: impl FnOnce(&mut Self) -> Step) -> Step {
        let result = f(self);
        self.out.masks.push((start, self.i.min(self.t.len())));
        result
    }

    /// True if the `<` at the current position opens a tag or a fragment.
    fn opens_tag(&self) -> bool {
        match self.at(1) {
            None => true,
            Some(c) => c == b'>' || c == b'\\' || c.is_ascii_alphabetic(),
        }
    }

    fn word_len(&self, start: impl Fn(u8) -> bool, rest: impl Fn(u8) -> bool) -> usize {
        match self.at(0) {
            Some(c) if start(c) => 1 + self.t[self.i + 1..].iter().take_while(|&&c| rest(c)).count(),
            _ => 0,
        }
    }

    fn php(&mut self) -> Step {
        let mut last = Last::None;
        let mut newline = true;

        while self.i < self.t.len() {
            let c = self.t[self.i];
            let start = self.i;

            if c == b'\n' {
                newline = true;
                self.i += 1;
                continue;
            }

            if c == b' ' || c == b'\t' || c == b'\r' {
                self.i += 1;
                continue;
            }

            // `<?phem` in a .phem file, `<?php` in the PHP classes that the project reads.
            if let Some(tag) = [OPEN_TAG, PHP_OPEN_TAG, "<?="].into_iter().find(|t| self.starts_with(t)) {
                self.i += tag.len();
                last = Last::None;
                newline = true;
                continue;
            }

            if (c == b'#' && self.at(1) != Some(b'[')) || self.starts_with("//") {
                self.mask(start, |s| match s.find("\n", s.i) {
                    Some(end) => {
                        s.i = end;
                        Ok(())
                    }
                    None => {
                        s.i = s.t.len();
                        Err(s.eof(Context::Php { string: false, comment: true }))
                    }
                })?;
                continue;
            }

            if self.starts_with("/*") {
                self.mask(start, |s| s.comment("/*", "*/", Context::Php { string: false, comment: true }))?;
                continue;
            }

            if c == b'\'' || c == b'"' || c == b'`' {
                self.mask(start, |s| s.skip_quoted(Context::Php { string: true, comment: false }))?;
                last = Last::Value;
                newline = false;
                continue;
            }

            if self.starts_with("<<<") {
                if let Some((header, id)) = self.heredoc_header() {
                    self.mask(start, |s| {
                        let body = s.i + header;
                        match heredoc_close(&s.t[body..], &id) {
                            Some(end) => {
                                s.i = body + end;
                                Ok(())
                            }
                            None => {
                                s.i = s.t.len();
                                Err(s.eof(Context::Php { string: true, comment: false }))
                            }
                        }
                    })?;
                    last = Last::Value;
                    newline = false;
                    continue;
                }
            }

            if c == b'<' && (newline || last.starts_expression()) && self.opens_tag() {
                self.literal = Some(start);
                self.mask(start, |s| s.markup())?;
                last = Last::Value;
                newline = false;
                continue;
            }

            newline = false;
            let n = self.word_len(is_word_start, is_word_char);
            if n > 0 {
                last = Last::Word(self.text(self.i, self.i + n).to_lowercase());
                self.i += n;
                continue;
            }

            last = Last::Char(c);
            self.i += 1;
        }

        Err(self.eof(Context::Php { string: false, comment: false }))
    }

    /// The length of `<<<"ID"\n` and the identifier, at the current position.
    fn heredoc_header(&self) -> Option<(usize, String)> {
        let t = &self.t[self.i..];
        let mut k = 3;
        while matches!(t.get(k), Some(b' ' | b'\t')) {
            k += 1;
        }

        let quote = match t.get(k) {
            Some(&q @ (b'\'' | b'"')) => {
                k += 1;
                Some(q)
            }
            _ => None,
        };

        let id_start = k;
        if !t.get(k).is_some_and(|c| c.is_ascii_alphabetic() || *c == b'_') {
            return None;
        }

        while t.get(k).is_some_and(|c| c.is_ascii_alphanumeric() || *c == b'_') {
            k += 1;
        }

        let id = String::from_utf8_lossy(&t[id_start..k]).into_owned();
        if let Some(q) = quote {
            if t.get(k) != Some(&q) {
                return None;
            }
            k += 1;
        }

        if t.get(k) == Some(&b'\r') {
            k += 1;
        }

        (t.get(k) == Some(&b'\n')).then_some((k + 1, id))
    }

    /// Reads one markup literal. The current character is the `<` of its root. At the end of the
    /// literal, its elements are not open: their entries go away.
    fn markup(&mut self) -> Step {
        let open = self.open.len();
        self.elements()?;
        self.open.truncate(open);

        Ok(())
    }

    /// Reads the elements of one markup literal, up to the end of its root.
    fn elements(&mut self) -> Step {
        let mut tags: Vec<String> = Vec::new();
        loop {
            if self.i >= self.t.len() {
                return Err(self.eof(Context::Text));
            }

            let c = self.t[self.i];
            if c == b'<' {
                if self.starts_with("<!--") {
                    self.comment("<!--", "-->", Context::Comment)?;
                    continue;
                }

                if self.at(1) == Some(b'/') {
                    self.close_tag(&mut tags)?;
                    if tags.is_empty() {
                        return Ok(());
                    }

                    continue;
                }

                if self.opens_tag() {
                    match self.open_tag()? {
                        Some(name) => {
                            let raw = name == "script" || name == "style";
                            tags.push(name.clone());
                            if raw {
                                self.raw(&name)?;
                            }
                        }
                        None if tags.is_empty() => return Ok(()),
                        None => {}
                    }

                    continue;
                }
            } else if c == b'{' {
                match self.at(1) {
                    Some(b'{') => {
                        self.delimiter();
                        self.twig("}}", None)?;
                        continue;
                    }
                    Some(b'%') => {
                        self.delimiter();
                        self.twig("%}", None)?;
                        continue;
                    }
                    Some(b'#') => {
                        self.comment("{#", "#}", Context::Comment)?;
                        continue;
                    }
                    _ => {}
                }
            }

            self.i += 1;
        }
    }

    /// Moves past a two-character Twig delimiter and records it.
    fn delimiter(&mut self) {
        self.out.delimiters.push((self.i, self.i + 2));
        self.i += 2;
    }

    fn name_at(&self) -> usize {
        self.t[self.i.min(self.t.len())..].iter().take_while(|&&c| is_name_char(c)).count()
    }

    /// Reads `<name attrs>` or `<name attrs />`. Returns the name of an open element, or `None`
    /// for a self-closing tag.
    fn open_tag(&mut self) -> Step<Option<String>> {
        self.i += 1;
        let name_start = self.i;
        let n = self.name_at();
        let name = self.text(self.i, self.i + n);
        self.open.push(Element { name: name.clone(), start: name_start, end: None, controller: String::new() });
        self.out.names.push((name_start, name_start + n));
        self.i += n;
        if self.i >= self.t.len() {
            return Err(self.eof(Context::TagName { partial: name, start: name_start }));
        }

        let mut attrs: Vec<String> = Vec::new();
        loop {
            if self.i >= self.t.len() {
                return Err(self.eof(Context::Attr { tag: name, attrs, partial: String::new() }));
            }

            let c = self.t[self.i];
            if c == b'>' {
                self.i += 1;
                if let Some(element) = self.open.last_mut() {
                    element.end = Some(self.i);
                }

                return Ok(Some(name));
            }

            if self.starts_with("/>") {
                self.i += 2;
                self.open.pop();
                return Ok(None);
            }

            if self.starts_with("{{") {
                let attr = if self.i > 0 && self.t[self.i - 1] == b'=' { attrs.last().cloned() } else { None };
                self.delimiter();
                let value = attr.map(|a| (name.clone(), a));
                self.twig("}}", value)?;
                continue;
            }

            if self.starts_with("{#") {
                self.comment("{#", "#}", Context::Comment)?;
                continue;
            }

            if c == b'"' || c == b'\'' {
                let quote = self.i;
                let context = Context::AttrValue { tag: name.clone(), attr: attrs.last().cloned(), quote };
                self.quoted_value(context)?;

                // The controllers of the element: a literal value, with no Twig code.
                let is_value = quote > 0 && self.t[quote - 1] == b'=';
                if is_value && attrs.last().is_some_and(|a| a == "data-controller") {
                    let value = self.text(quote + 1, self.i - 1);
                    if let Some(element) = self.open.last_mut().filter(|_| !value.contains('{')) {
                        element.controller = value;
                    }
                }

                continue;
            }

            let n = self.t[self.i..]
                .iter()
                .take_while(|&&c| !c.is_ascii_whitespace() && !matches!(c, b'=' | b'/' | b'>' | b'"' | b'\'' | b'{'))
                .count();
            if n > 0 {
                let attr = self.text(self.i, self.i + n);
                self.out.names.push((self.i, self.i + n));
                self.i += n;
                if self.i >= self.t.len() {
                    return Err(self.eof(Context::Attr { tag: name, attrs, partial: attr }));
                }

                attrs.push(attr);
                continue;
            }

            self.i += 1;
        }
    }

    /// Moves past a quoted attribute value. The current character is the quote. As in the
    /// compiler, the value can have Twig code (`"/en{{ path('home') }}"`), and its strings can use
    /// the same quote. A backslash does not escape the quote.
    fn quoted_value(&mut self, context: Context) -> Step {
        let quote = self.t[self.i];
        self.i += 1;

        while self.i < self.t.len() {
            if self.starts_with("{{") && self.value_twig()? {
                continue;
            }

            let c = self.t[self.i];
            self.i += 1;
            if c == quote {
                return Ok(());
            }
        }

        Err(self.eof(context))
    }

    /// Reads the Twig code of a quoted value, from its `{{`. The code must close on its own line:
    /// the editor adds no `}}` after the `{{` that the user types in a value, and the rest of the
    /// file is not Twig code. Returns `false`, with nothing recorded, when the code does not
    /// close on its line: the `{{` is then text. The scan stops when the text ends in the code.
    fn value_twig(&mut self) -> Step<bool> {
        let full = self.t;
        let line_end = self.find("\n", self.i).unwrap_or(full.len());
        let start = self.i;
        let recorded = (self.out.delimiters.len(), self.out.names.len(), self.out.comments.len(), self.out.pairs.len(), self.open.len());

        // The scan of the code sees only the text up to the end of the line.
        self.t = &full[..line_end];
        self.delimiter();
        let result = self.twig("}}", None);
        self.t = full;

        match result {
            Ok(()) => Ok(true),
            Err(stop) if line_end == full.len() => Err(stop),
            Err(_) => {
                let (delimiters, names, comments, pairs, open) = recorded;
                self.out.delimiters.truncate(delimiters);
                self.out.names.truncate(names);
                self.out.comments.truncate(comments);
                self.out.pairs.truncate(pairs);
                self.open.truncate(open);
                self.out.context = None;
                self.i = start;

                Ok(false)
            }
        }
    }

    /// Reads `</name>` and closes the open element.
    fn close_tag(&mut self, tags: &mut Vec<String>) -> Step {
        self.i += 2;
        let start = self.i;
        let n = self.name_at();
        let name = self.text(self.i, self.i + n);
        self.out.names.push((start, start + n));
        self.i += n;
        let expected = tags.last().cloned();
        if self.i >= self.t.len() {
            return Err(self.eof(Context::CloseTag { partial: Some(name), start, expected }));
        }

        self.skip_to(">", Context::CloseTag { partial: None, start, expected })?;
        if tags.pop().is_some() {
            let open = self.open.pop().filter(|e| e.name == name && !name.is_empty());
            if let Some(element) = open {
                self.out.pairs.push(TagPair { open: (element.start, element.start + n), close: (start, start + n) });
            }
        }

        Ok(())
    }

    /// Skips the content of `<script>` and `<style>`, up to the closing tag.
    fn raw(&mut self, name: &str) -> Step {
        let mut k = self.i;
        while k < self.t.len() {
            if self.t[k] == b'<' && self.t.get(k + 1) == Some(&b'/') {
                let rest = &self.t[k + 2..];
                if rest.len() >= name.len() && rest[..name.len()].eq_ignore_ascii_case(name.as_bytes()) {
                    let after = rest[name.len()..].iter().take_while(|c| c.is_ascii_whitespace()).count();
                    if rest.get(name.len() + after) == Some(&b'>') {
                        self.i = k;
                        return Ok(());
                    }
                }
            }

            k += 1;
        }

        self.i = self.t.len();
        Err(self.eof(Context::Raw))
    }

    /// Reads Twig code up to `close` (`}}` or `%}`). Twig code can contain hashes (`{a: 1}`) and
    /// markup literals (`ok ? <A /> : <B />`). `value` is the tag and the attribute of a value.
    fn twig(&mut self, close: &'static str, value: Option<(String, String)>) -> Step {
        let (tag, attr) = value.map_or((None, None), |(t, a)| (Some(t), Some(a)));
        let base = TwigContext {
            open: if close == "}}" { "{{" } else { "{%" },
            start: self.i,
            literal: self.literal,
            quote: None,
            tag,
            attr,
        };

        let mut depth = 0i32;
        let mut last = Last::Char(b'(');
        loop {
            if self.i >= self.t.len() {
                return Err(self.eof(Context::Twig(base)));
            }

            let c = self.t[self.i];
            if depth == 0 && self.starts_with(close) {
                self.delimiter();
                return Ok(());
            }

            if c.is_ascii_whitespace() {
                self.i += 1;
                continue;
            }

            if c == b'\'' || c == b'"' {
                let context = Context::Twig(TwigContext { quote: Some(self.i), ..base.clone() });
                self.skip_quoted(context)?;
                last = Last::Value;
                continue;
            }

            if c == b'<' && (last.starts_expression() || last == Last::Char(b'{') || last == Last::Char(b'~')) && self.opens_tag() {
                self.markup()?;
                last = Last::Value;
                continue;
            }

            if c == b'{' {
                depth += 1;
            } else if c == b'}' {
                depth -= 1;
            }

            let n = self.word_len(|c| c.is_ascii_alphabetic() || c == b'_', |c| c.is_ascii_alphanumeric() || c == b'_');
            if n > 0 {
                last = Last::Word(self.text(self.i, self.i + n).to_lowercase());
                self.out.names.push((self.i, self.i + n));
                self.i += n;
                continue;
            }

            last = Last::Char(c);
            self.i += 1;
        }
    }
}

/// The end of the line that closes a heredoc with `id`, in `body`: a line that starts with `id`
/// after optional indentation.
fn heredoc_close(body: &[u8], id: &str) -> Option<usize> {
    let mut line = 0;
    loop {
        let rest = &body[line..];
        let indent = rest.iter().take_while(|c| matches!(c, b' ' | b'\t')).count();
        let after = &rest[indent..];
        if after.starts_with(id.as_bytes()) && !after.get(id.len()).is_some_and(|c| c.is_ascii_alphanumeric() || *c == b'_') {
            return Some(line + indent + id.len());
        }

        line += rest.iter().position(|&c| c == b'\n')? + 1;
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    fn ctx(s: &str) -> Context {
        scan(s).context.unwrap()
    }

    #[test]
    fn finds_the_context_at_the_end_of_the_text() {
        assert_eq!(ctx("<?phem\n$a = $b < "), Context::Php { string: false, comment: false });
        assert!(matches!(ctx("<?phem\nreturn <"), Context::TagName { .. }));
        assert!(matches!(ctx("<?phem\nreturn <Lay"), Context::TagName { partial, .. } if partial == "Lay"));
        assert!(matches!(ctx("<?phem\nreturn <div>{{ ok ? <Ca"), Context::TagName { partial, .. } if partial == "Ca"));
        assert!(matches!(ctx("<?phem\nreturn <div className=\"a\">I'm <b>x</b> <Lay"), Context::TagName { .. }));
        assert!(matches!(ctx("<?phem\nreturn <Layout title=\"x\" "), Context::Attr { attrs, .. } if attrs == ["title"]));
        assert!(matches!(ctx("<?phem\nreturn <Layout style={{ {a: 1} }} "), Context::Attr { tag, .. } if tag == "Layout"));
        assert!(matches!(ctx("<?phem\nreturn <div><p></"), Context::CloseTag { expected: Some(e), .. } if e == "p"));
        assert_eq!(ctx("<?phem\n$x = <p>a</p>;\n$y = 1"), Context::Php { string: false, comment: false });
        assert_eq!(ctx("<?phem\n$x = \"<p>"), Context::Php { string: true, comment: false });
        assert!(matches!(ctx("<?phem\nreturn <ul>{% for a in b %}<li>{{ a"), Context::Twig(_)));
        assert_eq!(ctx("<?phem\nreturn <script>if (a < b) {"), Context::Raw);
    }

    #[test]
    fn reads_the_twig_code_of_a_quoted_attribute_value() {
        let twig = |s: &str| match ctx(s) {
            Context::Twig(t) => t,
            other => panic!("{other:?}"),
        };

        // In the Twig code, and in a string of it, also with the quote of the value.
        let text = "<?phem\nreturn <a href=\"/en{{ path(";
        assert_eq!(twig(text).start, text.len() - 6);
        let text = "<?phem\nreturn <a href=\"/en{{ path('";
        assert_eq!(twig(text).quote, Some(text.len() - 1));
        assert!(twig("<?phem\nreturn <a title=\"{{ \"a").in_string());
        assert!(twig("<?phem\nreturn <a title='{{ x ~ '").in_string());

        // After the Twig code, the value continues, up to its own quote.
        assert!(matches!(ctx("<?phem\nreturn <a href=\"/en{{ path('home') }}/a"), Context::AttrValue { attr: Some(a), .. } if a == "href"));
        assert!(matches!(ctx("<?phem\nreturn <a title=\"{{ \"x\" }}\" "), Context::Attr { attrs, .. } if attrs == ["title"]));
        assert!(matches!(ctx("<?phem\nreturn <a title=\"{{ a }}\">x</a>;\n$b = 1"), Context::Php { .. }));

        // The compiler reads only `{{` in a value, and a backslash does not escape the quote.
        assert!(matches!(ctx("<?phem\nreturn <a title=\"{% if"), Context::AttrValue { .. }));
        assert!(matches!(ctx("<?phem\nreturn <a title=\"a\\\" "), Context::Attr { .. }));
    }

    #[test]
    fn records_the_delimiters_and_the_names_of_a_quoted_attribute_value() {
        let text = "<?phem\nreturn <a href=\"/en{{ path('home') }}\" title='{{ name }}'>x</a>;\n";
        let at = |s: &str| text.find(s).unwrap();
        assert_eq!(delimiters(text), [(at("{{ path"), "{{"), (at("}}\""), "}}"), (at("{{ name"), "{{"), (at("}}'"), "}}")]);

        let names: Vec<&str> = scan(text).names.iter().map(|&(s, e)| &text[s..e]).collect();
        assert_eq!(names, ["a", "href", "path", "title", "name", "a"]);
    }

    #[test]
    fn twig_code_of_a_quoted_value_that_does_not_close_on_its_line_is_text() {
        // The user types `{{` in a value: the rest of the file stays markup and PHP code.
        let text = "<?phem\nreturn <div><a href=\"{{ path('\" title={{ name }}>x</a>\n<p>{{ y }}</p></div>;\n$z = 1";
        let scanned = scan(text);
        assert_eq!(scanned.context, Some(Context::Php { string: false, comment: false }));
        let at = |s: &str| text.find(s).unwrap();
        assert_eq!(scanned.pairs.iter().map(|p| p.open.0).collect::<Vec<_>>(), [at("a href"), at("p>"), at("div")]);
        assert_eq!(delimiters(text).iter().map(|d| d.0).collect::<Vec<_>>(), [at("{{ name"), at("}}>x"), at("{{ y"), at("}}</p")]);

        // A later `}}` on another line does not close it.
        let text = "<?phem\nreturn <a href=\"{{ path(\">x</a>;\nreturn <p>{{ y }}</p>;\n$z = 1";
        assert_eq!(ctx(text), Context::Php { string: false, comment: false });

        // The text ends in the code: the cursor is there.
        assert!(matches!(ctx("<?phem\nreturn <a href=\"{{ path('"), Context::Twig(_)));
    }

    fn delimiters(text: &str) -> Vec<(usize, &str)> {
        scan(text).delimiters.into_iter().map(|(s, e)| (s, &text[s..e])).collect()
    }

    #[test]
    fn records_the_twig_delimiters_in_markup() {
        let text = "<?phem\nfunction A($s)\n{\n    if ($s) { x(); }}\n    return <p a={{ s.a }}>{{ {b: 1}.b }}{% if x %}<B c={{ 1 }} />{% endif %}</p>;\n}\n";
        let at = |s: &str| text.find(s).unwrap();
        assert_eq!(
            delimiters(text),
            [
                (at("{{ s.a"), "{{"),
                (at("}}>"), "}}"),
                (at("{{ {b"), "{{"),
                (at("}}{%"), "}}"),
                (at("{% if"), "{%"),
                (at("%}<B"), "%}"),
                (at("{{ 1"), "{{"),
                (at("}} />"), "}}"),
                (at("{% endif"), "{%"),
                (at("%}</p>"), "%}"),
            ]
        );
    }

    fn controllers(text: &str) -> Vec<String> {
        scan(&format!("<?phem\nreturn {text}")).controllers
    }

    #[test]
    fn keeps_the_controllers_of_the_open_elements() {
        // The current tag is the last entry, in its attributes and in a value.
        assert_eq!(controllers("<div data-controller=\"phem-dialog\" "), ["phem-dialog"]);
        assert_eq!(controllers("<div data-controller=\"phem-dialog phem-toast\" id=\"a"), ["phem-dialog phem-toast"]);
        assert_eq!(controllers("<div data-controller='phem-dialog' data-x"), ["phem-dialog"]);
        assert_eq!(controllers("<div data-controller=\"phem-dia"), [""], "the value has no end");
        assert_eq!(controllers("<div "), [""]);

        // Two levels of elements, the innermost last.
        assert_eq!(controllers("<div data-controller=\"phem-dialog\"><section><button data-controller=\"phem-tooltip\" "), ["phem-dialog", "", "phem-tooltip"]);
        assert_eq!(controllers("<div data-controller=\"phem-dialog\"><p>text"), ["phem-dialog", ""]);

        // A closed element and a self-closed element are not open.
        assert_eq!(controllers("<div data-controller=\"phem-dialog\"><p data-controller=\"phem-tooltip\">a</p><button "), ["phem-dialog", ""]);
        assert_eq!(controllers("<div data-controller=\"phem-dialog\"><input data-controller=\"phem-autofocus\" /><button "), ["phem-dialog", ""]);
        assert_eq!(controllers("<div data-controller=\"phem-dialog\"><script>a < b</script><button "), ["phem-dialog", ""]);

        // A markup literal in Twig code: its elements are in the elements around it.
        assert_eq!(controllers("<div data-controller=\"phem-menu\">{{ ok ? <a data-controller=\"phem-tooltip\" "), ["phem-menu", "phem-tooltip"]);
        assert_eq!(controllers("<div data-controller=\"phem-menu\">{{ ok ? <a data-controller=\"phem-tooltip\" /> : <b "), ["phem-menu", ""]);
        assert_eq!(controllers("<div data-controller=\"phem-menu\">{{ ok ? <a data-controller=\"phem-tooltip\">x</a> : '' }}<b "), ["phem-menu", ""]);

        // A value with Twig code is not a literal value.
        assert_eq!(controllers("<div data-controller=\"{{ name }}\" "), [""]);
        assert_eq!(controllers("<div data-controller=\"phem-{{ name }}\" "), [""]);
        assert_eq!(controllers("<div data-controller={{ name }} "), [""]);

        // After the literal, no element is open.
        assert_eq!(controllers("<div data-controller=\"phem-dialog\"><p /></div>;\n$a = 1"), Vec::<String>::new());
        assert_eq!(controllers("<div data-controller=\"phem-dialog\"></div>;\nreturn <p "), [""]);
    }

    #[test]
    fn ignores_braces_in_php_code_strings_and_comments() {
        assert!(delimiters("<?phem\n$a = '{{ x }}'; // {{ y }}\nif ($a) { if ($b) { f(); }}\n").is_empty());
    }

    #[test]
    fn records_the_closed_block_comments() {
        // Not a line comment, a comment in a string, or a comment that is not closed.
        let text = "<?phem\n/* a */ // b\n$s = '/* c */';\n$x = <p>{# d #}<!-- e --><a title={# f #}></a></p>;\n/* g";
        let comments: Vec<&str> = scan(text).comments.iter().map(|&(s, e)| &text[s..e]).collect();
        assert_eq!(comments, ["/* a */", "{# d #}", "<!-- e -->", "{# f #}"]);
    }

    #[test]
    fn masks_strings_comments_heredocs_and_markup() {
        let text = "<?phem\n$a = 'x'; # c\n$h = <<<EOT\n  <b>\n  EOT;\nreturn <p>{{ a }}</p>;\n";
        let code = String::from_utf8(code_of(text)).unwrap();
        assert_eq!(code, "<?phem\n$a =    ;    \n$h =       \n     \n     ;\nreturn               ;\n");
    }
}
