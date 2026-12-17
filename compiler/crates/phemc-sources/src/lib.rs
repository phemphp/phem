//! The source roots of a project: the source dir of the app, and the `.phem` roots of the
//! Composer packages. `phemc` compiles all of them in one build.
//!
//! A package gives its root in its `composer.json`: `"extra": {"phem": {"source": "components"}}`.
//! The installed packages come from `<vendor dir>/composer/installed.json` (see [`vendor_dir`]).
//! The root package (the project itself) can give a root too: the tests of a package compile it
//! as a package.
//!
//! A package can also give the texts for the coding agents (see `phemc_knowledge`):
//! `"extra": {"phem": {"source": "src", "examples": "examples", "guide": "README.md"}}`. The
//! examples are `.phem` files that show how to use the components. The build of an app does not
//! compile them (see [`examples_root`]).
//!
//! The source dir of the app is the one that the command gives (`--src`), or a dir of
//! `autoload.psr-4` in the root `composer.json` (see [`AppDirs`]).

mod app_dirs;

pub use app_dirs::AppDirs;
use phemc_codegen::SourceInput;
use serde_json::Value;
use std::collections::{HashMap, HashSet};
use std::fmt;
use std::path::{Component, Path, PathBuf};

/// A directory of `.phem` files.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct SourceRoot {
    /// The directory on disk.
    pub dir: PathBuf,
    /// The directory from the project root, with `/` separators (`src`, `vendor/acme/ui/components`).
    pub path: String,
    /// The start of the key of each file in the build: `""` for the app, `vendor/<package>/` for
    /// a package.
    pub prefix: String,
    /// The Composer package, or `None` for the app.
    pub package: Option<String>,
    /// Whether the package comes from `installed.json` (not the root package).
    pub installed: bool,
    /// The real directory of a package root that is a link (a Composer path repository), as the
    /// editor sees it: in the project, with the project dir that `roots()` got. `None` when the
    /// root is not a link.
    pub real_dir: Option<PathBuf>,
    /// The directory of the examples of a package (`extra.phem.examples`), on disk. The build
    /// does not read it, except with [`examples_root`].
    pub examples: Option<PathBuf>,
    /// The guide of a package for the coding agents (`extra.phem.guide`): a Markdown file, on disk.
    pub guide: Option<PathBuf>,
}

#[derive(Debug)]
pub struct Error(String);

impl fmt::Display for Error {
    fn fmt(&self, f: &mut fmt::Formatter<'_>) -> fmt::Result {
        f.write_str(&self.0)
    }
}

impl std::error::Error for Error {}

/// The roots of a project: the source dir of the app (`src`, relative to `project` or absolute),
/// then the root of the root package, then the roots of the installed packages, by name.
///
/// A missing source dir is an error, except in a package (its root `composer.json` gives
/// `extra.phem.source`): a package with no test app compiles only its own root.
pub fn roots(project: &Path, src: &Path) -> Result<Vec<SourceRoot>, Error> {
    let own = own_root(project)?;
    let mut roots = match app_root(project, src) {
        Ok(app) => vec![app],
        Err(_) if own.is_some() => vec![],
        Err(e) => return Err(e),
    };

    // The root of the package is the source dir of the app: it is the app.
    if let Some(own) = own.filter(|own| roots.first().is_none_or(|app| app.path != own.path)) {
        roots.push(own);
    }

    roots.extend(installed_roots(project)?);

    Ok(roots)
}

/// The roots of a project, or only the source dir of the app when the packages cannot be read (a
/// wrong `extra.phem.source`, a broken `installed.json`), with this error. The tools that run
/// for a long time (`phemc watch`, the language server) still check the app, and they show the
/// error. When the source dir of the app is missing too, it is the error of [`roots`].
pub fn roots_or_app(project: &Path, src: &Path) -> Result<(Vec<SourceRoot>, Option<Error>), Error> {
    let e = match roots(project, src) {
        Ok(roots) => return Ok((roots, None)),
        Err(e) => e,
    };

    match app_root(project, src) {
        Ok(app) => Ok((vec![app], Some(e))),
        Err(_) => Err(e),
    }
}

