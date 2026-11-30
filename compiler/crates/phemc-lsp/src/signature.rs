//! The signature help: the signature of the call at the cursor, and its active parameter.

use crate::callable::Callable;
use crate::classes::Index;
use crate::resolve::symbol_at;
use crate::scanner::{scan, Context};
use regex::Regex;
use std::sync::LazyLock;

/// A named argument at the start of an argument: `force: true` (PHP and Twig), `force = true`
/// (Twig).
static NAMED: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"^\s*([A-Za-z_]\w*)\s*(?::[^:]|:$|=[^=>]|=$)").unwrap());

#[derive(Debug, PartialEq)]
pub struct Signature {
    pub callable: Callable,
    /// The index of the parameter of the argument at the cursor. `None` when no parameter takes
    /// it (an argument too many).
    pub active: Option<usize>,
}

/// The signature of the call around `offset` of the current source of `index`: a PHP call
/// (`$this->remove(`, `slugify(`, `new Scientist(`), or a call in Twig code (`remove(`,
/// `path(`, `|batch(`).
pub fn signature_at(index: &Index, offset: usize) -> Option<Signature> {
    let text = index.current.text.as_str();
    let offset = offset.min(text.len());
    if !text.is_char_boundary(offset) {
        return None;
    }

    // The code before the cursor: the masked PHP code, or the Twig expression with its strings.
    let (code, start, twig): (&[u8], usize, bool) = match scan(&text[..offset]).context? {
        Context::Php { string: false, comment: false } => (index.current.code(), 0, false),
        Context::Twig(ctx) => (text.as_bytes(), ctx.start, true),
        _ => return None,
    };

    let opens = open_brackets(code, start, offset, twig);

    // The innermost call: a `(` after a name. A `(` without a name groups an expression, and an
    // array (`[`) or a hash (`{` in Twig) is an argument of the call around it.
    for open in opens.iter().rev() {
        if open.bracket == b'{' && !twig {
            return None;
        }

        if open.bracket != b'(' {
            continue;
        }

        let name_end = open.at - code[..open.at].iter().rev().take_while(|c| c.is_ascii_whitespace()).count();
        if name_end == 0 || !(code[name_end - 1].is_ascii_alphanumeric() || code[name_end - 1] == b'_') {
            continue;
        }

        let callable = symbol_at(index, name_end)?.call?;
        let arg = &text[open.arg..offset];
        let named = NAMED.captures(arg).map(|c| c[1].to_string());
        let active = callable.active(open.commas, named.as_deref());

        return Some(Signature { callable, active });
    }

    None
}

/// An open bracket before the cursor.
struct Open {
    bracket: u8,
    at: usize,
    /// The commas of the bracket before the cursor.
    commas: usize,
    /// The start of the last argument.
    arg: usize,
}

/// The brackets that are open at `end`, the innermost last. In Twig code, the strings are not
/// masked: the scan skips them.
fn open_brackets(code: &[u8], start: usize, end: usize, twig: bool) -> Vec<Open> {
    let mut i = start;
    let mut quote = None;

    let mut opens: Vec<Open> = Vec::new();
    while i < end {
        let c = code[i];
        match quote {
            Some(_) if c == b'\\' => i += 1,
            Some(q) if c == q => quote = None,
            Some(_) => {}
            None => match c {
                b'\'' | b'"' if twig => quote = Some(c),
                b'(' | b'[' | b'{' => opens.push(Open { bracket: c, at: i, commas: 0, arg: i + 1 }),
                b')' | b']' | b'}' => {
                    opens.pop();
                }
                b',' => {
                    if let Some(open) = opens.last_mut() {
                        open.commas += 1;
                        open.arg = i + 1;
                    }
                }
                _ => {}
            },
        }

        i += 1;
    }

    opens
}
