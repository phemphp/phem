//! `phemc fmt`: formats the markup of the `.phem` files (see `phemc_fmt`).

use anyhow::{bail, Context, Result};
use phemc_fmt::{Diagnostic, Indent, Options};
use std::collections::BTreeSet;
use std::path::{Path, PathBuf};

/// The directories that a walk skips: the Composer packages, the build output and the npm packages.
const SKIPPED_DIRS: &[&str] = &["vendor", "var", "node_modules"];

enum Outcome {
    Unchanged,
    Changed,
    Invalid(String, Diagnostic),
}

/// Formats the `.phem` files of `paths`. With `check`, it writes nothing. Returns false when a
/// file does not parse, or with `check` when a file is not formatted. A file that does not parse
/// does not stop the other files.
pub fn run(paths: &[PathBuf], check: bool, indent: &str) -> Result<bool> {
    let options = Options { indent: parse_indent(indent)? };
    let files = files(paths)?;

    let (mut changed, mut invalid) = (0, 0);
    for file in &files {
        match format_file(file, &options, check)? {
            Outcome::Unchanged => {}
            Outcome::Changed if check => {
                changed += 1;
                println!("{} is not formatted", file.display());
            }
            Outcome::Changed => {
                changed += 1;
                println!("Formatted {}", file.display());
            }
            Outcome::Invalid(text, d) => {
                invalid += 1;
                crate::print_diagnostic(&file.display().to_string(), &text, &d, miette::Severity::Error);
            }
        }
    }

    if check && changed > 0 {
        let mut args: Vec<String> = paths.iter().map(|p| p.display().to_string()).collect();
        if indent != "4" {
            args.insert(0, format!("--indent {indent}"));
        }

        eprintln!("phemc: {changed} of {} files are not formatted. Run `phemc fmt {}`.", files.len(), args.join(" "));
    }

    Ok(invalid == 0 && !(check && changed > 0))
}

/// The indent unit: `tab`, or a number of spaces from 1 to 16.
fn parse_indent(indent: &str) -> Result<Indent> {
    if indent == "tab" {
        return Ok(Indent::Tab);
    }

    match indent.parse::<usize>() {
        Ok(n @ 1..=16) => Ok(Indent::Spaces(n)),
        _ => bail!("the indent must be a number of spaces from 1 to 16, or `tab`, not `{indent}`"),
    }
}

/// The `.phem` files of `paths`, sorted and without duplicates: a file as it is, and the `.phem`
/// files of a directory. The walk skips the `vendor/`, `var/` and `node_modules/` directories.
fn files(paths: &[PathBuf]) -> Result<Vec<PathBuf>> {
    let mut files = BTreeSet::new();
    for path in paths {
        if path.is_file() {
            if !is_phem(path) {
                bail!("{} is not a .phem file", path.display());
            }

            files.insert(path.clone());
            continue;
        }

        if !path.is_dir() {
            bail!("{} does not exist", path.display());
        }

        let found = walkdir::WalkDir::new(path)
            .into_iter()
            .filter_entry(|e| e.depth() == 0 || !(e.file_type().is_dir() && SKIPPED_DIRS.contains(&e.file_name().to_string_lossy().as_ref())))
            .filter_map(Result::ok)
            .map(|e| e.into_path())
            .filter(|p| p.is_file() && is_phem(p));
        files.extend(found);
    }

    Ok(files.into_iter().collect())
}

fn is_phem(path: &Path) -> bool {
    path.extension().is_some_and(|e| e == "phem")
}

/// Formats one file. It writes the file only when it changed and `check` is false.
fn format_file(path: &Path, options: &Options, check: bool) -> Result<Outcome> {
    let text = std::fs::read_to_string(path).with_context(|| format!("cannot read {}", path.display()))?;

    let formatted = match phemc_fmt::format(&text, options) {
        Ok(formatted) => formatted,
        Err(d) => return Ok(Outcome::Invalid(text, d)),
    };

    if formatted == text {
        return Ok(Outcome::Unchanged);
    }

    if !check {
        std::fs::write(path, formatted).with_context(|| format!("cannot write {}", path.display()))?;
    }

    Ok(Outcome::Changed)
}

#[cfg(test)]
mod tests {
    use super::*;

    const UNFORMATTED: &str = "<?phem\nreturn <div   class=\"a\">\n  <p>{{x}}</p>\n</div>;\n";
    const FORMATTED: &str = "<?phem\nreturn <div class=\"a\">\n    <p>{{ x }}</p>\n</div>;\n";

    #[test]
    fn checks_and_formats_the_files_of_a_directory() {
        let dir = std::env::temp_dir().join(format!("phemc-cli-fmt-{}", std::process::id()));
        let _ = std::fs::remove_dir_all(&dir);
        std::fs::create_dir_all(dir.join("Ui")).unwrap();
        let file = dir.join("Ui/Card.phem");
        std::fs::write(&file, UNFORMATTED).unwrap();
        std::fs::write(dir.join("notes.txt"), "  not a phem file").unwrap();
        let read = || std::fs::read_to_string(&file).unwrap();

        // `--check` writes nothing.
        assert!(!run(std::slice::from_ref(&dir), true, "4").unwrap());
        assert_eq!(read(), UNFORMATTED);

        assert!(run(std::slice::from_ref(&dir), false, "4").unwrap());
        assert_eq!(read(), FORMATTED);
        assert!(run(std::slice::from_ref(&dir), true, "4").unwrap());

        // A parse error fails the command, and the other files still format.
        let broken = dir.join("Broken.phem");
        std::fs::write(&broken, "<?phem\nreturn <div>;\n").unwrap();
        std::fs::write(&file, UNFORMATTED).unwrap();
        assert!(!run(std::slice::from_ref(&dir), false, "4").unwrap());
        assert_eq!(read(), FORMATTED);
        assert_eq!(std::fs::read_to_string(&broken).unwrap(), "<?phem\nreturn <div>;\n");

        // One file, with tabs.
        std::fs::remove_file(&broken).unwrap();
        assert!(run(std::slice::from_ref(&file), false, "tab").unwrap());
        assert_eq!(read(), FORMATTED.replace("    <p>", "\t<p>"));

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn rejects_a_bad_indent_and_a_missing_path() {
        let missing = std::env::temp_dir().join(format!("phemc-cli-fmt-missing-{}", std::process::id()));

        assert!(run(std::slice::from_ref(&missing), true, "x").is_err());
        assert!(run(std::slice::from_ref(&missing), true, "0").is_err());
        assert!(run(&[missing], true, "4").is_err());
        assert_eq!(parse_indent("tab").unwrap(), Indent::Tab);
        assert_eq!(parse_indent("2").unwrap(), Indent::Spaces(2));
    }
}