/// The roots of a project with more than one source dir of the app (see `AppDirs::with_phem`),
/// for the lists of the coding agents: the source dirs, then the packages, as in [`roots_or_app`]
/// for the first dir. A build compiles one source dir: see [`roots`].
///
/// Two source dirs can have a file with the same path (`Layout/Layout.phem`), so the key of a file
/// of the app starts with the path of its dir. A source dir that is the root of the root package
/// is the app, as in [`roots`].
pub fn roots_or_apps(project: &Path, dirs: &[PathBuf]) -> Result<(Vec<SourceRoot>, Option<Error>), Error> {
    let Some((first, others)) = dirs.split_first() else {
        return Err(Error("no source directory".into()));
    };

    let (mut roots, error) = roots_or_app(project, first)?;
    if others.is_empty() {
        return Ok((roots, error));
    }

    // The other source dirs, after the first one.
    let apps: Vec<SourceRoot> = others.iter().filter_map(|d| app_root(project, d).ok()).collect();
    roots.retain(|r| r.installed || r.package.is_none() || apps.iter().all(|a| a.path != r.path));
    let at = roots.iter().take_while(|r| r.package.is_none()).count();
    roots.splice(at..at, apps);

    for root in roots.iter_mut().filter(|r| r.package.is_none()) {
        root.prefix = format!("{}/", root.path);
    }

    Ok((roots, error))
}

/// The source dir of the app only.
fn app_root(project: &Path, src: &Path) -> Result<SourceRoot, Error> {
    let dir = project.join(src);
    if !dir.is_dir() {
        return Err(Error(format!("source directory `{}` does not exist", src.display())));
    }

    Ok(SourceRoot { path: from_root(project, &dir), dir, prefix: String::new(), package: None, installed: false, real_dir: None, examples: None, guide: None })
}

/// The root of the root package (the project itself), as a package.
fn own_root(project: &Path) -> Result<Option<SourceRoot>, Error> {
    let Some(composer) = read_json(&project.join("composer.json"))? else {
        return Ok(None);
    };

    if phem_source(&composer).is_none() {
        return Ok(None);
    }

    let name = composer.get("name").and_then(Value::as_str).ok_or_else(|| Error("the root `composer.json` gives `extra.phem.source`, but no `name`".into()))?;

    package_root(project, project, name, &composer, false).map(Some)
}

/// The Composer vendor dir of a project, as Composer finds it: the `COMPOSER_VENDOR_DIR`
/// environment variable, the `config.vendor-dir` of the root `composer.json`, or `vendor`.
pub fn vendor_dir(project: &Path) -> PathBuf {
    vendor_dir_with(project, std::env::var("COMPOSER_VENDOR_DIR").ok())
}

/// The vendor dir, with the value of `COMPOSER_VENDOR_DIR` (the tests give it).
fn vendor_dir_with(project: &Path, env: Option<String>) -> PathBuf {
    let configured = env.filter(|d| !d.is_empty()).or_else(|| {
        let composer = read_json(&project.join("composer.json")).ok().flatten()?;
        composer.pointer("/config/vendor-dir").and_then(Value::as_str).map(String::from)
    });

    project.join(configured.as_deref().unwrap_or("vendor"))
}

/// The roots of the installed packages, by name (the language server indexes their components).
pub fn installed_roots(project: &Path) -> Result<Vec<SourceRoot>, Error> {
    let composer_dir = vendor_dir(project).join("composer");
    let Some(installed) = read_json(&composer_dir.join("installed.json"))? else {
        return Ok(vec![]);
    };

    // Composer 2 has `{"packages": [...]}`, Composer 1 has the list.
    let list = installed.get("packages").unwrap_or(&installed).as_array().cloned().unwrap_or_default();
    let mut roots = Vec::new();
    for package in &list {
        let (Some(name), Some(_)) = (package.get("name").and_then(Value::as_str), phem_source(package)) else {
            continue;
        };

        // Composer 1 has no `install-path`: the package is in `vendor/<name>`.
        let install = package.get("install-path").and_then(Value::as_str).map_or_else(|| format!("../{name}"), String::from);
        roots.push(package_root(project, &composer_dir.join(install), name, package, true)?);
    }

    roots.sort_by(|a, b| a.package.cmp(&b.package));

    Ok(roots)
}

