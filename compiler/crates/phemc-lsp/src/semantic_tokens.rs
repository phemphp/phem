//! The semantic tokens of a `.phem` file: what each name of the markup literals is, when the
//! resolver knows it. The TextMate grammar sees only the shape of the text: a capitalized tag is
//! a component, and all the Twig names are variables. The server knows that a tag resolves to a
//! component, that an attribute is a prop, and that a Twig name is a prop, a state, a method, a
//! parameter or a `{% for %}` variable.
//!
//! A name gets a token only when the resolver gives a symbol with a token type ([`token_of`]). The
//! grammar keeps the other names, the HTML elements and attributes, the Twig tags, the strings, the
//! punctuation and all the PHP code.

use crate::classes::Index;
use crate::references::words_of;
use crate::resolve::{symbol_at, Role};
use crate::scanner::scan;

/// The token types, in the order of the legend.
#[derive(Clone, Copy, Debug, PartialEq)]
pub enum TokenType {
    Class,
    Enum,
    EnumMember,
    Property,
    Method,
    Function,
    Parameter,
    Variable,
    Event,
}

impl TokenType {
    /// The names of the token types for the legend, in the order of the enum.
    pub const LEGEND: [&'static str; 9] = ["class", "enum", "enumMember", "property", "method", "function", "parameter", "variable", "event"];
}

/// The token modifiers, as bits. The legend has their names in the order of the bits.
pub const DEFAULT_LIBRARY: u32 = 1;
pub const READONLY: u32 = 1 << 1;
pub const MODIFIERS: [&str; 2] = ["defaultLibrary", "readonly"];

/// A name with a token: its byte range, its type and its modifiers.
#[derive(Clone, Debug, PartialEq)]
pub struct Token {
    pub range: (usize, usize),
    pub ty: TokenType,
    pub modifiers: u32,
}

/// The tokens of the markup literals of the current source of `index`, in the order of the text.
/// Only the names of the markup can have a token (`Scan::names`): the resolver does not read
/// the text of the elements and the strings.
pub fn semantic_tokens(index: &Index) -> Vec<Token> {
    let text = index.current.text.as_str();

    let mut tokens: Vec<Token> = Vec::new();
    let mut end = 0;
    for (start, stop) in scan(text).names {
        // The parts of a tag name: `Card` and `footer` in `<Card.footer>`.
        for (word, _) in words_of(&text[start..stop]).into_iter().map(|(s, e)| (start + s, start + e)) {
            // A part of a name that has a token already: `Card` in `<Common\Card>`.
            if word < end {
                continue;
            }

            let Some(symbol) = symbol_at(index, word) else { continue };
            let Some((ty, modifiers)) = token_of(symbol.role) else { continue };

            // The resolver can give a longer name than the word, but not one that starts after it.
            if symbol.range.0 > word || symbol.range.1 <= word {
                continue;
            }

            end = symbol.range.1;
            tokens.push(Token { range: symbol.range, ty, modifiers });
        }
    }

    tokens
}

/// The token type and the modifiers of a role. `None` for a role that the grammar colors well.
fn token_of(role: Role) -> Option<(TokenType, u32)> {
    let builtin = |b: bool| if b { DEFAULT_LIBRARY } else { 0 };

    let token = match role {
        Role::Html | Role::TwigTag | Role::Route | Role::Asset => return None,
        Role::Component { builtin: b } => (TokenType::Class, builtin(b)),
        Role::Class { enumeration: false } => (TokenType::Class, 0),
        Role::Class { enumeration: true } => (TokenType::Enum, 0),
        Role::EnumCase => (TokenType::EnumMember, 0),
        Role::Prop | Role::Property | Role::Key => (TokenType::Property, 0),
        Role::Constant => (TokenType::Property, READONLY),
        Role::Method => (TokenType::Method, 0),
        Role::Function => (TokenType::Function, 0),
        Role::TwigCallable { builtin: b } => (TokenType::Function, builtin(b)),
        Role::Parameter => (TokenType::Parameter, 0),
        Role::Variable => (TokenType::Variable, 0),
        Role::Event => (TokenType::Event, 0),
    };

    Some(token)
}
