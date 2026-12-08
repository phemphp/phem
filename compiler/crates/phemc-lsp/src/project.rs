//! The symbols of one project (a directory with a `composer.json` file):
//! - the classes of the Composer autoload maps (PSR-4 directories and the class map). For speed,
//!   the index reads only the file names here;
//! - the functions and the constants of the Composer `files` autoload entries;
//! - the components, the functions, and the classes of the `.phem` files: the files of the project,
//!   and the files of the installed packages with a `.phem` root (see `phemc_sources`).
//!
//! The members of the classes come from the class index ([`crate::classes`]), on demand.

use crate::classes::ClassCache;
use crate::app_controllers::AppControllers;
use crate::app_index::{AppIndex, TwigCallable, TwigKind};
use crate::decl::{builtin_components, has_attr, parse, Attribute, Class, Component, Method, Parsed};
use crate::router_cache::{self, RouterCache};
use crate::stubs;
use crate::assets::Assets;
use crate::translations::Translations;
use phemc_sources::SourceRoot;
use regex::Regex;
use std::collections::{BTreeMap, BTreeSet};
use std::path::{Path, PathBuf};
use std::rc::Rc;
use std::sync::LazyLock;

const SKIP_DIRS: &[&str] = &["vendor", "node_modules", "var", ".git", "target", "cache"];
const SKIP_VENDOR_DIRS: &[&str] = &["Tests", "tests", "Test", "test", "Fixtures", "fixtures", "stubs"];
const MAX_FILES: usize = 50_000;

#[derive(Clone, Copy, Debug, PartialEq, Eq, PartialOrd, Ord, Hash)]
pub enum SymbolKind {
    Class,
    Function,
    Const,
}

#[derive(Clone, Debug)]
pub struct Symbol {
    pub kind: SymbolKind,
    pub fqn: String,
    pub file: PathBuf,
}

/// What declares a route.
#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum RouteKind {
    /// A page of a `.phem` file: a `#[Page]` class or function, or a `#[Route]` class component.
    Page,
    /// A `#[Route]` method of a controller class of a `.php` file.
    Controller,
    /// A route of the router cache of the `dev` environment: a route of `config/routes/` or of a
    /// bundle.
    Cached,
}

/// The route of a page, or of a method of a controller.
#[derive(Clone, Debug)]
pub struct Route {
    pub kind: RouteKind,
    pub name: String,
    /// The route has no `name:` argument: its name comes from the name of the page (see
    /// `route_name()`).
    pub default_name: bool,
    pub path: String,
    /// The page (`App\Ui\HomePage`), or the method of a controller
    /// (`App\Controller\ApiController::export`). For a `Cached` route: the page class, or the
    /// `_controller` value (empty when the route has none).
    pub fqn: String,
    /// The file of the page or of the controller. For a `Cached` route: the router cache file.
    pub file: PathBuf,
    /// The offset of the name of the page, or of the method (`0` for a `Cached` route).
    pub offset: usize,
}

/// A component and its file (`None` for a built-in component).
#[derive(Clone, Debug)]
pub struct FileComponent {
    pub component: Component,
    pub file: Option<PathBuf>,
}

impl AsRef<Component> for FileComponent {
    fn as_ref(&self) -> &Component {
        &self.component
    }
}

impl std::ops::Deref for FileComponent {
    type Target = Component;

    fn deref(&self) -> &Component {
        &self.component
    }
}

pub struct Project {
    pub root: PathBuf,
    symbols: BTreeMap<(SymbolKind, String), Symbol>,
    pub phem: BTreeMap<PathBuf, Rc<Parsed>>,
    /// The `.php` files of the project (not of `vendor/`), where the references search too. A new
    /// or a deleted `.php` file loads the project again.
    pub php: BTreeSet<PathBuf>,
    pub classes: ClassCache,
    /// The Twig extensions and the controller routes of the source files (see `app_files()`).
    pub app: AppIndex,
    /// The routes of the router cache of the `dev` environment.
    pub router_cache: RouterCache,
    /// The messages of the translation files.
    pub translations: Translations,
    /// The paths of `asset()`: AssetMapper and `public/`.
    pub assets: Assets,
    /// The Stimulus controllers of the app and of its packages, with the built-in controllers.
    pub stimulus: AppControllers,
    /// The PSR-4 directories of the index, with no symbolic links: a directory of a package that
    /// `vendor/` links to (a Composer path repository) is the directory of the package.
    dirs: Vec<PathBuf>,
    /// The PSR-4 prefixes and their directories, as the autoload map gives them.
    psr4: Vec<(String, PathBuf)>,
    /// The `.phem` roots of the installed packages.
    packages: Vec<SourceRoot>,
}