/// The `.phem` files of the roots, in the order of the roots. An open document (the language
/// server) replaces its file on disk. The editor can open a file of a linked package at its real
/// path (see `SourceRoot::real_dir`): this document replaces the file too.
pub fn read(roots: &[SourceRoot], open: &HashMap<PathBuf, String>) -> Result<Vec<SourceInput>, Error> {
    read_with(roots, |root, file, inner| match open_text(open, root, file, inner) {
        Some(text) => Ok(text.clone()),
        None => read_file(file),
    })
}

/// The text of an open document for a file of a root (`inner` is the path in the root): the
/// document at the path of the file, or at its real path for a linked root (see
/// `SourceRoot::real_dir`).
pub fn open_text<'a>(open: &'a HashMap<PathBuf, String>, root: &SourceRoot, file: &Path, inner: &Path) -> Option<&'a String> {
    open.get(file).or_else(|| open.get(&root.real_dir.as_ref()?.join(inner)))
}

/// The text of a file on disk.
pub fn read_file(file: &Path) -> Result<String, Error> {
    std::fs::read_to_string(file).map_err(|e| Error(format!("cannot read {}: {e}", file.display())))
}

/// The `.phem` files of the roots, with the text that `text_of(root, file, path in the root)`
/// gives: the language server keeps the files of the packages in memory.
///
/// A root does not read the directory of another root (a test app in the root `.` of a package)
/// or the examples dir of a package,
/// nor a Composer vendor dir (with `composer/installed.json`), `node_modules` or `.git` in it. Two files with the same key in the
/// build (an app file in `src/vendor/acme/ui/`, and a file of the package `acme/ui`) are an error.
pub fn read_with(roots: &[SourceRoot], mut text_of: impl FnMut(&SourceRoot, &Path, &Path) -> Result<String, Error>) -> Result<Vec<SourceInput>, Error> {
    // The examples of a package are not sources, except as a root (see `examples_root`).
    let dirs: Vec<PathBuf> = roots.iter().map(|r| absolute(&r.dir)).chain(roots.iter().filter_map(|r| r.examples.as_deref()).map(absolute)).collect();
    let mut keys: HashMap<String, String> = HashMap::new();
    let mut inputs = Vec::new();

    for (i, root) in roots.iter().enumerate() {
        let others: HashSet<&PathBuf> = dirs.iter().enumerate().filter(|(j, d)| *j != i && **d != dirs[i]).map(|(_, d)| d).collect();
        let walk = walkdir::WalkDir::new(&root.dir).sort_by_file_name().into_iter().filter_entry(|e| {
            let skipped = || matches!(e.file_name().to_str(), Some("node_modules" | ".git")) || e.path().join("composer/installed.json").is_file() || others.contains(&absolute(e.path()));

            e.depth() == 0 || !e.file_type().is_dir() || !skipped()
        });

        for entry in walk {
            let entry = entry.map_err(|e| Error(e.to_string()))?;
            let file = entry.path();
            if !entry.file_type().is_file() || file.extension().is_none_or(|e| e != "phem") {
                continue;
            }

            let inner_path = file.strip_prefix(&root.dir).map_err(|e| Error(e.to_string()))?;
            let inner = inner_path.to_string_lossy().replace('\\', "/");
            // A root at the project root has an empty path.
            let path = if root.path.is_empty() { inner.clone() } else { format!("{}/{inner}", root.path) };
            let input = SourceInput { rel: format!("{}{inner}", root.prefix), path, package: root.package.clone(), text: text_of(root, file, inner_path)? };

            if let Some(other) = keys.insert(input.rel.clone(), input.path.clone()) {
                return Err(Error(format!("the files `{other}` and `{}` have the same key `{}` in the build: rename or move one of them", input.path, input.rel)));
            }

            inputs.push(input);
        }
    }

    Ok(inputs)
}

