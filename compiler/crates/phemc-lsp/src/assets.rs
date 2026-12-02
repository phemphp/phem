//! The paths of `asset('...')`: the logical paths of AssetMapper and the files of `public/`.
//!
//! The paths of AssetMapper come from the container cache of the `dev` environment
//! (`var/cache/dev/`), as the router cache does: it has all the paths, also the paths that the
//! bundles add. `phem:warmup` writes it (`phemc build` and `phemc watch` run it). The cache has the
//! paths in the arguments of the repository:
//!
//! ```php
//! new \Symfony\Component\AssetMapper\AssetMapperRepository([(\dirname(__DIR__, 4).'/vendor/acme/ui/assets') => 'acme', 'assets/' => ''], \dirname(__DIR__, 4), ['#^(?=[^\\.]).*\\.d\\.ts$#'], true, true);
//! ```
//!
//! With no container cache, the paths come from `framework.asset_mapper.paths` (its mapping form),
//! else `assets/`. Then the paths are not complete: see [`Mapping::checks`].
//!
//! The server reads the directories when it needs them: a completion reads one directory, and a
//! check reads only the file of the path.

use crate::yaml;
use regex::Regex;
use std::cell::RefCell;
use std::path::{Component, Path, PathBuf};
use std::rc::Rc;
use std::sync::LazyLock;
use std::time::SystemTime;

/// The config files of AssetMapper and of the Asset component, relative to the root.
const CONFIG: &[&str] = &["config/packages/asset_mapper.yaml", "config/packages/framework.yaml"];

/// The directory of the container cache of the `dev` environment, relative to the root.
const CACHE_DIR: &str = "var/cache/dev";

static CONTAINER_DIR: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"__DIR__\s*\.\s*'/(Container\w+)/").unwrap());
static PATH_PAIR: LazyLock<Regex> = LazyLock::new(|| {
    Regex::new(r"(?:\(?\s*(?:\\?dirname\(\s*__DIR__\s*(?:,\s*(\d+)\s*)?\)|(__DIR__))\s*\.\s*)?'((?:[^'\\]|\\.)*)'\s*\)?\s*=>\s*'((?:[^'\\]|\\.)*)'").unwrap()
});
static QUOTED: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"'((?:[^'\\]|\\.)*)'").unwrap());

type Stamp = (PathBuf, SystemTime, u64);

/// The asset paths of a project. The cache keeps them until a config file or the container
/// cache changes.
#[derive(Default)]
pub struct Assets {
    root: PathBuf,
    cache: RefCell<Option<(Vec<Stamp>, Rc<Mapping>)>>,
}

impl Assets {
    pub fn new(root: &Path) -> Self {
        Assets { root: root.to_path_buf(), cache: RefCell::new(None) }
    }

    pub fn mapping(&self) -> Rc<Mapping> {
        // The container is built again in a new `Container*` directory, with a new loader.
        let loader = loader(&self.root);
        let stamps: Vec<Stamp> = CONFIG.iter().map(|f| self.root.join(f)).chain(loader.clone()).filter_map(|p| stamp(&p)).collect();
        if let Some((s, mapping)) = self.cache.borrow().as_ref() {
            if *s == stamps {
                return mapping.clone();
            }
        }

        let container = loader.and_then(|l| repository_file(&l));
        let mapping = Rc::new(Mapping::load(&self.root, container.as_deref()));
        *self.cache.borrow_mut() = Some((stamps, mapping.clone()));

        mapping
    }
}

/// A directory of assets, at its namespace: the logical path `acme/button.js` is the file
/// `button.js` of the directory with the namespace `acme`.
#[derive(Debug, PartialEq)]
pub struct AssetDir {
    pub dir: PathBuf,
    pub namespace: String,
    /// The `public/` directory: its PHP files and the compiled assets are not assets.
    public: bool,
}

