//! The PHP built-in functions, classes and constants of the extensions in `stubs/`, generated
//! from JetBrains/phpstorm-stubs (`make lsp-stubs`). The server parses them at the first lookup
//! that needs them.
//!
//! A stub file is a virtual file (`<php>/date.php`): it has no file on disk. The lookups of
//! [`crate::classes::Index`] and of [`crate::project::Project`] use the stubs after the project,
//! so a class or a function of the project or of `vendor/` with the same name comes first.

use crate::classes::Source;
use crate::project::{Symbol, SymbolKind};
use std::cell::OnceCell;
use std::collections::hash_map::Entry;
use std::collections::HashMap;
use std::path::{Path, PathBuf};
use std::rc::Rc;

/// The extensions, in the order of `EXTENSIONS` of `stubs/generate.php`. It is a `static`, not a
/// `const`: each use of a `const` puts one more copy of the texts in `phem-lsp.wasm`.
static STUBS: &[(&str, &str)] = &[
    ("Core", include_str!("../stubs/Core.php")),
    ("standard", include_str!("../stubs/standard.php")),
    ("date", include_str!("../stubs/date.php")),
    ("SPL", include_str!("../stubs/SPL.php")),
    ("pcre", include_str!("../stubs/pcre.php")),
    ("json", include_str!("../stubs/json.php")),
    ("mbstring", include_str!("../stubs/mbstring.php")),
    ("ctype", include_str!("../stubs/ctype.php")),
    ("random", include_str!("../stubs/random.php")),
    ("filter", include_str!("../stubs/filter.php")),
    ("hash", include_str!("../stubs/hash.php")),
    ("intl", include_str!("../stubs/intl.php")),
    ("Reflection", include_str!("../stubs/Reflection.php")),
    ("PDO", include_str!("../stubs/PDO.php")),
    ("tokenizer", include_str!("../stubs/tokenizer.php")),
    ("session", include_str!("../stubs/session.php")),
    ("dom", include_str!("../stubs/dom.php")),
    ("SimpleXML", include_str!("../stubs/SimpleXML.php")),
    ("xmlwriter", include_str!("../stubs/xmlwriter.php")),
    ("xmlreader", include_str!("../stubs/xmlreader.php")),
    ("xml", include_str!("../stubs/xml.php")),
    ("libxml", include_str!("../stubs/libxml.php")),
    ("curl", include_str!("../stubs/curl.php")),
    ("sodium", include_str!("../stubs/sodium.php")),
    ("openssl", include_str!("../stubs/openssl.php")),
    ("zip", include_str!("../stubs/zip.php")),
    ("zlib", include_str!("../stubs/zlib.php")),
    ("fileinfo", include_str!("../stubs/fileinfo.php")),
    ("iconv", include_str!("../stubs/iconv.php")),
    ("bcmath", include_str!("../stubs/bcmath.php")),
];

/// The directory of the virtual stub files: `<php>/standard.php`. It is a relative path that no
/// project file can have.
const DIR: &str = "<php>";

struct Stubs {
    sources: Vec<Rc<Source>>,
    /// The source of each declaration. The names of the classes and of the functions are in
    /// lowercase: PHP finds them with no case. The names of the constants keep their case.
    by_name: HashMap<(SymbolKind, String), usize>,
    symbols: [Rc<Vec<Symbol>>; 3],
}

thread_local! {
    static STUBS_INDEX: OnceCell<Rc<Stubs>> = const { OnceCell::new() };
}

fn key(kind: SymbolKind, fqn: &str) -> (SymbolKind, String) {
    (kind, if kind == SymbolKind::Const { fqn.to_string() } else { fqn.to_lowercase() })
}

fn stubs() -> Rc<Stubs> {
    STUBS_INDEX.with(|cell| {
        cell.get_or_init(|| {
            let mut by_name = HashMap::new();
            let mut symbols: [Vec<Symbol>; 3] = Default::default();
            let mut sources = Vec::new();
            for (i, (extension, text)) in STUBS.iter().enumerate() {
                let source = Source::new(PathBuf::from(DIR).join(format!("{extension}.php")), text.to_string());
                let parsed = &source.parsed;
                let declared = [
                    (SymbolKind::Class, parsed.classes.iter().map(|d| &d.fqn).collect::<Vec<_>>()),
                    (SymbolKind::Function, parsed.functions.iter().map(|d| &d.fqn).collect()),
                    (SymbolKind::Const, parsed.constants.iter().map(|d| &d.fqn).collect()),
                ];

                for (kind, fqns) in declared {
                    for fqn in fqns {
                        // The first declaration wins: an overload (`strtr`) or a later extension.
                        if let Entry::Vacant(entry) = by_name.entry(key(kind, fqn)) {
                            entry.insert(i);
                            symbols[kind as usize].push(Symbol { kind, fqn: fqn.clone(), file: source.file.clone() });
                        }
                    }
                }

                sources.push(source);
            }

            Rc::new(Stubs { sources, by_name, symbols: symbols.map(Rc::new) })
        })
        .clone()
    })
}