impl Project {
    pub fn load(root: &Path) -> Self {
        let mut p = Project { root: root.to_path_buf(), symbols: BTreeMap::new(), phem: BTreeMap::new(), php: BTreeSet::new(), classes: ClassCache::default(), app: AppIndex::default(), router_cache: RouterCache::default(), translations: Translations::default(), assets: Assets::default(), stimulus: AppControllers::default(), dirs: vec![], psr4: vec![], packages: vec![] };
        let vendor = phemc_sources::vendor_dir(root);
        p.stimulus = AppControllers::new(root, &vendor);
        if vendor.join("composer/autoload_psr4.php").exists() {
            p.load_vendor(&vendor);
        } else {
            p.load_composer_json();
        }

        p.walk_sources(root, true);
        p.load_packages();
        p.app = AppIndex::new(app_files(root, &p.php), p.twig_extensions(&vendor));
        p.router_cache = RouterCache::new(root);
        p.translations = Translations::new(root);
        p.assets = Assets::new(root);

        p
    }

    /// Indexes the `.phem` files of the installed packages: the files of the project use their
    /// components. A wrong package root (the check shows its error) gives no package files.
    fn load_packages(&mut self) {
        let Ok(packages) = phemc_sources::installed_roots(&self.root) else { return };

        let mut files = Vec::new();
        let read = phemc_sources::read_with(&packages, |root, file, inner| {
            let text = phemc_sources::read_file(file)?;
            files.push((editor_file(root, file, inner), text.clone()));

            Ok(text)
        });

        if read.is_ok() {
            for (file, text) in files {
                self.phem.insert(file, Rc::new(parse(&text)));
            }
        }

        self.packages = packages;
    }

    /// The file in the index of a `.phem` file of an installed package: its path as the editor
    /// opens it (see [`editor_file`]). `None` for a file that is not in a package root.
    pub fn package_file(&self, file: &Path) -> Option<PathBuf> {
        self.packages.iter().find_map(|root| match file.strip_prefix(&root.dir) {
            Ok(inner) => Some(editor_file(root, file, inner)),
            Err(_) => root.real_dir.as_ref().filter(|d| file.starts_with(d)).map(|_| file.to_path_buf()),
        })
    }

    /// A `.phem` file of an installed package changed: `text` is the text of an open document,
    /// else the index reads the file on disk again (a deleted file goes away).
    pub fn package_changed(&mut self, file: &Path, text: Option<&str>) {
        if let Some(file) = self.package_file(file) {
            self.update_phem(&file, text);
        }
    }

    /// The PSR-4 namespace of a file: the prefix of the deepest directory that has the file, and
    /// the subdirectories (`src/Ui/Common/Counter.phem` is in `App\Ui\Common`). `None` outside the
    /// PSR-4 directories, in the global namespace, or for a directory that is not a PHP name.
    pub fn namespace_of(&self, file: &Path) -> Option<String> {
        let dir = file.parent()?;
        let (prefix, inner) = self
            .psr4
            .iter()
            .filter_map(|(prefix, base)| Some((prefix, dir.strip_prefix(base.components().collect::<PathBuf>()).ok()?)))
            .min_by_key(|(_, inner)| inner.components().count())?;

        let mut parts: Vec<String> = prefix.split('\\').filter(|p| !p.is_empty()).map(String::from).collect();
        for part in inner.components() {
            let part = part.as_os_str().to_str()?;
            if !is_identifier(part) {
                return None;
            }

            parts.push(part.to_string());
        }

        (!parts.is_empty()).then(|| parts.join("\\"))
    }

    /// Whether the class index reads a file of this directory. The path has no symbolic links.
    pub fn indexes(&self, real_dir: &Path) -> bool {
        self.dirs.iter().any(|d| real_dir.starts_with(d))
    }

    fn add(&mut self, kind: SymbolKind, fqn: &str, file: &Path) {
        self.symbols.entry((kind, fqn.to_string())).or_insert_with(|| Symbol { kind, fqn: fqn.to_string(), file: file.to_path_buf() });
    }

    fn load_vendor(&mut self, vendor: &Path) {
        let composer = vendor.join("composer");
        let read = |name: &str| std::fs::read_to_string(composer.join(name)).unwrap_or_default();
        let mut counter = 0;
        for (prefix, dirs) in parse_autoload_map(&read("autoload_psr4.php"), vendor) {
            for dir in dirs {
                let is_vendor = dir.starts_with(vendor);
                self.add_dir(&dir);
                self.psr4.push((prefix.clone(), dir.clone()));
                self.walk_psr4(&dir, &prefix, is_vendor, &mut counter);
            }
        }

        for (fqn, files) in parse_autoload_map(&read("autoload_classmap.php"), vendor) {
            if let Some(file) = files.first() {
                if !fqn.starts_with("Composer\\") && !fqn.contains("\\Tests\\") && !fqn.contains("\\Test\\") {
                    self.add(SymbolKind::Class, &fqn, file);
                }
            }
        }

        for (_, files) in parse_autoload_map(&read("autoload_files.php"), vendor) {
            if let Some(file) = files.first() {
                if let Ok(code) = std::fs::read_to_string(file) {
                    self.add_declarations(&parse(&code), file);
                }
            }
        }
    }

