//! The lex and the scan of each file, kept between two checks (see `crate::check`). The
//! language server checks the project at each change of a document, and most texts do not
//! change: they keep their tokens, their markup trees and their `FileInfo`.
//!
//! The lex and the scan read only the file: its key, its path and its text. The cache keeps the
//! `FileInfo` before the members that the classes inherit (`phemc_analyze::resolve_inheritance`),
//! and the markup trees before the slot props become tags (`crate::slot_props`): both read the
//! other files.

use crate::SourceInput;
use phemc_analyze::FileInfo;
use phemc_syntax::php::Lexed;
use phemc_syntax::Diagnostic;
use std::collections::hash_map::DefaultHasher;
use std::collections::HashMap;
use std::hash::{Hash, Hasher};
use std::sync::Arc;

/// The lexed file and its scan, or the error of the lexer.
pub(crate) type Parse = Result<(Arc<Lexed>, FileInfo), Diagnostic>;

/// The parse of each file, by the key of the file in the build.
#[derive(Default)]
pub(crate) struct ParseCache {
    files: HashMap<String, (u64, Parse)>,
}

impl ParseCache {
    /// The parse of the file with this text key.
    pub(crate) fn get(&self, rel: &str, key: u64) -> Option<&Parse> {
        self.files.get(rel).filter(|(k, _)| *k == key).map(|(_, parse)| parse)
    }

    /// Keeps the parse of the files of this check only: a deleted file goes away.
    pub(crate) fn replace(&mut self, files: HashMap<String, (u64, Parse)>) {
        self.files = files;
    }
}

/// The key of the input of a file. The emit key uses it too (see `crate::emit_cache`), so the
/// check hashes each text one time.
pub(crate) fn text_key(input: &SourceInput) -> u64 {
    let mut hasher = DefaultHasher::new();
    (&input.rel, &input.path, &input.package, &input.text).hash(&mut hasher);

    hasher.finish()
}

/// Lexes and scans a file.
pub(crate) fn parse(input: &SourceInput) -> Parse {
    let lexed = phemc_syntax::php::lex(&input.text)?;
    let mut info = phemc_analyze::scan(&input.rel, &input.text, &lexed);
    info.path = input.path.clone();

    Ok((Arc::new(lexed), info))
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::{check, compile, CheckCache};

    const CARD: &str = "<?phem\nnamespace App;\nuse Phem\\Html;\n#[\\Phem\\Attribute\\Component]\nfunction Card(?Html $footer = null) { return <div>{{ footer }}</div>; }\n";
    const HOME: &str = "<?phem\nnamespace App;\n\nfunction Home() { return <div><Card footer={{ <b>{% set x = 1 %}{{ x }}</b> }} />{{ x }}</div>; }\n";

    fn inputs(card: &str, home: &str) -> Vec<SourceInput> {
        vec![SourceInput::app("Card.phem", card), SourceInput::app("Home.phem", home)]
    }

    fn lexed(cache: &CheckCache, rel: &str) -> Arc<Lexed> {
        let (_, parse) = &cache.parsed.files[rel];

        parse.as_ref().unwrap().0.clone()
    }

    fn codes(files: &[crate::FileDiagnostics]) -> Vec<&'static str> {
        files.iter().flat_map(|f| f.diags.iter().map(|d| d.code)).collect()
    }

    #[test]
    fn an_unchanged_text_does_not_lex_again() {
        let mut cache = CheckCache::default();
        check(inputs(CARD, HOME), &mut cache);
        let (card, home) = (lexed(&cache, "Card.phem"), lexed(&cache, "Home.phem"));

        check(inputs(&CARD.replace("<div>", "<section>").replace("</div>", "</section>"), HOME), &mut cache);

        assert!(!Arc::ptr_eq(&lexed(&cache, "Card.phem"), &card));
        assert!(Arc::ptr_eq(&lexed(&cache, "Home.phem"), &home));
    }

    #[test]
    fn a_slot_prop_does_not_change_the_kept_file() {
        // The slot prop becomes a slot tag at each check: `{% set %}` in it does not bind after
        // the tag (E030).
        let expected = codes(&compile(inputs(CARD, HOME)).1);
        assert_eq!(expected, ["E030"]);

        let mut cache = CheckCache::default();
        assert_eq!(codes(&check(inputs(CARD, HOME), &mut cache)), expected);
        assert_eq!(codes(&check(inputs(CARD, HOME), &mut cache)), expected);

        // The kept markup has the attribute, not the slot tag.
        let kept = format!("{:?}", lexed(&cache, "Home.phem"));
        assert!(!kept.contains("from_prop: true"), "{kept}");
    }

    #[test]
    fn a_lexer_error_comes_from_the_cache() {
        let broken = "<?phem\nnamespace App;\n\nfunction Home() { return 'a; }\n";

        let mut cache = CheckCache::default();
        let first = codes(&check(inputs(CARD, broken), &mut cache));
        let second = codes(&check(inputs(CARD, broken), &mut cache));

        assert!(!first.is_empty());
        assert_eq!(first, second);
    }

    #[test]
    fn a_deleted_file_leaves_the_cache() {
        let mut cache = CheckCache::default();
        check(inputs(CARD, HOME), &mut cache);
        check(vec![SourceInput::app("Card.phem", CARD)], &mut cache);

        assert!(!cache.parsed.files.contains_key("Home.phem"));
    }
}