fn phem_source(package: &Value) -> Option<&str> {
    phem_extra(package, "source")
}

/// A key of `extra.phem` of a package.
fn phem_extra<'a>(package: &'a Value, key: &str) -> Option<&'a str> {
    package.pointer(&format!("/extra/phem/{key}")).and_then(Value::as_str)
}

fn package_root(project: &Path, base: &Path, name: &str, package: &Value, installed: bool) -> Result<SourceRoot, Error> {
    let source = phem_source(package).unwrap_or_default();
    let dir = package_path(base, name, "source", source, "source dir", Path::is_dir)?;

    // The texts for the coding agents.
    let examples = phem_extra(package, "examples").map(|e| package_path(base, name, "examples", e, "examples dir", Path::is_dir)).transpose()?;
    let guide = phem_extra(package, "guide").map(|g| package_path(base, name, "guide", g, "guide", Path::is_file)).transpose()?;

    let path = from_root(project, &dir);
    let real_dir = real_dir(project, &path);

    Ok(SourceRoot { path, dir, prefix: format!("vendor/{name}/"), package: Some(name.to_string()), installed, real_dir, examples, guide })
}

/// The path of `extra.phem.<key>` in the package dir `base`. It must be a path in the package,
/// and `exists` must accept it.
fn package_path(base: &Path, name: &str, key: &str, value: &str, what: &str, exists: fn(&Path) -> bool) -> Result<PathBuf, Error> {
    if Path::new(value).is_absolute() {
        return Err(Error(format!("the package `{name}` gives an absolute `extra.phem.{key}` (`{value}`): give a path in the package")));
    }

    let path = normalize(&base.join(value));
    if !exists(&path) {
        return Err(Error(format!("the package `{name}` gives the {what} `{value}`, but `{}` does not exist", path.display())));
    }

    Ok(path)
}

/// The examples of a package as a source root, for a build that compiles them (the demo of the
/// package: `phemc build src --examples-of acme/ui`). Their keys start with
/// `vendor/<package>/examples/`, so they are not the keys of the files of the package.
pub fn examples_root(project: &Path, roots: &[SourceRoot], package: &str) -> Result<SourceRoot, Error> {
    let root = roots.iter().find(|r| r.package.as_deref() == Some(package)).ok_or_else(|| Error(format!("the package `{package}` is not installed, or it gives no `extra.phem.source`")))?;
    let dir = root.examples.clone().ok_or_else(|| Error(format!("the package `{package}` gives no `extra.phem.examples`")))?;
    let path = from_root(project, &dir);
    let real_dir = real_dir(project, &path);

    Ok(SourceRoot { path, dir, prefix: format!("vendor/{package}/examples/"), package: Some(package.to_string()), installed: root.installed, real_dir, examples: None, guide: None })
}

/// The real directory of a root that is a link, as the editor sees it (see `SourceRoot::real_dir`).
fn real_dir(project: &Path, path: &str) -> Option<PathBuf> {
    let real_project = std::fs::canonicalize(project).ok()?;
    let real = std::fs::canonicalize(project.join(path)).ok()?;
    if real == real_project.join(path) {
        return None;
    }

    // In the project, the path keeps the project dir of the editor (with its links, as `/var` on
    // macOS).
    Some(real.strip_prefix(&real_project).map_or_else(|_| real.clone(), |inner| project.join(inner)))
}

/// The path of a directory from the project root, with `/` separators. A directory outside the
/// project keeps its absolute path.
fn from_root(project: &Path, dir: &Path) -> String {
    let (project, dir) = (absolute(project), absolute(dir));
    let inner = dir.strip_prefix(&project).map(Path::to_path_buf).unwrap_or(dir);

    inner.to_string_lossy().replace('\\', "/")
}