    /// Without `vendor/`, reads the autoload section of `composer.json`.
    fn load_composer_json(&mut self) {
        let Ok(text) = std::fs::read_to_string(self.root.join("composer.json")) else { return };
        let Ok(json) = serde_json::from_str::<serde_json::Value>(&text) else { return };
        let mut counter = 0;
        for section in ["autoload", "autoload-dev"] {
            let Some(psr4) = json.get(section).and_then(|s| s.get("psr-4")).and_then(|p| p.as_object()) else { continue };
            for (prefix, dirs) in psr4 {
                let dirs: Vec<&str> = match dirs {
                    serde_json::Value::String(s) => vec![s.as_str()],
                    serde_json::Value::Array(a) => a.iter().filter_map(|d| d.as_str()).collect(),
                    _ => vec![],
                };

                for dir in dirs {
                    let dir = self.root.join(dir);
                    self.add_dir(&dir);
                    self.psr4.push((prefix.clone(), dir.clone()));
                    self.walk_psr4(&dir, prefix, false, &mut counter);
                }
            }
        }
    }

    fn add_declarations(&mut self, parsed: &Parsed, file: &Path) {
        for f in &parsed.functions {
            self.add(SymbolKind::Function, &f.fqn, file);
        }

        for c in &parsed.classes {
            self.add(SymbolKind::Class, &c.fqn, file);
        }

        for c in &parsed.constants {
            self.add(SymbolKind::Const, &c.fqn, file);
        }
    }

    /// Keeps a PSR-4 directory of the index, with no symbolic links (see `indexes()`).
    fn add_dir(&mut self, dir: &Path) {
        if let Ok(real) = std::fs::canonicalize(dir) {
            self.dirs.push(real);
        }
    }

    /// Each `Name.php` file in a PSR-4 directory is the class `Prefix\...\Name`.
    fn walk_psr4(&mut self, dir: &Path, prefix: &str, is_vendor: bool, counter: &mut usize) {
        let Ok(entries) = std::fs::read_dir(dir) else { return };
        let mut entries: Vec<_> = entries.filter_map(Result::ok).collect();
        entries.sort_by_key(|e| e.file_name());

        let mut subdirs = Vec::new();
        for entry in entries {
            *counter += 1;
            if *counter > MAX_FILES {
                return;
            }

            let name = entry.file_name().to_string_lossy().into_owned();
            let path = entry.path();
            let is_dir = std::fs::metadata(&path).is_ok_and(|m| m.is_dir());
            if is_dir {
                if is_identifier(&name) && !(is_vendor && SKIP_VENDOR_DIRS.contains(&name.as_str())) && !SKIP_DIRS.contains(&name.as_str()) {
                    subdirs.push((path, format!("{prefix}{name}\\")));
                }
            } else if let Some(stem) = name.strip_suffix(".php") {
                if is_identifier(stem) && stem.starts_with(|c: char| c.is_ascii_uppercase() || c == '_') {
                    self.add(SymbolKind::Class, &format!("{prefix}{stem}"), &path);
                }
            }
        }

        for (dir, prefix) in subdirs {
            self.walk_psr4(&dir, &prefix, is_vendor, counter);
        }
    }

    /// Finds the `.phem` and the `.php` files of the project. A subdirectory with its own
    /// `composer.json` file is another project.
    fn walk_sources(&mut self, dir: &Path, top: bool) {
        if !top && dir.join("composer.json").exists() {
            return;
        }

        let Ok(entries) = std::fs::read_dir(dir) else { return };
        for entry in entries.filter_map(Result::ok) {
            let name = entry.file_name().to_string_lossy().into_owned();
            let path = entry.path();
            if entry.file_type().is_ok_and(|t| t.is_dir()) {
                if !SKIP_DIRS.contains(&name.as_str()) && !name.starts_with('.') {
                    self.walk_sources(&path, false);
                }
            } else if name.ends_with(".phem") {
                self.update_phem(&path, None);
            } else if name.ends_with(".php") {
                self.php.insert(path);
            }
        }
    }

    /// Reads a `.phem` file again. `text` is the text of an open document.
    pub fn update_phem(&mut self, file: &Path, text: Option<&str>) {
        let text = match text {
            Some(t) => Some(t.to_string()),
            None => std::fs::read_to_string(file).ok(),
        };

        match text {
            Some(t) => {
                self.phem.insert(file.to_path_buf(), Rc::new(parse(&t)));
            }
            None => {
                self.phem.remove(file);
            }
        }
    }

