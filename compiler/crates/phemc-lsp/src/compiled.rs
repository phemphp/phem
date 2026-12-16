//! The compiled output of a `.phem` file: its PHP file and its Twig templates in the build
//! directory of `phemc build` (`var/phem`). The manifest of the build (`manifest.json`) maps each
//! template to its `.phem` file. The template of a markup is `<key>.<index>.twig`, with the index
//! of the markup in the file (see `phemc_analyze::template_name()`).
//!
//! Two source dirs of an app (one for each kernel) can have a file with the same key, and the
//! build dir has the files of one of them: the output of a file must come from its source path.

use serde_json::Value;
use std::path::{Path, PathBuf};

/// The compiled files of one `.phem` file.
#[derive(Debug, PartialEq)]
pub struct Compiled {
    /// The compiled PHP file. It keeps the line numbers of the `.phem` file.
    pub php: Option<PathBuf>,
    /// The templates, in the order of their markup in the file.
    pub templates: Vec<Template>,
}

#[derive(Debug, PartialEq)]
pub struct Template {
    /// The name of the template (`Ui/Counter.1.twig`).
    pub name: String,
    pub path: PathBuf,
    /// The line of the `.phem` file where the markup starts, from 0.
    pub line: u32,
    /// The template of the markup at the cursor.
    pub current: bool,
}

/// The compiled files of the file with the build key `key` (`Ui/Counter.phem`, see
/// `SourceInput::rel`) and the path `source` from the project root (`src/Ui/Counter.phem`, see
/// `SourceInput::path`). `text` is the text of the file, and `offset` is the cursor. `shown` is the
/// build directory as the message shows it.
pub fn compiled(build: &Path, shown: &str, key: &str, source: &str, text: &str, offset: usize) -> Result<Compiled, String> {
    let Ok(json) = std::fs::read_to_string(build.join("manifest.json")) else {
        return Err(format!("No build output in `{shown}`. Run `phemc build`."));
    };

    let manifest: Value = serde_json::from_str(&json).map_err(|e| format!("Cannot read `{shown}/manifest.json`: {e}"))?;
    let stem = key.strip_suffix(".phem").unwrap_or(key);
    let current = markup_at(text, offset).map(|index| phemc_analyze::template_name(key, index));

    let mut others: Vec<String> = Vec::new();
    let mut templates: Vec<(usize, Template)> = manifest["templates"]
        .as_object()
        .into_iter()
        .flatten()
        .filter_map(|(name, entry)| {
            let index = name.strip_prefix(stem)?.strip_prefix('.')?.strip_suffix(".twig")?.parse::<usize>().ok()?;

            // A file of another source dir, with the same key.
            if let Some(other) = entry["source"].as_str().filter(|s| *s != source) {
                others.push(other.to_string());
                return None;
            }

            let line = entry["line"].as_u64().unwrap_or(1).saturating_sub(1) as u32;
            let template = Template { name: name.clone(), path: build.join("templates").join(name), line, current: current.as_ref() == Some(name) };

            Some((index, template))
        })
        .collect();
    templates.sort_by_key(|(index, _)| *index);

    let php = build.join("php").join(format!("{stem}.php"));
    let php = match php_source(&php) {
        Some(other) if other != source => {
            others.push(other);
            None
        }
        _ => php.is_file().then_some(php),
    };

    if php.is_none() && templates.is_empty() {
        if let Some(other) = others.first() {
            return Err(format!("`{shown}` has the build of `{other}`, not of this file: it is the build of another source directory."));
        }

        return Err(format!("No compiled output for this file in `{shown}`. Run `phemc build`."));
    }

    Ok(Compiled { php, templates: templates.into_iter().map(|(_, t)| t).collect() })
}

/// The source of a compiled PHP file, from its first line
/// (`<?php /* compiled by phemc from src/Ui/Counter.phem; do not edit */`).
fn php_source(php: &Path) -> Option<String> {
    let mut first = String::new();
    std::io::BufRead::read_line(&mut std::io::BufReader::new(std::fs::File::open(php).ok()?), &mut first).ok()?;

    let (_, rest) = first.split_once("compiled by phemc from ")?;

    rest.split_once(';').map(|(source, _)| source.to_string())
}

/// The index of the innermost markup at an offset, or `None` outside the markup (or when the file
/// does not lex).
fn markup_at(text: &str, offset: usize) -> Option<usize> {
    let lexed = phemc_syntax::php::lex(text).ok()?;

    lexed.markups.iter().enumerate().filter(|(_, m)| m.span.start <= offset && offset <= m.span.end).min_by_key(|(_, m)| m.span.end - m.span.start).map(|(index, _)| index)
}

#[cfg(test)]
mod tests {
    use super::*;

