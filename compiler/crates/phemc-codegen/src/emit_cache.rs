//! The emit diagnostics of each file, kept between two checks (see `crate::check`). The language
//! server checks the project at each change of a document, and most changes do not change the
//! output of the other files: they keep their diagnostics, and only the changed file emits again.
//!
//! The emit of a file reads its text, its `FileInfo`, the registry, the enums and the
//! replacements. The key of a file has all of them. The `Debug` text of a value is its hash
//! input, so a new field is part of the key with no change here. A wrong key can only miss: the
//! file then emits again.

use crate::replaces::Replacements;
use phemc_analyze::{Enums, FileInfo, Registry};
use phemc_syntax::{Diagnostic, Span};
use std::collections::hash_map::DefaultHasher;
use std::collections::HashMap;
use std::fmt::Write;
use std::hash::{Hash, Hasher};

/// The emit diagnostics of each file, by the key of the file in the build.
#[derive(Default)]
pub(crate) struct EmitCache {
    files: HashMap<String, (u64, Vec<Diagnostic>)>,
}

impl EmitCache {
    /// The diagnostics that the file emitted with this key.
    pub(crate) fn get(&self, rel: &str, key: u64) -> Option<&Vec<Diagnostic>> {
        self.files.get(rel).filter(|(k, _)| *k == key).map(|(_, diags)| diags)
    }

    /// Keeps the diagnostics of the files of this check only: a deleted file goes away.
    pub(crate) fn replace(&mut self, files: HashMap<String, (u64, Vec<Diagnostic>)>) {
        self.files = files;
    }
}

/// The key of the data that all the files read. The offsets of the declarations in the registry
/// (`decl`, the spans of `inputs`) change at each change of their file, but the emit does not
/// read them: they are not in the key.
pub(crate) fn shared_key(registry: &Registry, enums: &Enums, replacements: &Replacements) -> u64 {
    let mut hasher = DebugHasher(DefaultHasher::new());
    for (fqcn, def) in registry {
        let mut def = def.clone();
        def.decl = 0;
        for input in &mut def.inputs {
            input.span = Span::default();
        }

        let _ = write!(hasher, "{fqcn}{def:?}");
    }

    let _ = write!(hasher, "{enums:?}{replacements:?}");

    hasher.0.finish()
}

/// The key of a file: the shared data, the input of the file (`crate::parse_cache::text_key`),
/// and its classes. The text gives all of its `FileInfo`, except the members that its classes
/// inherit from the classes of other files (`phemc_analyze::resolve_inheritance`).
pub(crate) fn file_key(shared: u64, text_key: u64, info: &FileInfo) -> u64 {
    let mut hasher = DebugHasher(DefaultHasher::new());
    (shared, text_key).hash(&mut hasher.0);
    let _ = write!(hasher, "{:?}", info.classes);

    hasher.0.finish()
}

/// Hashes the `Debug` text of a value, with no string in memory.
struct DebugHasher(DefaultHasher);

impl Write for DebugHasher {
    fn write_str(&mut self, s: &str) -> std::fmt::Result {
        self.0.write(s.as_bytes());

        Ok(())
    }
}

#[cfg(test)]
mod tests {
    use crate::{check, CheckCache, SourceInput};

    const CARD: &str = "<?phem\nnamespace App;\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card(string $title) { return <h2>{{ title }}</h2>; }\n";
    const HOME: &str = "<?phem\nnamespace App;\n\nfunction Home() { return <Card title=\"Hi\" />; }\n";

    fn inputs(card: &str, home: &str) -> Vec<SourceInput> {
        vec![SourceInput::app("Card.phem", card), SourceInput::app("Home.phem", home)]
    }

    fn key(cache: &CheckCache, rel: &str) -> u64 {
        cache.emitted.files[rel].0
    }

    #[test]
    fn a_change_emits_only_its_file() {
        let mut cache = CheckCache::default();
        check(inputs(CARD, HOME), &mut cache);
        let (card, home) = (key(&cache, "Card.phem"), key(&cache, "Home.phem"));

        // New offsets and new markup in Card: the same props.
        let changed = CARD.replace("#[Component]", "\n#[Component]").replace("<h2>", "<h2 className=\"title\">");
        check(inputs(&changed, HOME), &mut cache);

        assert_ne!(key(&cache, "Card.phem"), card);
        assert_eq!(key(&cache, "Home.phem"), home);
    }

    #[test]
    fn a_new_prop_emits_the_users_again() {
        let mut cache = CheckCache::default();
        check(inputs(CARD, HOME), &mut cache);
        let home = key(&cache, "Home.phem");

        let changed = CARD.replace("string $title", "string $title, int $count");
        let files = check(inputs(&changed, HOME), &mut cache);

        assert_ne!(key(&cache, "Home.phem"), home);
        let codes: Vec<&str> = files.iter().filter(|f| f.rel == "Home.phem").flat_map(|f| f.diags.iter().map(|d| d.code)).collect();
        assert_eq!(codes, ["E011"]);
    }

    #[test]
    fn a_parent_class_emits_its_children_again() {
        let base = "<?phem\nnamespace App;\n\nabstract class Base { protected string $label = 'a'; }\n";
        let child = "<?phem\nnamespace App;\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfinal class Child extends Base { public function render() { return <p>{{ label }}</p>; } }\n";
        let files = |base: &str| vec![SourceInput::app("Base.phem", base), SourceInput::app("Child.phem", child)];

        let mut cache = CheckCache::default();
        check(files(base), &mut cache);
        let before = key(&cache, "Child.phem");

        check(files(&base.replace("$label", "$name")), &mut cache);

        assert_ne!(key(&cache, "Child.phem"), before);
    }

    #[test]
    fn a_trait_emits_its_users_again() {
        let paginates = "<?phem\nnamespace App;\n\ntrait Paginates { private int $page = 1; }\n";
        let results = "<?phem\nnamespace App;\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfinal class Results { use Paginates; public function render() { return <p>{{ page }}</p>; } }\n";
        let files = |paginates: &str| vec![SourceInput::app("Paginates.phem", paginates), SourceInput::app("Results.phem", results)];

        let mut cache = CheckCache::default();
        let before: Vec<&str> = check(files(paginates), &mut cache).iter().flat_map(|f| f.diags.iter().map(|d| d.code)).collect();
        assert!(before.is_empty(), "{before:?}");

        // `page` is not a variable of the markup any more.
        let after = check(files(&paginates.replace("$page", "$offset")), &mut cache);

        let codes: Vec<&str> = after.iter().filter(|f| f.rel == "Results.phem").flat_map(|f| f.diags.iter().map(|d| d.code)).collect();
        assert!(!codes.is_empty(), "the markup reads a variable that the trait does not have");
    }

    #[test]
    fn a_deleted_file_leaves_the_cache() {
        let mut cache = CheckCache::default();
        check(inputs(CARD, HOME), &mut cache);
        check(vec![SourceInput::app("Card.phem", CARD)], &mut cache);

        assert!(!cache.emitted.files.contains_key("Home.phem"));
    }
}