    pub fn delete_phem(&mut self, file: &Path) {
        self.phem.remove(file);
    }

    /// The parsed `.phem` files, where `current` replaces the parsed version of its file.
    fn phem_with<'a>(&'a self, file: &'a Path, current: &'a Parsed) -> impl Iterator<Item = (&'a Path, &'a Parsed)> {
        self.phem.iter().filter(move |(f, _)| f.as_path() != file).map(|(f, p)| (f.as_path(), p.as_ref())).chain(std::iter::once((file, current)))
    }

    /// All the components of the project, and the built-in components.
    pub fn components(&self, file: &Path, current: &Parsed) -> Vec<FileComponent> {
        let mut list: Vec<FileComponent> = self
            .phem_with(file, current)
            .flat_map(|(f, p)| p.components.iter().map(move |c| FileComponent { component: c.clone(), file: Some(f.to_path_buf()) }))
            .collect();
        list.extend(builtin_components().into_iter().map(|c| FileComponent { component: c, file: None }));
        list
    }

    /// All the symbols of a kind: the PHP built-in symbols, then the symbols of the project, of
    /// `vendor/` and of the `.phem` files. A symbol with the same name replaces the built-in one.
    pub fn all_symbols(&self, kind: SymbolKind, file: &Path, current: &Parsed) -> Vec<Symbol> {
        // PHP finds a class or a function with no case: a polyfill `Str_Contains` replaces `str_contains`.
        let key = |fqn: &str| if kind == SymbolKind::Const { fqn.to_string() } else { fqn.to_lowercase() };
        let mut map: BTreeMap<String, Symbol> = stubs::symbols(kind).iter().map(|s| (key(&s.fqn), s.clone())).collect();
        map.extend(self.symbols.values().filter(|s| s.kind == kind).map(|s| (key(&s.fqn), s.clone())));
        for (f, parsed) in self.phem_with(file, current) {
            let fqns: Vec<&String> = match kind {
                SymbolKind::Class => parsed.classes.iter().map(|d| &d.fqn).collect(),
                SymbolKind::Function => parsed.functions.iter().map(|d| &d.fqn).collect(),
                SymbolKind::Const => parsed.constants.iter().map(|d| &d.fqn).collect(),
            };

            for fqn in fqns {
                map.insert(key(fqn), Symbol { kind, fqn: fqn.clone(), file: f.to_path_buf() });
            }
        }

        map.into_values().collect()
    }

    /// The file that declares a class or a function.
    pub fn file_of(&self, kind: SymbolKind, fqn: &str) -> Option<PathBuf> {
        if let Some(s) = self.symbols.get(&(kind, fqn.to_string())) {
            return Some(s.file.clone());
        }

        for (file, parsed) in &self.phem {
            let found = match kind {
                SymbolKind::Class => parsed.classes.iter().any(|d| d.fqn.eq_ignore_ascii_case(fqn)),
                SymbolKind::Function => parsed.functions.iter().any(|d| d.fqn.eq_ignore_ascii_case(fqn)),
                SymbolKind::Const => parsed.constants.iter().any(|d| d.fqn == fqn),
            };

            if found {
                return Some(file.clone());
            }
        }

        // The names of the constants have case.
        if kind == SymbolKind::Const {
            return None;
        }

        self.symbols.values().find(|s| s.kind == kind && s.fqn.eq_ignore_ascii_case(fqn)).map(|s| s.file.clone())
    }

    /// The routes of the pages of the `.phem` files, then the routes of the controllers of the
    /// `.php` files, then the other routes of the router cache. A live route replaces a cached
    /// route with the same name.
    pub fn routes(&self, file: &Path, current: &Parsed) -> Vec<Route> {
        let mut list: Vec<Route> = self.phem_with(file, current).flat_map(|(f, p)| routes_of(p, f)).collect();
        list.extend(self.app.routes());

        router_cache::merge(list, &self.router_cache.routes())
    }

    /// The Twig filters, functions or tests: the built-in items, the items of the Twig extensions
    /// of the source files, and the items of the Twig extensions of the Composer vendor dir. An app
    /// item replaces a built-in item with the same name.
    pub fn twig(&self, kind: TwigKind) -> Rc<Vec<TwigCallable>> {
        self.app.twig(kind, &|fqn| self.file_of(SymbolKind::Class, fqn))
    }

    /// The files of the Twig extensions of the Composer vendor dir: the classes of a `Twig`
    /// namespace with a name that ends with `Extension` (`Twig\Extension\CoreExtension`,
    /// `Symfony\Bridge\Twig\Extension\RoutingExtension`).
    fn twig_extensions(&self, vendor: &Path) -> Vec<PathBuf> {
        self.symbols
            .values()
            .filter(|s| s.kind == SymbolKind::Class && s.file.starts_with(vendor))
            .filter(|s| s.fqn.ends_with("Extension") && s.fqn.split('\\').any(|part| part == "Twig"))
            .map(|s| s.file.clone())
            .collect()
    }

    /// The Twig filter, function or test with a name.
    pub fn twig_callable(&self, kind: TwigKind, name: &str) -> Option<TwigCallable> {
        self.twig(kind).iter().find(|t| t.name == name).cloned()
    }
}