    const COUNTER: &str = "<?phem\nnamespace App\\Ui;\n\nfunction Tally()\n{\n    return <p>{{ 1 }}</p>;\n}\n\nfunction Counter()\n{\n    $count = 0;\n\n    return (\n        <output>{{ count }}</output>\n    );\n}\n";

    fn build(manifest: &str, files: &[&str]) -> PathBuf {
        let dir = crate::tests::temp_dir().join("var/phem");
        std::fs::create_dir_all(&dir).unwrap();
        std::fs::write(dir.join("manifest.json"), manifest).unwrap();
        for f in files {
            std::fs::create_dir_all(dir.join(f).parent().unwrap()).unwrap();
            std::fs::write(dir.join(f), "").unwrap();
        }

        dir
    }

    const MANIFEST: &str = r#"{"templates": {
        "Ui/Counter.1.twig": {"source": "src/Ui/Counter.phem", "line": 14},
        "Ui/Counter.0.twig": {"source": "src/Ui/Counter.phem", "line": 6},
        "Ui/CounterPage.0.twig": {"source": "src/Ui/CounterPage.phem", "line": 3}
    }}"#;

    #[test]
    fn gives_the_php_file_and_the_templates_of_a_file() {
        let dir = build(MANIFEST, &["php/Ui/Counter.php"]);
        let at = |needle: &str| compiled(&dir, "var/phem", "Ui/Counter.phem", "src/Ui/Counter.phem", COUNTER, COUNTER.find(needle).unwrap()).unwrap();

        // In the markup of `Counter()`: its template is the current one.
        let output = at("count }}");
        assert_eq!(output.php, Some(dir.join("php/Ui/Counter.php")));
        assert_eq!(
            output.templates,
            [
                Template { name: "Ui/Counter.0.twig".into(), path: dir.join("templates/Ui/Counter.0.twig"), line: 5, current: false },
                Template { name: "Ui/Counter.1.twig".into(), path: dir.join("templates/Ui/Counter.1.twig"), line: 13, current: true },
            ],
            "`Ui/CounterPage.0.twig` is the template of another file"
        );

        assert!(at("<p>").templates[0].current);
        assert!(at("$count").templates.iter().all(|t| !t.current), "PHP code is in no markup");

        std::fs::remove_dir_all(dir.parent().unwrap().parent().unwrap()).unwrap();
    }

    #[test]
    fn a_file_without_build_output_gives_an_error() {
        let dir = build(MANIFEST, &[]);

        assert_eq!(compiled(&dir, "var/phem", "Ui/Other.phem", "src/Ui/Other.phem", COUNTER, 0), Err("No compiled output for this file in `var/phem`. Run `phemc build`.".into()));
        assert_eq!(compiled(&dir.join("missing"), "var/phem", "Ui/Counter.phem", "src/Ui/Counter.phem", COUNTER, 0), Err("No build output in `var/phem`. Run `phemc build`.".into()));

        // A file without markup has its PHP file only.
        std::fs::create_dir_all(dir.join("php")).unwrap();
        std::fs::write(dir.join("php/Plain.php"), "").unwrap();
        assert_eq!(compiled(&dir, "var/phem", "Plain.phem", "src/Plain.phem", "<?phem\n", 0), Ok(Compiled { php: Some(dir.join("php/Plain.php")), templates: vec![] }));

        std::fs::remove_dir_all(dir.parent().unwrap().parent().unwrap()).unwrap();
    }

    #[test]
    fn a_file_of_another_source_dir_with_the_same_key_has_no_output() {
        // `var/phem` is the build of `src`. The admin kernel has a file with the same key.
        let dir = build(MANIFEST, &[]);
        std::fs::create_dir_all(dir.join("php/Ui")).unwrap();
        std::fs::write(dir.join("php/Ui/Counter.php"), "<?php /* compiled by phemc from src/Ui/Counter.phem; do not edit */\n").unwrap();

        assert_eq!(
            compiled(&dir, "var/phem", "Ui/Counter.phem", "apps/admin/src/Ui/Counter.phem", COUNTER, 0),
            Err("`var/phem` has the build of `src/Ui/Counter.phem`, not of this file: it is the build of another source directory.".into())
        );
        assert_eq!(compiled(&dir, "var/phem", "Ui/Counter.phem", "src/Ui/Counter.phem", COUNTER, 0).unwrap().php, Some(dir.join("php/Ui/Counter.php")));

        // A PHP file of another source, with no template.
        std::fs::write(dir.join("php/Plain.php"), "<?php /* compiled by phemc from src/Plain.phem; do not edit */\n").unwrap();
        assert!(compiled(&dir, "var/phem", "Plain.phem", "apps/admin/src/Plain.phem", "<?phem\n", 0).unwrap_err().contains("`src/Plain.phem`"));

        std::fs::remove_dir_all(dir.parent().unwrap().parent().unwrap()).unwrap();
    }
}
