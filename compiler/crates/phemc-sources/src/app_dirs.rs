//! The source dirs of the app, when the command gives none (no `--src`): the PSR-4 dirs of
//! `autoload.psr-4` in the root `composer.json`. An app can have more than one, for example one
//! for each kernel (`"Admin\\": "apps/admin/src/"`, `"App\\": "src/"`). Each one is the source dir
//! of its own build (`phemc build apps/admin/src`).
//!
//! The `.phem` files need no autoload (the build has its own), so `src` is a source dir too when
//! it exists. A PSR-4 dir in another PSR-4 dir (`"App\\Admin\\": "src/Admin/"`) is a part of the
//! outer dir: the build of `src` compiles it. With no dir, the source dir is `src`.

use crate::{absolute, normalize, read_json};
use serde_json::Value;
use std::path::{Path, PathBuf};

/// The source dir when `composer.json` gives no PSR-4 dir.
const DEFAULT: &str = "src";

/// The source dirs of the app, from the project root, by path. There is always one at least.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct AppDirs {
    dirs: Vec<PathBuf>,
}

impl AppDirs {
    /// The outer dirs of the PSR-4 dirs of the root `composer.json` and of `src`, that exist. A
    /// `composer.json` that cannot be read gives `src`: the roots of the project show its error.
    pub fn read(project: &Path) -> Self {
        let composer = read_json(&project.join("composer.json")).ok().flatten();
        let psr4 = composer.as_ref().and_then(|c| c.pointer("/autoload/psr-4")).and_then(Value::as_object);

        // A namespace can have one dir or a list of dirs. `src` counts too.
        let mut dirs: Vec<PathBuf> = psr4
            .into_iter()
            .flat_map(|p| p.values())
            .flat_map(|v| match v {
                Value::Array(list) => list.iter().filter_map(Value::as_str).collect(),
                other => other.as_str().into_iter().collect::<Vec<_>>(),
            })
            .chain([DEFAULT])
            .map(|d| normalize(Path::new(d)))
            .filter(|d| !d.is_absolute() && project.join(d).is_dir())
            .collect();
        dirs.sort();
        dirs.dedup();

        // An inner dir is a part of the build of the outer dir.
        let outer: Vec<PathBuf> = dirs.iter().filter(|d| !dirs.iter().any(|o| o != *d && d.starts_with(o))).cloned().collect();
        if outer.is_empty() {
            return AppDirs { dirs: vec![PathBuf::from(DEFAULT)] };
        }

        AppDirs { dirs: outer }
    }

    pub fn dirs(&self) -> &[PathBuf] {
        &self.dirs
    }

    /// The source dir of a file (from the current dir, or absolute): the dir that has it. A file
    /// outside these dirs (a new file, a snippet) gets the fallback dir.
    pub fn of_file(&self, project: &Path, file: &Path) -> &Path {
        self.holding(project, file).unwrap_or_else(|| self.fallback())
    }

    /// The source dir that has a file (from the current dir, or absolute), or `None`.
    pub fn holding(&self, project: &Path, file: &Path) -> Option<&Path> {
        let file = absolute(file);

        self.dirs.iter().find(|d| file.starts_with(absolute(&project.join(d)))).map(PathBuf::as_path)
    }

    /// The dirs that have `.phem` files: the agents list their components. With no `.phem` file,
    /// the fallback dir.
    pub fn with_phem(&self, project: &Path) -> Vec<PathBuf> {
        let dirs: Vec<PathBuf> = self.dirs.iter().filter(|d| has_phem(project, d)).cloned().collect();
        if dirs.is_empty() {
            return vec![self.fallback().to_path_buf()];
        }

        dirs
    }

    /// `src` when it is a source dir, else the first source dir.
    fn fallback(&self) -> &Path {
        self.dirs.iter().find(|d| *d == Path::new(DEFAULT)).unwrap_or(&self.dirs[0])
    }
}