/// The source files of the app: the `.php` files of the `autoload` PSR-4 directories of
/// `composer.json`. The `autoload-dev` directories (tests, fixtures) do not count: the app does not
/// register their Twig extensions and routes.
fn app_files(root: &Path, php: &BTreeSet<PathBuf>) -> BTreeSet<PathBuf> {
    let json = std::fs::read_to_string(root.join("composer.json")).ok().and_then(|t| serde_json::from_str::<serde_json::Value>(&t).ok());
    let psr4 = json.as_ref().and_then(|j| j.get("autoload")).and_then(|a| a.get("psr-4")).and_then(|p| p.as_object());

    let mut dirs = Vec::new();
    for value in psr4.into_iter().flat_map(|p| p.values()) {
        match value {
            serde_json::Value::String(d) => dirs.push(root.join(d)),
            serde_json::Value::Array(a) => dirs.extend(a.iter().filter_map(|d| d.as_str()).map(|d| root.join(d))),
            _ => {}
        }
    }

    php.iter().filter(|f| dirs.iter().any(|d| f.starts_with(d))).cloned().collect()
}

fn is_identifier(s: &str) -> bool {
    s.starts_with(|c: char| c.is_ascii_alphabetic() || c == '_') && s.chars().all(|c| c.is_ascii_alphanumeric() || c == '_')
}

static MAP_ENTRY: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"'((?:[^'\\]|\\.)*)'\s*=>\s*(array\(([^)]*)\)|[^,\n]+)").unwrap());
static MAP_PATH: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"\$(vendorDir|baseDir)\s*\.\s*'([^']*)'").unwrap());

/// Reads a Composer autoload map (`autoload_psr4.php`, `autoload_classmap.php`,
/// `autoload_files.php`): the keys and their paths.
pub fn parse_autoload_map(code: &str, vendor: &Path) -> Vec<(String, Vec<PathBuf>)> {
    let base = vendor.parent().unwrap_or(vendor);
    let resolve = |expr: &str| -> Option<PathBuf> {
        if let Some(m) = MAP_PATH.captures(expr) {
            let dir = if &m[1] == "vendorDir" { vendor } else { base };
            return Some(dir.join(m[2].trim_start_matches('/')));
        }

        let e = expr.trim();
        (e.len() >= 2 && e.starts_with('\'') && e.ends_with('\'')).then(|| PathBuf::from(&e[1..e.len() - 1]))
    };

    MAP_ENTRY
        .captures_iter(code)
        .map(|m| {
            let key = m[1].replace("\\\\", "\\");
            let exprs: Vec<&str> = match m.get(3) {
                Some(list) => list.as_str().split(',').collect(),
                None => vec![m.get(2).unwrap().as_str()],
            };

            (key, exprs.into_iter().filter_map(resolve).collect())
        })
        .collect()
}

pub(crate) static ATTR_NAME: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"\bname\s*:\s*(?:'([^']*)'|"([^"]*)")"#).unwrap());
pub(crate) static ATTR_PATH: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"^\s*(?:path\s*:\s*)?(?:'([^']*)'|"([^"]*)")"#).unwrap());
static ATTR_PATH_NAMED: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"\bpath\s*:\s*(?:'([^']*)'|"([^"]*)")"#).unwrap());
static NAMED_FIRST_ARG: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"^[A-Za-z_]\w*\s*:([^:]|$)").unwrap());
static ATTR_PATH_ARG: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"(^|[(,\s])path\s*:([^:]|$)").unwrap());
static BUNDLE_OR_CONTROLLER: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"(bundle|controller)_").unwrap());
static ACTION_END: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"action(_\d+)?$").unwrap());

/// The first match of a regex with a quoted value: the value in single or double quotes.
pub(crate) fn quoted(re: &Regex, s: &str) -> Option<String> {
    re.captures(s).map(|c| c.get(1).or(c.get(2)).map_or(String::new(), |m| m.as_str().to_string()))
}