impl AssetDir {
    /// The path inside the directory of a logical directory (`""` or ending with `/`), when the
    /// directory has it.
    fn inner<'s>(&self, logical: &'s str) -> Option<&'s str> {
        if self.namespace.is_empty() {
            return Some(logical);
        }

        logical.strip_prefix(self.namespace.as_str())?.strip_prefix('/')
    }

    /// The next segment of the namespace after a logical directory: `@symfony/` gives
    /// `stimulus-bundle` for the namespace `@symfony/stimulus-bundle`.
    fn next_segment<'s>(&'s self, logical: &str) -> Option<&'s str> {
        let rest = self.namespace.strip_prefix(logical).filter(|r| !r.is_empty())?;

        rest.split('/').next()
    }
}

/// An item of a logical directory.
#[derive(Debug, PartialEq)]
pub struct Entry {
    /// The logical path. A directory ends with `/`.
    pub path: String,
    pub file: PathBuf,
    pub dir: bool,
}

#[derive(Debug, Default)]
pub struct Mapping {
    /// The directories of AssetMapper in their order, then `public/`.
    pub dirs: Vec<AssetDir>,
    excluded: Vec<Regex>,
    /// The paths of AssetMapper come from the container cache: they are all the paths.
    complete: bool,
    /// A JSON manifest (Webpack Encore) gives the paths: the files are not the assets.
    manifest: bool,
    /// The directory of the compiled assets in `public/`: `assets`.
    public_prefix: String,
}

impl Mapping {
    fn load(root: &Path, container: Option<&Path>) -> Self {
        let config: Vec<(String, String)> = CONFIG.iter().filter_map(|f| std::fs::read_to_string(root.join(f)).ok()).flat_map(|text| yaml::flatten(&text)).collect();
        let setting = |key: &str| config.iter().find(|(k, _)| k == key).map(|(_, v)| v.as_str());

        let mut mapping = Mapping {
            manifest: setting("framework.assets.json_manifest_path").is_some(),
            public_prefix: setting("framework.asset_mapper.public_prefix").unwrap_or("/assets/").trim_matches('/').to_string(),
            ..Mapping::default()
        };

        match container.and_then(|file| Some((file, std::fs::read_to_string(file).ok()?))).and_then(|(file, code)| repository(root, file, &code)) {
            Some((dirs, excluded)) => {
                mapping.dirs = dirs;
                mapping.excluded = excluded;
                mapping.complete = true;
            }
            None if phemc_sources::vendor_dir(root).join("symfony/asset-mapper").is_dir() => {
                mapping.dirs = config
                    .iter()
                    .filter_map(|(k, v)| Some((k.strip_prefix("framework.asset_mapper.paths.")?, v)))
                    .map(|(path, namespace)| AssetDir { dir: normalize(&root.join(path.replace("%kernel.project_dir%", &root.to_string_lossy()))), namespace: namespace.trim_matches('/').to_string(), public: false })
                    .collect();
                if mapping.dirs.is_empty() {
                    mapping.dirs.push(AssetDir { dir: root.join("assets"), namespace: String::new(), public: false });
                }
            }
            None => {}
        }

        mapping.dirs.push(AssetDir { dir: root.join("public"), namespace: String::new(), public: true });

        mapping
    }

    /// The items of a logical directory (`""` or ending with `/`), sorted by path. A path that
    /// two directories have gives the item of the first directory, as AssetMapper does.
    pub fn entries(&self, logical: &str) -> Vec<Entry> {
        if logical.starts_with('/') || logical.split('/').any(|s| s == "..") {
            return vec![];
        }

        let mut entries: Vec<Entry> = vec![];
        let mut push = |entry: Entry| {
            if !entries.iter().any(|e| e.path == entry.path) {
                entries.push(entry);
            }
        };

        for d in &self.dirs {
            let Some(inner) = d.inner(logical) else {
                if let Some(segment) = d.next_segment(logical) {
                    push(Entry { path: format!("{logical}{segment}/"), file: d.dir.clone(), dir: true });
                }

                continue;
            };

            let Ok(read) = std::fs::read_dir(d.dir.join(inner)) else { continue };
            for e in read.flatten() {
                let name = e.file_name().to_string_lossy().into_owned();
                let file = e.path();
                let dir = file.is_dir();
                if self.skips(d, &format!("{inner}{name}"), &file, dir) {
                    continue;
                }

                push(Entry { path: format!("{logical}{name}{}", if dir { "/" } else { "" }), file, dir });
            }
        }

        entries.sort_by(|a, b| a.path.cmp(&b.path));

        entries
    }