/// True for a virtual stub file.
pub fn is_stub(file: &Path) -> bool {
    file.starts_with(DIR)
}

/// The extension of a stub file: `mbstring` for `<php>/mbstring.php`.
pub fn extension(file: &Path) -> Option<&'static str> {
    if !is_stub(file) {
        return None;
    }

    let stem = file.file_stem()?.to_str()?;

    STUBS.iter().map(|(e, _)| *e).find(|e| *e == stem)
}

/// Where a built-in symbol comes from, for a hover or a completion doc: ``PHP built-in (`date`)``.
pub fn origin(file: &Path) -> Option<String> {
    extension(file).map(|e| format!("PHP built-in (`{e}`)"))
}

/// The parsed stub file.
pub fn source(file: &Path) -> Option<Rc<Source>> {
    if !is_stub(file) {
        return None;
    }

    stubs().sources.iter().find(|s| s.file == file).cloned()
}

/// The stub file that declares a class, a function or a constant (no case for the classes and
/// the functions, with case for the constants, as in PHP).
pub fn file_of(kind: SymbolKind, fqn: &str) -> Option<PathBuf> {
    let stubs = stubs();
    let i = *stubs.by_name.get(&key(kind, fqn.trim_start_matches('\\')))?;

    Some(stubs.sources[i].file.clone())
}

/// All the stub symbols of a kind.
pub fn symbols(kind: SymbolKind) -> Rc<Vec<Symbol>> {
    stubs().symbols[kind as usize].clone()
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::time::Instant;

    #[test]
    fn each_stub_file_parses_and_declares_symbols() {
        for (name, _) in STUBS {
            let file = PathBuf::from(DIR).join(format!("{name}.php"));
            let source = source(&file).unwrap_or_else(|| panic!("no source for {name}"));
            let parsed = &source.parsed;
            let count = parsed.classes.len() + parsed.functions.len() + parsed.constants.len();
            assert!(count > 0, "{name} declares no symbol");
            assert_eq!(extension(&file), Some(*name));
        }
    }

    #[test]
    fn each_stub_file_has_the_header_of_the_same_release() {
        let release = |text: &str| text.lines().find_map(|l| l.split("JetBrains/phpstorm-stubs ").nth(1)).map(str::to_string);
        let first = release(STUBS[0].1).expect("no release in the header of Core.php");

        for (extension, text) in STUBS {
            assert!(text.starts_with("<?php\n"), "{extension}");
            assert!(text.contains("Generated by generate.php. Do not edit."), "{extension}");
            assert!(text.contains("Apache-2.0"), "{extension}");
            assert_eq!(release(text).as_deref(), Some(first.as_str()), "{extension}");
        }

        assert!(first.starts_with('v'), "{first}");
    }

    #[test]
    fn finds_the_file_of_a_symbol() {
        assert_eq!(file_of(SymbolKind::Class, "datetimeimmutable"), Some(PathBuf::from("<php>/date.php")));
        assert_eq!(file_of(SymbolKind::Class, "Random\\Randomizer"), Some(PathBuf::from("<php>/random.php")));
        assert_eq!(file_of(SymbolKind::Function, "MB_STRLEN"), Some(PathBuf::from("<php>/mbstring.php")));
        assert_eq!(file_of(SymbolKind::Const, "PHP_EOL"), Some(PathBuf::from("<php>/Core.php")));
        assert_eq!(file_of(SymbolKind::Const, "php_eol"), None);
        assert_eq!(file_of(SymbolKind::Class, "Dom\\Document"), Some(PathBuf::from("<php>/dom.php")));
        assert_eq!(file_of(SymbolKind::Class, "reflectionclass"), Some(PathBuf::from("<php>/Reflection.php")));
        assert_eq!(file_of(SymbolKind::Const, "CURLOPT_URL"), Some(PathBuf::from("<php>/curl.php")));
        assert_eq!(file_of(SymbolKind::Class, "Redis"), None);
        assert!(symbols(SymbolKind::Function).iter().any(|s| s.fqn == "str_contains"));
    }

    #[test]
    fn a_stub_is_not_a_project_file() {
        assert!(is_stub(Path::new("<php>/Core.php")));
        assert!(!is_stub(Path::new("/app/src/Core.php")));
        assert_eq!(extension(Path::new("<php>/nope.php")), None);
        assert!(source(Path::new("/app/<php>/Core.php")).is_none());
    }

    /// The time of the first parse of the stubs: `cargo test -p phemc-lsp stubs_parse_time -- --ignored --nocapture`.
    #[test]
    #[ignore]
    fn stubs_parse_time() {
        let start = Instant::now();
        let count = symbols(SymbolKind::Function).len() + symbols(SymbolKind::Class).len() + symbols(SymbolKind::Const).len();
        println!("parsed {count} stub symbols in {:?}", start.elapsed());
    }
}