/// The routes of the pages of one parsed file.
pub fn routes_of(parsed: &Parsed, file: &Path) -> Vec<Route> {
    let mut list = Vec::new();
    for decl in &parsed.classes {
        if has_attr(&decl.attrs, "Component") || has_attr(&decl.attrs, "Page") {
            push_routes(&mut list, &decl.attributes, &["Page", "Route"], &decl.fqn, file, decl.offset);
        }
    }

    // The Symfony `#[Route]` cannot mark a function: only `#[Page]` makes a function page.
    for decl in &parsed.functions {
        push_routes(&mut list, &decl.attributes, &["Page"], &decl.fqn, file, decl.offset);
    }

    list
}

/// The routes of the route attributes of one declaration. An attribute with no path (`#[Page]`)
/// gives no route: the page has its routes in a route file.
fn push_routes(list: &mut Vec<Route>, attributes: &[Attribute], names: &[&str], fqn: &str, file: &Path, offset: usize) {
    let attrs = attributes.iter().filter(|a| a.name.rsplit('\\').next().is_some_and(|n| names.contains(&n)) && has_path(a));
    for (i, attr) in attrs.enumerate() {
        let given = quoted(&ATTR_NAME, &attr.args);
        let default_name = given.is_none();
        let name = given.unwrap_or_else(|| route_name(fqn) + &if i > 0 { format!("_{i}") } else { String::new() });
        list.push(Route { kind: RouteKind::Page, name, default_name, path: route_path(attr), fqn: fqn.to_string(), file: file.to_path_buf(), offset });
    }
}

/// The path of a route attribute: its first string argument, or its `path:` argument.
fn route_path(attr: &Attribute) -> String {
    quoted(&ATTR_PATH, &attr.args).or_else(|| quoted(&ATTR_PATH_NAMED, &attr.args)).unwrap_or_default()
}

/// Whether a route attribute has a path: a first argument with no name (a path, or the paths of
/// the locales), or a `path:` argument.
fn has_path(attr: &Attribute) -> bool {
    let args = attr.args.trim();

    !args.is_empty() && (!NAMED_FIRST_ARG.is_match(args) || ATTR_PATH_ARG.is_match(args))
}

fn is_route(attr: &Attribute) -> bool {
    attr.name.rsplit('\\').next() == Some("Route")
}

/// The routes of the `#[Route]` methods of a controller class, as the attribute loader of Symfony
/// reads them (`AttributeClassLoader` and `AttributeRouteControllerLoader`):
/// - the first `#[Route]` of the class gives the prefix of the paths and of the names;
/// - each `#[Route]` of a method is a route of the method;
/// - a class with no method route and an `__invoke` method: each `#[Route]` of the class is a
///   route of `__invoke`, with no prefix.
pub fn controller_routes(class: &Class, file: &Path) -> Vec<Route> {
    if class.kind != "class" || class.is_abstract {
        return vec![];
    }

    let class_routes: Vec<&Attribute> = class.attributes.iter().filter(|a| is_route(a)).collect();
    let (path_prefix, name_prefix) = class_routes.first().map_or_else(Default::default, |a| (route_path(a), quoted(&ATTR_NAME, &a.args).unwrap_or_default()));

    let mut list = Vec::new();
    for method in &class.methods {
        // The index of the default names resets for each method.
        let mut index = 0;
        for attr in method.attributes.iter().filter(|a| is_route(a)) {
            list.push(controller_route(class, method, attr, (&path_prefix, &name_prefix), &mut index, file));
        }
    }

    if list.is_empty() {
        if let Some(invoke) = class.methods.iter().find(|m| m.name.eq_ignore_ascii_case("__invoke")) {
            let mut index = 0;
            for attr in class_routes {
                list.push(controller_route(class, invoke, attr, ("", ""), &mut index, file));
            }
        }
    }

    list
}

fn controller_route(class: &Class, method: &Method, attr: &Attribute, (path_prefix, name_prefix): (&str, &str), index: &mut usize, file: &Path) -> Route {
    let given = quoted(&ATTR_NAME, &attr.args);
    let default_name = given.is_none();
    let name = given.unwrap_or_else(|| {
        *index += 1;

        controller_route_name(&class.fqn, &method.name, *index - 1)
    });

    Route {
        kind: RouteKind::Controller,
        name: format!("{name_prefix}{name}"),
        default_name,
        path: format!("{path_prefix}{}", route_path(attr)),
        fqn: format!("{}::{}", class.fqn, method.name),
        file: file.to_path_buf(),
        offset: method.offset,
    }
}

/// The default name of the route of a controller method, as Symfony gives it:
/// `App\Controller\BlogController::showAction` → `app_blog_show`. `index` is the number of the
/// routes of the method with a default name before this one (`_1` for the second one).
pub(crate) fn controller_route_name(class_fqn: &str, method: &str, index: usize) -> String {
    let mut name = format!("{}_{method}", class_fqn.replace('\\', "_")).to_lowercase();
    if index > 0 {
        name += &format!("_{index}");
    }

    // Symfony strips an `action` end from each name, also from a method name such as `transaction`.
    let name = BUNDLE_OR_CONTROLLER.replace_all(&name, "_");
    let name = ACTION_END.replace(&name, "$1");

    // One pass, as `str_replace()` of PHP.
    name.replace("__", "_")
}

