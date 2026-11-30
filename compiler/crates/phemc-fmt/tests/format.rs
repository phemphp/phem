//! Snapshot tests of the formatter: each fixture before, and its snapshot after.

use phemc_fmt::{edits, format, Indent, Options};
use std::path::{Path, PathBuf};

const SPACES: Options = Options { indent: Indent::Spaces(4) };

fn fixtures() -> Vec<(String, String)> {
    let dir = Path::new(env!("CARGO_MANIFEST_DIR")).join("tests/fixtures");
    let mut paths: Vec<PathBuf> = std::fs::read_dir(dir).unwrap().map(|e| e.unwrap().path()).collect();
    paths.sort();

    paths
        .into_iter()
        .filter(|p| p.extension().is_some_and(|e| e == "phem"))
        .map(|p| (p.file_stem().unwrap().to_string_lossy().to_string(), std::fs::read_to_string(&p).unwrap()))
        .collect()
}

fn fixture(name: &str) -> String {
    fixtures().into_iter().find(|(n, _)| n == name).unwrap().1
}

fn formatted(src: &str, options: &Options) -> String {
    format(src, options).unwrap_or_else(|d| panic!("{}: {}", d.code, d.message))
}

/// True when the source has two blank lines in a row.
fn has_blank_rows(src: &str) -> bool {
    let blank: Vec<bool> = src.lines().map(|l| l.trim().is_empty()).collect();

    blank.windows(2).any(|w| w[0] && w[1])
}

fn without_whitespace(line: &str) -> String {
    line.chars().filter(|c| !c.is_whitespace()).collect()
}

#[test]
fn formats_each_fixture() {
    for (name, src) in fixtures() {
        insta::assert_snapshot!(name.clone(), formatted(&src, &SPACES));
    }
}

#[test]
fn formats_with_tabs() {
    insta::assert_snapshot!(formatted(&fixture("indent"), &Options { indent: Indent::Tab }));
}

#[test]
fn formats_with_two_spaces() {
    insta::assert_snapshot!(formatted(&fixture("indent"), &Options { indent: Indent::Spaces(2) }));
}

#[test]
fn formatting_is_idempotent() {
    for (name, src) in fixtures() {
        let once = formatted(&src, &SPACES);

        assert_eq!(formatted(&once, &SPACES), once, "{name}");
        assert_eq!(edits(&once, &SPACES).unwrap(), vec![], "{name}: a formatted file gets no edits");
    }
}

#[test]
fn keeps_the_line_breaks() {
    for (name, src) in fixtures().into_iter().filter(|(_, src)| !has_blank_rows(src)) {
        let out = formatted(&src, &SPACES);
        let (before, after): (Vec<_>, Vec<_>) = (src.lines().collect(), out.lines().collect());

        assert_eq!(before.len(), after.len(), "{name}: the number of lines");
        for (b, a) in before.iter().zip(&after) {
            assert_eq!(without_whitespace(b), without_whitespace(a), "{name}");
        }
    }
}

#[test]
fn keeps_the_crlf_line_breaks() {
    for (name, src) in fixtures() {
        let crlf = src.replace('\n', "\r\n");

        assert_eq!(formatted(&crlf, &SPACES), formatted(&src, &SPACES).replace('\n', "\r\n"), "{name}");
    }
}

#[test]
fn keeps_the_php_code() {
    let src = fixture("php");
    let out = formatted(&src, &SPACES);
    let markups: Vec<_> = phemc_syntax::php::lex(&src).unwrap().markups.iter().map(|m| m.span).collect();

    let mut offset = 0;
    for (before, after) in src.lines().zip(out.lines()) {
        let line = (offset, offset + before.len());
        offset += before.len() + 1;

        // The PHP code before a literal on the same line stays too.
        match markups.iter().find(|m| m.start <= line.1 && line.0 < m.end) {
            None => assert_eq!(before, after),
            Some(m) if m.start >= line.0 => assert_eq!(before[..m.start - line.0], after[..m.start - line.0]),
            Some(_) => {}
        }
    }
}

#[test]
fn gives_an_error_on_a_parse_error() {
    let src = "<?phem\nreturn <div>;";

    let error = format(src, &SPACES).expect_err("an unclosed element");
    assert_eq!(error.code, phemc_syntax::diag::codes::UNCLOSED);
    assert!(edits(src, &SPACES).is_err());
}

#[test]
fn formats_the_fixture_app() {
    let dir = Path::new(env!("CARGO_MANIFEST_DIR")).join("../phemc-codegen/tests/fixtures/ok");

    let mut files = Vec::new();
    collect(&dir, &mut files);
    assert!(!files.is_empty());

    for path in files {
        let src = std::fs::read_to_string(&path).unwrap();
        let once = formatted(&src, &SPACES);

        assert!(phemc_syntax::php::lex(&once).is_ok(), "{}: the output parses", path.display());
        assert_eq!(formatted(&once, &SPACES), once, "{}: idempotent", path.display());
    }
}

fn collect(dir: &Path, out: &mut Vec<PathBuf>) {
    let mut entries: Vec<_> = std::fs::read_dir(dir).unwrap().map(|e| e.unwrap().path()).collect();
    entries.sort();

    for path in entries {
        if path.is_dir() {
            collect(&path, out);
        } else if path.extension().is_some_and(|e| e == "phem") {
            out.push(path);
        }
    }
}