/// The absolute path, with no `.` and `..` parts and no access to the disk (see [`normalize`]).
fn absolute(path: &Path) -> PathBuf {
    normalize(&std::path::absolute(path).unwrap_or_else(|_| path.to_path_buf()))
}

/// Removes the `.` and `..` parts of a path, with no access to the disk: a link of a Composer
/// path repository stays in `vendor/`.
fn normalize(path: &Path) -> PathBuf {
    let mut out = PathBuf::new();
    for part in path.components() {
        match part {
            Component::CurDir => {}
            Component::ParentDir if matches!(out.components().next_back(), Some(Component::Normal(_))) => {
                out.pop();
            }
            _ => out.push(part),
        }
    }

    out
}

fn read_json(file: &Path) -> Result<Option<Value>, Error> {
    let Ok(text) = std::fs::read_to_string(file) else {
        return Ok(None);
    };

    serde_json::from_str(&text).map(Some).map_err(|e| Error(format!("cannot read {}: {e}", file.display())))
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::sync::atomic::{AtomicUsize, Ordering};

    /// A new empty project directory.
    fn project() -> PathBuf {
        static NEXT: AtomicUsize = AtomicUsize::new(0);
        let dir = std::env::temp_dir().join(format!("phemc-sources-{}-{}", std::process::id(), NEXT.fetch_add(1, Ordering::Relaxed)));
        let _ = std::fs::remove_dir_all(&dir);
        std::fs::create_dir_all(dir.join("src")).unwrap();

        dir
    }

    fn write(dir: &Path, file: &str, text: &str) {
        let file = dir.join(file);
        std::fs::create_dir_all(file.parent().unwrap()).unwrap();
        std::fs::write(file, text).unwrap();
    }

    fn summary(roots: &[SourceRoot]) -> Vec<(String, String, Option<String>)> {
        // A root that is not a link has no real dir.
        assert!(roots.iter().all(|r| r.real_dir.is_none()));

        roots.iter().map(|r| (r.path.clone(), r.prefix.clone(), r.package.clone())).collect()
    }

    #[test]
    fn an_app_has_one_root() {
        let dir = project();
        write(&dir, "composer.json", r#"{"name": "acme/app"}"#);

        assert_eq!(summary(&roots(&dir, Path::new("src")).unwrap()), [("src".into(), String::new(), None)]);
        assert!(roots(&dir, Path::new("lib")).unwrap_err().to_string().contains("`lib` does not exist"));
    }

    #[test]
    fn the_installed_packages_with_a_source_are_roots() {
        let dir = project();
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [
            {"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}},
            {"name": "acme/base", "install-path": "../../packages/base", "extra": {"phem": {"source": "src"}}},
            {"name": "symfony/yaml", "install-path": "../symfony/yaml"}
        ]}"#);
        std::fs::create_dir_all(dir.join("vendor/acme/ui/components")).unwrap();
        std::fs::create_dir_all(dir.join("packages/base/src")).unwrap();

        assert_eq!(
            summary(&roots(&dir, Path::new("src")).unwrap()),
            [
                ("src".into(), String::new(), None),
                // A path repository with no link: its directory is outside `vendor/`.
                ("packages/base/src".into(), "vendor/acme/base/".into(), Some("acme/base".into())),
                ("vendor/acme/ui/components".into(), "vendor/acme/ui/".into(), Some("acme/ui".into())),
            ]
        );
    }

    #[test]
    fn only_the_packages_of_installed_json_are_installed() {
        let dir = project();
        write(&dir, "composer.json", r#"{"name": "acme/base", "extra": {"phem": {"source": "components"}}}"#);
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#);
        std::fs::create_dir_all(dir.join("components")).unwrap();
        std::fs::create_dir_all(dir.join("vendor/acme/ui/components")).unwrap();

        let installed: Vec<_> = roots(&dir, Path::new("src")).unwrap().iter().map(|r| (r.package.clone(), r.installed)).collect();
        assert_eq!(installed, [(None, false), (Some("acme/base".into()), false), (Some("acme/ui".into()), true)]);
    }

    #[test]
    fn composer_1_lists_the_packages() {
        let dir = project();
        write(&dir, "vendor/composer/installed.json", r#"[{"name": "acme/ui", "extra": {"phem": {"source": "components"}}}]"#);
        std::fs::create_dir_all(dir.join("vendor/acme/ui/components")).unwrap();

        assert_eq!(summary(&roots(&dir, Path::new("src")).unwrap())[1], ("vendor/acme/ui/components".into(), "vendor/acme/ui/".into(), Some("acme/ui".into())));
    }

    #[test]
    fn the_root_package_is_a_package() {
        let dir = project();
        write(&dir, "composer.json", r#"{"name": "acme/ui", "extra": {"phem": {"source": "components"}}}"#);
        std::fs::create_dir_all(dir.join("components")).unwrap();
        std::fs::create_dir_all(dir.join("tests/app/src")).unwrap();

        assert_eq!(
            summary(&roots(&dir, Path::new("tests/app/src")).unwrap()),
            [("tests/app/src".into(), String::new(), None), ("components".into(), "vendor/acme/ui/".into(), Some("acme/ui".into()))]
        );

        // The root of the package is the source dir of the app: it is the app.
        assert_eq!(summary(&roots(&dir, Path::new("components")).unwrap()), [("components".into(), String::new(), None)]);
        // A package with no test app: its root is enough. In an app, the error stays (see
        // an_app_has_one_root).
        std::fs::remove_dir(dir.join("src")).unwrap();
        assert_eq!(summary(&roots(&dir, Path::new("src")).unwrap()), [("components".into(), "vendor/acme/ui/".into(), Some("acme/ui".into()))]);
    }

    #[test]
    fn a_wrong_source_is_an_error() {
        let dir = project();
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#);
        assert!(roots(&dir, Path::new("src")).unwrap_err().to_string().contains("the package `acme/ui` gives the source dir `components`"));

        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "extra": {"phem": {"source": "/abs"}}}]}"#);
        assert!(roots(&dir, Path::new("src")).unwrap_err().to_string().contains("absolute"));

        write(&dir, "composer.json", r#"{"extra": {"phem": {"source": "components"}}}"#);
        assert!(roots(&dir, Path::new("src")).unwrap_err().to_string().contains("no `name`"));
    }

    #[test]
    fn read_gives_the_key_and_the_path_of_each_file() {
        let dir = project();
        write(&dir, "src/Ui/Home.phem", "<?phem home");
        write(&dir, "src/notes.txt", "not a source");
        write(&dir, "vendor/acme/ui/components/Badge.phem", "<?phem badge");
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#);

        let roots = roots(&dir, Path::new("src")).unwrap();
        let open = HashMap::from([(dir.join("src/Ui/Home.phem"), "<?phem open".to_string())]);
        let inputs: Vec<_> = read(&roots, &open).unwrap().into_iter().map(|i| (i.rel, i.path, i.package, i.text)).collect();

        assert_eq!(
            inputs,
            [
                ("Ui/Home.phem".into(), "src/Ui/Home.phem".into(), None, "<?phem open".into()),
                ("vendor/acme/ui/Badge.phem".into(), "vendor/acme/ui/components/Badge.phem".into(), Some("acme/ui".into()), "<?phem badge".into()),
            ]
        );
    }

    #[cfg(unix)]
    #[test]
    fn read_finds_an_open_document_at_the_real_path_of_a_linked_package() {
        // As a Composer path repository: `vendor/acme/ui` is a link to `packages/ui`.
        let dir = project();
        write(&dir, "packages/ui/components/Badge.phem", "<?phem disk");
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#);
        std::fs::create_dir_all(dir.join("vendor/acme")).unwrap();
        std::os::unix::fs::symlink(dir.join("packages/ui"), dir.join("vendor/acme/ui")).unwrap();

        let roots = roots(&dir, Path::new("src")).unwrap();
        assert_eq!(roots[1].real_dir, Some(dir.join("packages/ui/components")));

        let open = HashMap::from([(dir.join("packages/ui/components/Badge.phem"), "<?phem open".to_string())]);
        let inputs = read(&roots, &open).unwrap();

        assert_eq!((inputs[0].path.as_str(), inputs[0].text.as_str()), ("vendor/acme/ui/components/Badge.phem", "<?phem open"));
    }

    #[test]
    fn a_root_does_not_read_another_root_or_a_vendor_dir() {
        // A package with its root `.`, and a test app in it.
        let dir = project();
        write(&dir, "composer.json", r#"{"name": "acme/ui", "extra": {"phem": {"source": "."}}}"#);
        write(&dir, "Badge.phem", "<?phem badge");
        write(&dir, "tests/app/src/Home.phem", "<?phem home");
        write(&dir, "vendor/other/x/Other.phem", "<?phem other");
        write(&dir, "vendor/composer/installed.json", r#"{"packages": []}"#);

        let inputs: Vec<_> = read(&roots(&dir, Path::new("tests/app/src")).unwrap(), &HashMap::new()).unwrap().into_iter().map(|i| (i.rel, i.path)).collect();
        assert_eq!(inputs, [("Home.phem".into(), "tests/app/src/Home.phem".into()), ("vendor/acme/ui/Badge.phem".into(), "Badge.phem".into())]);
    }

    #[test]
    fn two_files_with_the_same_key_are_an_error() {
        // An app file in `src/vendor/acme/ui/`, and a file of the package `acme/ui`.
        let dir = project();
        write(&dir, "src/vendor/acme/ui/Badge.phem", "<?phem app");
        write(&dir, "vendor/acme/ui/components/Badge.phem", "<?phem package");
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#);

        let error = read(&roots(&dir, Path::new("src")).unwrap(), &HashMap::new()).unwrap_err().to_string();
        assert_eq!(error, "the files `src/vendor/acme/ui/Badge.phem` and `vendor/acme/ui/components/Badge.phem` have the same key `vendor/acme/ui/Badge.phem` in the build: rename or move one of them");
    }

    #[test]
    fn a_package_gives_its_examples_and_its_guide() {
        let dir = project();
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components", "examples": "examples", "guide": "README.md"}}}]}"#);
        write(&dir, "vendor/acme/ui/components/Badge.phem", "<?phem badge");
        write(&dir, "vendor/acme/ui/examples/BadgeDemo.phem", "<?phem demo");
        write(&dir, "vendor/acme/ui/README.md", "# Acme UI");

        let roots = roots(&dir, Path::new("src")).unwrap();
        assert_eq!(roots[1].examples, Some(dir.join("vendor/acme/ui/examples")));
        assert_eq!(roots[1].guide, Some(dir.join("vendor/acme/ui/README.md")));
        assert_eq!((roots[0].examples.as_ref(), roots[0].guide.as_ref()), (None, None));

        // The build of the app does not compile the examples.
        let keys: Vec<_> = read(&roots, &HashMap::new()).unwrap().into_iter().map(|i| i.rel).collect();
        assert_eq!(keys, ["vendor/acme/ui/Badge.phem"]);

        // The demo of the package compiles them, with their own keys.
        let mut with_examples = roots.clone();
        with_examples.push(examples_root(&dir, &roots, "acme/ui").unwrap());
        let inputs: Vec<_> = read(&with_examples, &HashMap::new()).unwrap().into_iter().map(|i| (i.rel, i.path, i.package)).collect();
        assert_eq!(inputs[1], ("vendor/acme/ui/examples/BadgeDemo.phem".into(), "vendor/acme/ui/examples/BadgeDemo.phem".into(), Some("acme/ui".into())));

        assert!(examples_root(&dir, &roots, "acme/other").unwrap_err().to_string().contains("`acme/other` is not installed"));
    }

    #[test]
    fn a_source_root_of_a_package_does_not_read_its_examples() {
        // The root `.` of a package has the examples dir in it.
        let dir = project();
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": ".", "examples": "examples"}}}]}"#);
        write(&dir, "vendor/acme/ui/Badge.phem", "<?phem badge");
        write(&dir, "vendor/acme/ui/examples/BadgeDemo.phem", "<?phem demo");

        let keys: Vec<_> = read(&roots(&dir, Path::new("src")).unwrap(), &HashMap::new()).unwrap().into_iter().map(|i| i.rel).collect();
        assert_eq!(keys, ["vendor/acme/ui/Badge.phem"]);
    }

    #[test]
    fn a_wrong_examples_dir_or_guide_is_an_error() {
        let dir = project();
        std::fs::create_dir_all(dir.join("vendor/acme/ui/components")).unwrap();
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components", "examples": "demos"}}}]}"#);
        assert!(roots(&dir, Path::new("src")).unwrap_err().to_string().contains("the package `acme/ui` gives the examples dir `demos`"));

        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components", "guide": "AGENTS.md"}}}]}"#);
        assert!(roots(&dir, Path::new("src")).unwrap_err().to_string().contains("the package `acme/ui` gives the guide `AGENTS.md`"));

        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components", "examples": "/abs"}}}]}"#);
        assert!(roots(&dir, Path::new("src")).unwrap_err().to_string().contains("an absolute `extra.phem.examples`"));
    }

    #[test]
    fn a_wrong_package_root_keeps_the_app_root_with_the_error() {
        let dir = project();
        write(&dir, "vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "missing"}}}]}"#);

        let (roots, error) = roots_or_app(&dir, Path::new("src")).unwrap();
        assert_eq!(summary(&roots), [("src".into(), String::new(), None)]);
        assert!(error.unwrap().to_string().contains("the package `acme/ui` gives the source dir `missing`"));

        // With no source dir of the app, it is the error of the roots.
        assert!(roots_or_app(&dir, Path::new("lib")).unwrap_err().to_string().contains("`lib` does not exist"));
    }

    #[test]
    fn the_vendor_dir_comes_from_the_composer_config() {
        let dir = project();
        write(&dir, "composer.json", r#"{"config": {"vendor-dir": "lib/vendor"}}"#);
        write(&dir, "lib/vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#);
        std::fs::create_dir_all(dir.join("lib/vendor/acme/ui/components")).unwrap();

        assert_eq!(vendor_dir(&dir), dir.join("lib/vendor"));
        assert_eq!(summary(&roots(&dir, Path::new("src")).unwrap())[1], ("lib/vendor/acme/ui/components".into(), "vendor/acme/ui/".into(), Some("acme/ui".into())));
    }

    #[test]
    fn an_absolute_source_dir_in_the_project_has_a_path_from_the_root() {
        let dir = project();

        assert_eq!(roots(&dir, &dir.join("src")).unwrap()[0].path, "src");
    }

    #[test]
    fn the_vendor_dir_of_the_environment_comes_first() {
        let dir = project();
        write(&dir, "composer.json", r#"{"config": {"vendor-dir": "lib/vendor"}}"#);

        assert_eq!(vendor_dir_with(&dir, Some("deps".into())), dir.join("deps"));
        assert_eq!(vendor_dir_with(&dir, Some(String::new())), dir.join("lib/vendor"));

        // No environment value and no config: `vendor`.
        let plain = project();
        assert_eq!(vendor_dir_with(&plain, None), plain.join("vendor"));
    }

    #[test]
    fn a_package_outside_the_project_keeps_its_absolute_path() {
        // A custom installer can put a package outside the project.
        let dir = project();
        let outside = project();
        std::fs::create_dir_all(outside.join("ui/components")).unwrap();
        write(&dir, "vendor/composer/installed.json", &format!(r#"{{"packages": [{{"name": "acme/ui", "install-path": "{}", "extra": {{"phem": {{"source": "components"}}}}}}]}}"#, outside.join("ui").display()));

        let roots = roots(&dir, Path::new("src")).unwrap();
        assert_eq!(roots[1].path, outside.join("ui/components").to_string_lossy());
        assert_eq!(roots[1].prefix, "vendor/acme/ui/");
    }
}