    /// The file of a logical path.
    pub fn file(&self, logical: &str) -> Option<PathBuf> {
        if !is_relative(logical) {
            return None;
        }

        self.dirs.iter().find_map(|d| {
            let inner = d.inner(logical)?;
            let file = d.dir.join(inner);

            (file.is_file() && !self.skips(d, inner, &file, false)).then(|| normalize(&file))
        })
    }

    /// Whether a check can say that a path has no file. A JSON manifest gives other paths. Without
    /// the container cache, a bundle can add a namespace that the server does not know: the check
    /// then needs a known directory of the path.
    pub fn checks(&self, logical: &str) -> bool {
        if self.manifest || !is_relative(logical) {
            return false;
        }

        // A project with no asset directory (a package) has its assets elsewhere.
        if !self.dirs.iter().any(|d| d.dir.is_dir()) {
            return false;
        }

        if self.complete {
            return true;
        }

        let Some((parent, _)) = logical.rsplit_once('/') else { return true };
        let parent = format!("{parent}/");

        self.dirs.iter().any(|d| d.inner(&parent).is_some_and(|inner| d.dir.join(inner).is_dir()))
    }

    /// Whether the file at `inner` of a directory is not an asset: a dot file, an excluded file, a
    /// PHP file of `public/`, or the compiled assets.
    fn skips(&self, d: &AssetDir, inner: &str, file: &Path, dir: bool) -> bool {
        if inner.split('/').any(|s| s.starts_with('.')) {
            return true;
        }

        // The compiled assets of AssetMapper. Without AssetMapper, it is a directory of public/.
        if d.public && self.dirs.iter().any(|d| !d.public) {
            return inner == self.public_prefix || inner.starts_with(&format!("{}/", self.public_prefix)) || (!dir && inner.ends_with(".php"));
        }

        if d.public {
            return !dir && inner.ends_with(".php");
        }

        let path = file.to_string_lossy().replace('\\', "/");
        let path = if dir { format!("{path}/") } else { path };

        self.excluded.iter().any(|r| r.is_match(&path))
    }
}

/// A logical path that cannot leave its directory: no URL, no absolute path, no `..`.
fn is_relative(logical: &str) -> bool {
    !logical.is_empty() && !logical.starts_with('/') && !logical.contains("://") && !logical.split('/').any(|s| s == "..")
}

fn stamp(path: &Path) -> Option<Stamp> {
    let meta = std::fs::metadata(path).ok()?;

    Some((path.to_path_buf(), meta.modified().ok()?, meta.len()))
}

/// The container file in `var/cache/dev/`: it loads the file of the same name in its
/// `Container*` directory. The newest one, when an old kernel class left its file.
fn loader(root: &Path) -> Option<PathBuf> {
    std::fs::read_dir(root.join(CACHE_DIR))
        .ok()?
        .flatten()
        .filter(|e| e.file_name().to_string_lossy().ends_with("Container.php"))
        .filter_map(|e| Some((e.metadata().ok()?.modified().ok()?, e.path())))
        .max()
        .map(|(_, path)| path)
}

/// The file of the container cache with the AssetMapper repository: a factory file of the
/// AssetMapper services, or the container file of the `Container*` directory.
fn repository_file(loader: &Path) -> Option<PathBuf> {
    let code = std::fs::read_to_string(loader).ok()?;
    let dir = loader.parent()?.join(CONTAINER_DIR.captures(&code)?.get(1)?.as_str());

    let main = dir.join(loader.file_name()?);
    let factories = std::fs::read_dir(&dir).ok()?.flatten().map(|e| e.path()).filter(|p| p.file_name().is_some_and(|n| n.to_string_lossy().contains("AssetMapper")));

    factories.chain([main]).find(|p| std::fs::read_to_string(p).is_ok_and(|code| code.contains("AssetMapperRepository(")))
}