/// `App\Ui\CounterPage` → `app_ui_counterpage`, as in `src/Routing/PageLoader.php` of phem/phem.
pub(crate) fn route_name(fqn: &str) -> String {
    fqn.replace('\\', "_").to_lowercase()
}

/// The path of a file of a package root as the editor opens it: its real path for a linked root
/// (see `SourceRoot::real_dir`), else its path in the root dir.
pub fn editor_file(root: &SourceRoot, file: &Path, inner: &Path) -> PathBuf {
    root.real_dir.as_ref().map_or_else(|| file.to_path_buf(), |d| d.join(inner))
}

/// The project that installs the package of a file in its Composer vendor dir (see
/// `phemc_sources::vendor_dir`): the nearest directory with a `composer.json` whose vendor dir
/// has the file. It compiles the `.phem` files of the package with its own, so the diagnostics of
/// the file come from its check. The class index of the file stays the one of [`find_root`].
pub fn installer_root(file: &Path, fallback: Option<&Path>) -> Option<PathBuf> {
    for dir in file.ancestors().skip(1) {
        if dir.join("composer.json").exists() && file.starts_with(phemc_sources::vendor_dir(dir)) {
            return Some(dir.to_path_buf());
        }

        if fallback == Some(dir) {
            break;
        }
    }

    None
}

/// The directory of the nearest `composer.json` file, or `fallback`, or the directory of the file.
pub fn find_root(file: &Path, fallback: Option<&Path>) -> PathBuf {
    let mut dir = file.parent();
    while let Some(d) = dir {
        if d.join("composer.json").exists() {
            return d.to_path_buf();
        }

        if fallback == Some(d) {
            break;
        }

        dir = d.parent();
    }

    fallback.map(Path::to_path_buf).or_else(|| file.parent().map(Path::to_path_buf)).unwrap_or_default()
}

#[cfg(test)]
mod tests {
    use super::*;

    const SOURCE: &str = r"<?phem
namespace App\Ui;

use Phem\Attribute\{Component, Page};
use Symfony\Component\Routing\Attribute\Route;

#[Page('/home', name: 'home')]
#[Page(path: '/start')]
final class HomePage
{
    public function render() { return <p />; }
}

#[Route('/legacy')]
#[Component]
final class LegacyPage
{
    public function render() { return <p />; }
}

#[Route('/plain')]
final class Plain
{
}

#[Page('/about')]
function AboutPage() { return <p />; }

#[Route('/routed')]
#[Component]
function Routed() { return <p />; }
";

    #[test]
    fn a_page_is_a_class_or_a_function_with_page_or_a_class_with_route_and_component() {
        let routes = routes_of(&parse(SOURCE), Path::new("src/Ui/HomePage.phem"));
        assert_eq!(routes.iter().map(|r| r.default_name).collect::<Vec<_>>(), [false, true, true, true], "only the first route has a `name:`");

        let routes: Vec<_> = routes.into_iter().map(|r| (r.name, r.path, r.fqn)).collect();
        let r = |n: &str, p: &str, f: &str| (n.to_string(), p.to_string(), f.to_string());
        assert_eq!(routes, [r("home", "/home", "App\\Ui\\HomePage"), r("app_ui_homepage_1", "/start", "App\\Ui\\HomePage"), r("app_ui_legacypage", "/legacy", "App\\Ui\\LegacyPage"), r("app_ui_aboutpage", "/about", "App\\Ui\\AboutPage")]);
    }

    #[test]
    fn a_page_with_no_path_has_no_route() {
        let paths = |attrs: &str| {
            let code = format!("<?phem\nnamespace App\\Ui;\n\n{attrs}\nfinal class BlogPage {{ public function render() {{ return <p />; }} }}\n");
            routes_of(&parse(&code), Path::new("src/Ui/BlogPage.phem")).into_iter().map(|r| r.path).collect::<Vec<_>>()
        };

        assert!(paths("#[Page]").is_empty());
        assert!(paths("#[Page()]").is_empty());
        assert!(paths("#[Page(name: 'blog')]").is_empty());
        assert_eq!(paths("#[Page(path: '/blog', name: 'blog')]"), ["/blog"]);
        assert_eq!(paths("#[Page(name: 'blog', path: '/blog')]"), ["/blog"]);
        assert_eq!(paths("#[Page(['en' => '/blog', 'fr' => '/le-blog'])]"), [""], "the paths of the locales");
        assert_eq!(paths("#[Page(Paths::BLOG)]"), [""], "a constant");
    }

