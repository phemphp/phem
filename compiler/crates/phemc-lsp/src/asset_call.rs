//! The Twig `asset('...')` calls: the string of the path at the cursor, and the paths of a text
//! for the check.

use crate::assets::Mapping;
use crate::scanner::{scan, Context};
use regex::Regex;
use std::sync::LazyLock;

static HEAD: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"(?:^|[^\w.$])asset\s*\(\s*$").unwrap());
/// A call with one literal path. A second argument (a package) gives another base path, and `~`
/// or `#{}` gives a path that only the render knows.
static CALL: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"(?:^|[^\w.$])asset\s*\(\s*(?:'([^'\\\n{}]*)'|"([^"\\\n{}#]*)")\s*\)"#).unwrap());

/// Whether the Twig code before the quote of a string opens an `asset(` call.
pub fn is_asset_call(head: &str) -> bool {
    HEAD.is_match(head)
}

/// A path of an `asset()` call with no file.
#[derive(Debug, PartialEq)]
pub struct UnknownAsset {
    /// The byte range of the path, without the quotes.
    pub range: (usize, usize),
    pub path: String,
}

/// The paths of the `asset()` calls in the Twig code of `text` that have no file.
pub fn unknown_assets(text: &str, mapping: &Mapping) -> Vec<UnknownAsset> {
    CALL.captures_iter(text)
        .filter_map(|c| {
            let m = c.get(1).or_else(|| c.get(2))?;
            let path = m.as_str();
            if !mapping.checks(path) || mapping.file(path).is_some() {
                return None;
            }

            // Only in Twig code: not in PHP code, in a comment, or in the text of the markup.
            let quote = m.start() - 1;
            let twig = match scan(&text[..quote + 1]).context {
                Some(Context::Twig(ctx)) => ctx.quote == Some(quote),
                // `src="/cdn{{ asset('...') }}"`: the scanner reads a quoted value as text.
                Some(Context::AttrValue { quote: value, .. }) => {
                    let before = &text[value + 1..quote];
                    before.rfind("{{").is_some_and(|open| before.rfind("}}").is_none_or(|close| close < open))
                }
                _ => false,
            };
            if !twig {
                return None;
            }

            Some(UnknownAsset { range: (m.start(), m.end()), path: path.to_string() })
        })
        .collect()
}