/// The directories and the excluded patterns of the AssetMapper repository in the code of a
/// container file.
fn repository(root: &Path, file: &Path, code: &str) -> Option<(Vec<AssetDir>, Vec<Regex>)> {
    let start = code.find("AssetMapperRepository([")? + "AssetMapperRepository(".len();
    let end = closing_bracket(code, start)?;
    let base = file.parent()?;

    let dirs = PATH_PAIR
        .captures_iter(&code[start + 1..end])
        .map(|c| {
            let path = unescape(&c[3]);
            let dir = match (c.get(1), c.get(2), c.get(0).is_some_and(|m| m.as_str().contains("dirname"))) {
                (Some(n), _, _) => up(base, n.as_str().parse().unwrap_or(1)).join(path.trim_start_matches('/')),
                (None, _, true) => up(base, 1).join(path.trim_start_matches('/')),
                (None, Some(_), _) => base.join(path.trim_start_matches('/')),
                _ => root.join(path),
            };

            AssetDir { dir: normalize(&dir), namespace: unescape(&c[4]).trim_matches('/').to_string(), public: false }
        })
        .collect();

    // The third argument: the excluded patterns, after the project directory.
    let rest = &code[end + 1..];
    let excluded = rest
        .find('[')
        .filter(|&i| !rest[..i].contains(';'))
        .and_then(|i| Some(&rest[i..closing_bracket(rest, i)?]))
        .map(|list| QUOTED.captures_iter(list).filter_map(|c| pattern(&unescape(&c[1]))).collect())
        .unwrap_or_default();

    Some((dirs, excluded))
}

/// A PCRE pattern of the Glob component (`#^(?=[^\.]).*\.d\.ts$#`) as a Rust regex. The regex
/// crate has no look-ahead: the `(?=[^\.])` that keeps the dot files out is not necessary, as the
/// dot files never count.
fn pattern(pcre: &str) -> Option<Regex> {
    let delimiter = pcre.chars().next()?;
    let end = pcre.rfind(delimiter).filter(|&e| e > 0)?;
    let body = pcre[delimiter.len_utf8()..end].replace("(?=[^\\.])", "");
    let flags: String = pcre[end + delimiter.len_utf8()..].chars().filter(|c| matches!(c, 'i' | 'm' | 's' | 'x')).collect();

    Regex::new(&if flags.is_empty() { body } else { format!("(?{flags}){body}") }).ok()
}

/// The offset of the `]` that closes the `[` at `open`, out of the strings.
fn closing_bracket(code: &str, open: usize) -> Option<usize> {
    let b = code.as_bytes();
    let mut depth = 0usize;
    let mut quote = None;
    let mut i = open;
    while i < b.len() {
        match (quote, b[i]) {
            (Some(_), b'\\') => i += 1,
            (Some(q), c) if c == q => quote = None,
            (Some(_), _) => {}
            (None, b'\'' | b'"') => quote = Some(b[i]),
            (None, b'[') => depth += 1,
            (None, b']') => {
                depth -= 1;
                if depth == 0 {
                    return Some(i);
                }
            }
            _ => {}
        }

        i += 1;
    }

    None
}

/// The text of a PHP single-quoted string.
fn unescape(s: &str) -> String {
    s.replace("\\\\", "\u{0}").replace("\\'", "'").replace('\u{0}', "\\")
}

/// `dirname($dir, $levels)`.
fn up(dir: &Path, levels: usize) -> PathBuf {
    let mut dir = dir.to_path_buf();
    for _ in 0..levels {
        dir.pop();
    }

    dir
}

/// The path without its `.` and `..` parts, as the editor shows it.
fn normalize(path: &Path) -> PathBuf {
    let mut out = PathBuf::new();
    for c in path.components() {
        match c {
            Component::CurDir => {}
            Component::ParentDir => {
                out.pop();
            }
            c => out.push(c),
        }
    }

    out
}

#[cfg(test)]
mod tests {
    use super::*;

    fn write(root: &Path, name: &str, content: &str) {
        let path = root.join(name);
        std::fs::create_dir_all(path.parent().unwrap()).unwrap();
        std::fs::write(path, content).unwrap();
    }

    fn temp(name: &str) -> PathBuf {
        let root = std::env::temp_dir().join(format!("phem-assets-{name}-{}", std::process::id()));
        let _ = std::fs::remove_dir_all(&root);
        std::fs::create_dir_all(&root).unwrap();

        root
    }