    const CONTROLLER: &str = r"<?php

namespace App\Controller;

use Symfony\Component\Routing\Attribute\Route;

#[Route('/api', name: 'api_')]
final class ApiController
{
    #[Route('/export', name: 'export')]
    public function export(): Response { return new Response(); }

    #[Route('/status')]
    public function status(): Response { return new Response(); }
}
";

    fn controller(code: &str) -> Vec<(String, String, String)> {
        parse(code).classes.iter().flat_map(|c| controller_routes(c, Path::new("src/Controller/X.php"))).map(|r| (r.name, r.path, r.fqn)).collect()
    }

    fn r(n: &str, p: &str, f: &str) -> (String, String, String) {
        (n.to_string(), p.to_string(), f.to_string())
    }

    #[test]
    fn the_routes_of_a_controller() {
        let routes = parse(CONTROLLER).classes.iter().flat_map(|c| controller_routes(c, Path::new("src/Controller/ApiController.php"))).collect::<Vec<_>>();
        assert!(routes.iter().all(|r| r.kind == RouteKind::Controller));
        assert_eq!(&CONTROLLER[routes[0].offset..routes[0].offset + 6], "export");
        assert_eq!(controller(CONTROLLER), [r("api_export", "/api/export", "App\\Controller\\ApiController::export"), r("api_app_api_status", "/api/status", "App\\Controller\\ApiController::status")]);
    }

    #[test]
    fn the_default_name_of_a_controller_route_follows_symfony() {
        // The values of `AttributeRouteControllerLoader::getDefaultRouteName()`.
        assert_eq!(controller_route_name("App\\Controller\\ApiController", "export", 0), "app_api_export");
        assert_eq!(controller_route_name("App\\Controller\\BlogController", "showAction", 0), "app_blog_show");
        assert_eq!(controller_route_name("App\\Controller\\BlogController", "showAction", 1), "app_blog_show_1");
        assert_eq!(controller_route_name("App\\Controller\\BlogController", "list", 1), "app_blog_list_1");
        assert_eq!(controller_route_name("Acme\\BlogBundle\\Controller\\PostController", "index", 0), "acme_blog_post_index");
        assert_eq!(controller_route_name("App\\Controller\\HomeController", "__invoke", 0), "app_home__invoke");
        assert_eq!(controller_route_name("App\\Controller\\X", "edit_action", 0), "app_x_edit_");
        assert_eq!(controller_route_name("App\\Controller\\ShopController", "transaction", 0), "app_shop_trans");

        // The index counts the default names of one method only.
        let code = "<?php\nnamespace App\\Controller;\n\nfinal class BlogController\n{\n    #[Route('/a')]\n    #[Route('/b', name: 'b')]\n    #[Route('/c')]\n    public function list() {}\n\n    #[Route('/d')]\n    public function show() {}\n}\n";
        assert_eq!(controller(code), [r("app_blog_list", "/a", "App\\Controller\\BlogController::list"), r("b", "/b", "App\\Controller\\BlogController::list"), r("app_blog_list_1", "/c", "App\\Controller\\BlogController::list"), r("app_blog_show", "/d", "App\\Controller\\BlogController::show")]);
    }

    #[test]
    fn an_invokable_controller_has_the_routes_of_its_class() {
        let code = "<?php\nnamespace App\\Controller;\n\n#[Route('/home', name: 'home')]\n#[Route('/start')]\nfinal class HomeController\n{\n    public function __invoke() {}\n}\n\nabstract class Base\n{\n    #[Route('/base')]\n    public function a() {}\n}\n";
        assert_eq!(controller(code), [r("home", "/home", "App\\Controller\\HomeController::__invoke"), r("app_home__invoke", "/start", "App\\Controller\\HomeController::__invoke")]);
    }

    #[test]
    fn reads_autoload_maps() {
        let code = "<?php\n$vendorDir = dirname(__DIR__);\n$baseDir = dirname($vendorDir);\nreturn array(\n    'Phem\\\\' => array($vendorDir . '/phem/phem/src'),\n    'App\\\\' => array($baseDir . '/src', $baseDir . '/lib'),\n    'abc' => $vendorDir . '/acme/f.php',\n);\n";
        let map = parse_autoload_map(code, Path::new("/p/vendor"));
        assert_eq!(map[0], ("Phem\\".to_string(), vec![PathBuf::from("/p/vendor/phem/phem/src")]));
        assert_eq!(map[1], ("App\\".to_string(), vec![PathBuf::from("/p/src"), PathBuf::from("/p/lib")]));
        assert_eq!(map[2], ("abc".to_string(), vec![PathBuf::from("/p/vendor/acme/f.php")]));
    }
}