/// Whether a source dir (from the project root) has a `.phem` file, out of a Composer vendor dir,
/// `node_modules` and `.git`. A dir at the project root (`""`) skips `var` and `public` too: the
/// caches and the build output.
fn has_phem(project: &Path, dir: &Path) -> bool {
    let at_root = dir.as_os_str().is_empty();
    let walk = walkdir::WalkDir::new(project.join(dir)).into_iter().filter_entry(|e| {
        let output = || at_root && e.depth() == 1 && matches!(e.file_name().to_str(), Some("var" | "public"));
        let skipped = || matches!(e.file_name().to_str(), Some("node_modules" | ".git")) || e.path().join("composer/installed.json").is_file() || output();

        e.depth() == 0 || !e.file_type().is_dir() || !skipped()
    });

    walk.filter_map(Result::ok).any(|e| e.file_type().is_file() && e.path().extension().is_some_and(|x| x == "phem"))
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::sync::atomic::{AtomicUsize, Ordering};

    /// A new project with these files.
    fn project(files: &[(&str, &str)]) -> PathBuf {
        static NEXT: AtomicUsize = AtomicUsize::new(0);
        let dir = std::env::temp_dir().join(format!("phemc-app-dirs-{}-{}", std::process::id(), NEXT.fetch_add(1, Ordering::Relaxed)));
        let _ = std::fs::remove_dir_all(&dir);

        for (file, text) in files {
            let file = dir.join(file);
            std::fs::create_dir_all(file.parent().unwrap()).unwrap();
            std::fs::write(file, text).unwrap();
        }

        dir
    }

    fn dirs(app: &AppDirs) -> Vec<&str> {
        app.dirs().iter().map(|d| d.to_str().unwrap()).collect()
    }

    #[test]
    fn the_dirs_are_the_outer_psr4_dirs() {
        let composer = r#"{"autoload": {"psr-4": {"Admin\\": "apps/admin/src/", "App\\": "./src", "App\\Ui\\": "src/Ui/", "Lib\\": ["lib/", "missing/"]}}, "autoload-dev": {"psr-4": {"App\\Tests\\": "tests/"}}}"#;
        let dir = project(&[("composer.json", composer), ("apps/admin/src/Home.phem", ""), ("src/Ui/Card.phem", ""), ("lib/Money.php", ""), ("tests/Fixture.phem", "")]);
        let app = AppDirs::read(&dir);

        // A missing dir does not count, and `autoload-dev` is not the app.
        assert_eq!(dirs(&app), ["apps/admin/src", "lib", "src"]);
        assert_eq!(app.of_file(&dir, &dir.join("apps/admin/src/Home.phem")), Path::new("apps/admin/src"));
        assert_eq!(app.of_file(&dir, &dir.join("src/Ui/Card.phem")), Path::new("src"));

        // Out of the dirs: `src`.
        assert_eq!(app.of_file(&dir, &dir.join("tests/Fixture.phem")), Path::new("src"));
        assert_eq!(app.with_phem(&dir), [PathBuf::from("apps/admin/src"), PathBuf::from("src")]);
    }

    #[test]
    fn with_no_psr4_dir_the_dir_is_src() {
        assert_eq!(dirs(&AppDirs::read(&project(&[]))), ["src"]);
        assert_eq!(dirs(&AppDirs::read(&project(&[("composer.json", "{not json")]))), ["src"]);
        assert_eq!(dirs(&AppDirs::read(&project(&[("composer.json", r#"{"autoload": {"psr-4": {"App\\": "app/"}}}"#)]))), ["src"]);
    }

    #[test]
    fn src_is_a_dir_with_no_psr4_entry() {
        // The `.phem` files of `src` need no autoload.
        let dir = project(&[("composer.json", r#"{"autoload": {"psr-4": {"App\\": "app/"}}}"#), ("app/Kernel.php", ""), ("src/Ui/Home.phem", "")]);
        let app = AppDirs::read(&dir);

        assert_eq!(dirs(&app), ["app", "src"]);
        assert_eq!(app.of_file(&dir, &dir.join("src/Ui/Home.phem")), Path::new("src"));
        assert_eq!(app.with_phem(&dir), [PathBuf::from("src")]);
    }

    #[test]
    fn with_no_src_the_fallback_is_the_first_dir() {
        let dir = project(&[("composer.json", r#"{"autoload": {"psr-4": {"Admin\\": "admin/", "Shop\\": "shop/"}}}"#), ("admin/Admin.php", ""), ("shop/Shop.php", "")]);
        let app = AppDirs::read(&dir);

        assert_eq!(app.of_file(&dir, &dir.join("draft.phem")), Path::new("admin"));
        // No dir has a `.phem` file.
        assert_eq!(app.with_phem(&dir), [PathBuf::from("admin")]);
    }

    #[test]
    fn a_dir_at_the_project_root_has_all_the_files() {
        let dir = project(&[("composer.json", r#"{"autoload": {"psr-4": {"App\\": "", "App\\Admin\\": "admin/"}}}"#), ("admin/Home.phem", "")]);
        let app = AppDirs::read(&dir);

        assert_eq!(dirs(&app), [""]);
        assert_eq!(app.of_file(&dir, &dir.join("admin/Home.phem")), Path::new(""));
    }

    #[test]
    fn the_roots_of_several_dirs_have_the_path_in_the_key() {
        let composer = r#"{"autoload": {"psr-4": {"Admin\\": "apps/admin/src/", "App\\": "src/"}}}"#;
        let dir = project(&[("composer.json", composer), ("apps/admin/src/Layout.phem", ""), ("src/Layout.phem", "")]);
        let dirs = AppDirs::read(&dir).with_phem(&dir);

        let (roots, error) = crate::roots_or_apps(&dir, &dirs).unwrap();
        assert!(error.is_none());
        let keys: Vec<(String, String)> = crate::read(&roots, &Default::default()).unwrap().into_iter().map(|i| (i.rel, i.path)).collect();
        assert_eq!(keys, [("apps/admin/src/Layout.phem".into(), "apps/admin/src/Layout.phem".into()), ("src/Layout.phem".into(), "src/Layout.phem".into())]);

        // One dir: the keys of a build.
        let (roots, _) = crate::roots_or_apps(&dir, &dirs[1..]).unwrap();
        assert_eq!(roots[0].prefix, "");
    }

    #[test]
    fn the_root_of_the_root_package_is_an_app_dir() {
        // The dirs sort to `demo`, `src`: `src` is the app, as with `--src src`.
        let composer = r#"{"name": "acme/ui", "autoload": {"psr-4": {"Acme\\Demo\\": "demo/"}}, "extra": {"phem": {"source": "src"}}}"#;
        let dir = project(&[("composer.json", composer), ("demo/Demo.phem", ""), ("src/Badge.phem", "")]);
        let dirs = AppDirs::read(&dir).with_phem(&dir);

        let (roots, _) = crate::roots_or_apps(&dir, &dirs).unwrap();
        let summary: Vec<(&str, Option<&str>)> = roots.iter().map(|r| (r.path.as_str(), r.package.as_deref())).collect();
        assert_eq!(summary, [("demo", None), ("src", None)]);
    }

    #[test]
    fn a_dir_at_the_project_root_skips_the_output_dirs() {
        let composer = r#"{"autoload": {"psr-4": {"App\\": ""}}}"#;
        let dir = project(&[("composer.json", composer), ("var/cache/Old.phem", ""), ("public/Copy.phem", ""), ("lib/Money.php", "")]);

        assert!(!has_phem(&dir, Path::new("")));
        assert!(has_phem(&dir, Path::new("var")));
    }
}