    fn paths(mapping: &Mapping, logical: &str) -> Vec<String> {
        mapping.entries(logical).into_iter().map(|e| e.path).collect()
    }

    /// A container cache as Symfony dumps it, with a loader in `var/cache/dev/`.
    fn container(root: &Path, dir: &str, repository: &str) {
        write(root, "var/cache/dev/App_KernelDevDebugContainer.php", &format!("<?php\n\nif (\\class_exists(\\{dir}\\App_KernelDevDebugContainer::class, false)) {{\n    return;\n}}\n\nrequire __DIR__.'/{dir}/App_KernelDevDebugContainer.php';\n"));
        write(root, &format!("var/cache/dev/{dir}/getAssetMapper_RepositoryService.php"), &format!("<?php\n\nreturn $container->privates['asset_mapper.repository'] = {repository};\n"));
        write(root, &format!("var/cache/dev/{dir}/App_KernelDevDebugContainer.php"), "<?php\n\nclass App_KernelDevDebugContainer {}\n");
    }

    #[test]
    fn reads_the_paths_and_the_excluded_patterns_of_the_container_cache() {
        let root = temp("container");
        container(&root, "ContainerAb12", r"new \Symfony\Component\AssetMapper\AssetMapperRepository([(\dirname(__DIR__, 4).'/vendor/acme/ui/assets') => 'acme', (\dirname(__DIR__, 4).'/vendor/symfony/stimulus-bundle/src/DependencyInjection/../../assets/dist') => '@symfony/stimulus-bundle', 'assets/' => ''], \dirname(__DIR__, 4), ['#^(?=[^\\.]).*\\.d\\.ts$#', '#^(?=[^\\.]).*/(?=[^\\.])controllers\\.json$#'], true, true)");
        write(&root, "assets/app.js", "");
        write(&root, "assets/controllers.json", "{}");
        write(&root, "assets/types.d.ts", "");
        write(&root, "vendor/acme/ui/assets/button.js", "");
        write(&root, "vendor/symfony/stimulus-bundle/assets/dist/loader.js", "");

        let mapping = Assets::new(&root).mapping();

        assert_eq!(mapping.dirs.iter().map(|d| (rel(&root, &d.dir), d.namespace.as_str())).collect::<Vec<_>>(), [
            ("vendor/acme/ui/assets".to_string(), "acme"),
            ("vendor/symfony/stimulus-bundle/assets/dist".to_string(), "@symfony/stimulus-bundle"),
            ("assets".to_string(), ""),
            ("public".to_string(), ""),
        ]);
        assert_eq!(paths(&mapping, ""), ["@symfony/", "acme/", "app.js"]);
        assert_eq!(paths(&mapping, "@symfony/"), ["@symfony/stimulus-bundle/"]);
        assert_eq!(paths(&mapping, "@symfony/stimulus-bundle/"), ["@symfony/stimulus-bundle/loader.js"]);
        assert_eq!(mapping.file("acme/button.js"), Some(root.join("vendor/acme/ui/assets/button.js")));
        assert_eq!(mapping.file("types.d.ts"), None);
        assert!(mapping.checks("imges/logo.svg"));
    }

    #[test]
    fn reads_the_config_without_a_container_cache() {
        let root = temp("config");
        std::fs::create_dir_all(root.join("vendor/symfony/asset-mapper")).unwrap();
        write(&root, "config/packages/asset_mapper.yaml", "framework:\n    asset_mapper:\n        paths:\n            assets/: ''\n            vendor/acme/ui/assets: acme\n");
        write(&root, "assets/images/logo.svg", "<svg/>");
        write(&root, "vendor/acme/ui/assets/button.js", "");

        let mapping = Assets::new(&root).mapping();

        assert_eq!(paths(&mapping, ""), ["acme/", "images/"]);
        assert_eq!(mapping.file("acme/button.js"), Some(root.join("vendor/acme/ui/assets/button.js")));
        // A known directory: the check can say that the file is missing.
        assert!(mapping.checks("images/lgo.svg"));
        // A namespace of a bundle can be missing from the config.
        assert!(!mapping.checks("bundles/acme/x.js"));
    }

    #[test]
    fn public_has_no_php_files_and_no_compiled_assets() {
        let root = temp("public");
        std::fs::create_dir_all(root.join("vendor/symfony/asset-mapper")).unwrap();
        write(&root, "public/index.php", "<?php");
        write(&root, "public/.htaccess", "");
        write(&root, "public/favicon.ico", "");
        write(&root, "public/assets/app-3c2a9f1.js", "");
        write(&root, "public/images/og.png", "");

        let mapping = Assets::new(&root).mapping();

        assert_eq!(paths(&mapping, ""), ["favicon.ico", "images/"]);
        assert_eq!(paths(&mapping, "images/"), ["images/og.png"]);
        assert_eq!(mapping.file("index.php"), None);
        assert_eq!(mapping.file("assets/app-3c2a9f1.js"), None);
        assert_eq!(mapping.file("../composer.json"), None);
    }

    #[test]
    fn public_assets_is_a_directory_of_public_without_asset_mapper() {
        let root = temp("public-assets");
        write(&root, "public/assets/img/logo.png", "");

        let mapping = Assets::new(&root).mapping();

        assert_eq!(paths(&mapping, "assets/"), ["assets/img/"]);
        assert_eq!(mapping.file("assets/img/logo.png"), Some(root.join("public/assets/img/logo.png")));
    }

    #[test]
    fn no_check_and_no_parent_paths_without_asset_directories() {
        let root = temp("none");
        write(&root, "composer.json", "{}");

        let mapping = Assets::new(&root).mapping();

        assert!(!mapping.checks("logo.svg"));
        assert!(paths(&mapping, "../").is_empty());
    }

    #[test]
    fn the_config_paths_can_use_the_project_dir() {
        let root = temp("project-dir");
        std::fs::create_dir_all(root.join("vendor/symfony/asset-mapper")).unwrap();
        write(&root, "config/packages/asset_mapper.yaml", "framework:\n    asset_mapper:\n        paths:\n            '%kernel.project_dir%/assets': ''\n");
        write(&root, "assets/app.js", "");

        assert_eq!(Assets::new(&root).mapping().file("app.js"), Some(root.join("assets/app.js")));
    }

    #[test]
    fn the_newest_container_file_counts() {
        let root = temp("loaders");
        container(&root, "ContainerAb12", r"new \Symfony\Component\AssetMapper\AssetMapperRepository(['lib/' => 'lib'], \dirname(__DIR__, 4), [], true, true)");
        let old = root.join("var/cache/dev/Old_KernelDevDebugContainer.php");
        std::fs::write(&old, "<?php\n\nrequire __DIR__.'/ContainerOld1/Old_KernelDevDebugContainer.php';\n").unwrap();
        std::fs::File::options().write(true).open(&old).unwrap().set_modified(SystemTime::UNIX_EPOCH).unwrap();

        assert_eq!(Assets::new(&root).mapping().dirs[0].namespace, "lib");
    }

    #[test]
    fn a_json_manifest_turns_the_check_off() {
        let root = temp("manifest");
        write(&root, "config/packages/framework.yaml", "framework:\n    assets:\n        json_manifest_path: '%kernel.project_dir%/public/build/manifest.json'\n");

        let mapping = Assets::new(&root).mapping();

        assert!(!mapping.checks("build/app.js"));
    }

    #[test]
    fn the_mapping_changes_with_the_container_cache() {
        let root = temp("stamps");
        container(&root, "ContainerAb12", r"new \Symfony\Component\AssetMapper\AssetMapperRepository(['assets/' => ''], \dirname(__DIR__, 4), [], true, true)");
        let assets = Assets::new(&root);
        assert_eq!(assets.mapping().dirs.len(), 2);

        container(&root, "ContainerCd3456", r"new \Symfony\Component\AssetMapper\AssetMapperRepository(['assets/' => '', 'lib/' => 'lib'], \dirname(__DIR__, 4), [], true, true)");

        assert_eq!(assets.mapping().dirs.len(), 3);
    }

    fn rel(root: &Path, p: &Path) -> String {
        p.strip_prefix(root).unwrap().display().to_string()
    }
}
