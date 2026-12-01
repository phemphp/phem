//! The routes of the Symfony router cache of the `dev` environment
//! (`var/cache/dev/url_generating_routes.php`): the routes of `config/routes/` and of the bundles.
//! `phem:warmup` writes the file (`phemc build` and `phemc watch` run it). The server cannot run
//! `bin/console`, so it reads the file.
//!
//! The file has one route on each line:
//!
//! ```php
//! 'blog_show' => [['slug'], ['_controller' => 'App\\Controller\\BlogController::show'], [], [['variable', '/', '[^/]++', 'slug', true], ['text', '/blog']], [], [], []],
//! ```

use crate::project::{Route, RouteKind};
use std::cell::RefCell;
use std::collections::HashSet;
use std::path::{Path, PathBuf};
use std::rc::Rc;
use std::time::SystemTime;

/// The router cache file, relative to the root of the project.
const FILE: &str = "var/cache/dev/url_generating_routes.php";

/// The routes of the router cache file. The cache keeps the routes until the modification time or
/// the size of the file changes: some file systems keep the modification time in steps of 1 or 2
/// seconds.
#[derive(Default)]
pub struct RouterCache {
    file: PathBuf,
    cache: RefCell<Option<((SystemTime, u64), Rc<Vec<Route>>)>>,
}

impl RouterCache {
    pub fn new(root: &Path) -> Self {
        RouterCache { file: root.join(FILE), cache: RefCell::new(None) }
    }

    /// The routes of the file. No file gives no routes.
    pub fn routes(&self) -> Rc<Vec<Route>> {
        let Some(stamp) = std::fs::metadata(&self.file).ok().and_then(|m| Some((m.modified().ok()?, m.len()))) else {
            *self.cache.borrow_mut() = None;
            return Rc::new(vec![]);
        };

        if let Some((s, routes)) = self.cache.borrow().as_ref() {
            if *s == stamp {
                return routes.clone();
            }
        }

        let routes = Rc::new(std::fs::read_to_string(&self.file).map(|code| parse(&code, &self.file)).unwrap_or_default());
        *self.cache.borrow_mut() = Some((stamp, routes.clone()));

        routes
    }
}

/// The routes of the code of a router cache file. A line that the parser cannot read gives no
/// route. The `phem_event.*` routes and the class-name aliases do not count. The routes of the
/// locales of a localized route (`about.en`, `about.fr`) give one route with the name that the
/// Twig code uses (`about`): the route of the first locale.
pub fn parse(code: &str, file: &Path) -> Vec<Route> {
    let mut names = HashSet::new();

    code.lines().filter_map(|line| route(line.trim_start(), file)).filter(|r| names.insert(r.name.clone())).collect()
}

/// The live routes (the pages and the `#[Route]` controllers) first, in their order, then the
/// other cached routes, in the order of the file. A cached route is not an other route when a live
/// route has its name, or its page or controller: the cache can keep the old name of a renamed
/// or a removed route until the next warmup.
pub fn merge(live: Vec<Route>, cached: &[Route]) -> Vec<Route> {
    let names: HashSet<&str> = live.iter().map(|r| r.name.as_str()).collect();
    let targets: HashSet<&str> = live.iter().map(|r| r.fqn.as_str()).filter(|f| !f.is_empty()).collect();
    let other: Vec<Route> = cached.iter().filter(|r| !names.contains(r.name.as_str()) && !targets.contains(r.fqn.as_str())).cloned().collect();

    let mut list = live;
    list.extend(other);

    list
}

/// The route of one line.
fn route(line: &str, file: &Path) -> Option<Route> {
    if !line.starts_with('\'') {
        return None;
    }

    let mut reader = Reader { s: line.as_bytes(), i: 0 };
    let Value::Str(name) = reader.value()? else { return None };
    reader.ws();
    if !reader.eat("=>") {
        return None;
    }

    let Value::List(items) = reader.value()? else { return None };
    if name.starts_with("phem_event.") || name.contains('\\') {
        return None;
    }

    let defaults = list(&items.get(1)?.1)?;
    let default = |key: &str| defaults.iter().find(|(k, _)| k.as_deref() == Some(key)).and_then(|(_, v)| string(v)).map(str::to_string);
    let name = default("_canonical_route").unwrap_or(name);
    let tokens = list(&items.get(3)?.1)?;

    let mut path = String::new();
    for (_, token) in tokens.iter().rev() {
        let token = list(token)?;
        match string(&token.first()?.1)? {
            "text" => path += string(&token.get(1)?.1)?,
            "variable" => path += &format!("{}{{{}}}", string(&token.get(1)?.1)?, string(&token.get(3)?.1)?),
            _ => return None,
        }
    }

    if path.is_empty() {
        path.push('/');
    }

    let fqn = default("_phem_page").or_else(|| default("_controller")).unwrap_or_default();

    Some(Route { kind: RouteKind::Cached, name, default_name: false, path, fqn, file: file.to_path_buf(), offset: 0 })
}

/// A PHP value of the file.
enum Value {
    Str(String),
    /// The items of an array: the key (`None` for a plain item and an integer key) and the value.
    List(Vec<(Option<String>, Value)>),
    /// `true`, `false`, `null`, a number.
    Other,
}

fn string(value: &Value) -> Option<&str> {
    match value {
        Value::Str(s) => Some(s),
        _ => None,
    }
}

fn list(value: &Value) -> Option<&[(Option<String>, Value)]> {
    match value {
        Value::List(l) => Some(l),
        _ => None,
    }
}

/// Reads the PHP values of one line.
struct Reader<'a> {
    s: &'a [u8],
    i: usize,
}

impl Reader<'_> {
    fn ws(&mut self) {
        while self.s.get(self.i).is_some_and(|c| c.is_ascii_whitespace()) {
            self.i += 1;
        }
    }

    fn eat(&mut self, token: &str) -> bool {
        if !self.s[self.i..].starts_with(token.as_bytes()) {
            return false;
        }

        self.i += token.len();

        true
    }

    fn value(&mut self) -> Option<Value> {
        self.ws();

        match *self.s.get(self.i)? {
            b'\'' | b'"' => self.strings().map(Value::Str),
            b'[' => self.list().map(Value::List),
            _ => self.scalar(),
        }
    }

    /// A string, or strings joined with `.`: `var_export()` writes a line break and a NUL byte as
    /// `'a'."\n".'b'` and `'' . "\0" . ''`.
    fn strings(&mut self) -> Option<String> {
        let mut text = self.string()?;
        loop {
            let at = self.i;
            self.ws();
            if !self.eat(".") {
                self.i = at;
                return Some(text);
            }

            self.ws();
            if !matches!(self.s.get(self.i), Some(b'\'' | b'"')) {
                return None;
            }

            text += &self.string()?;
        }
    }

    /// A single-quoted or a double-quoted string.
    fn string(&mut self) -> Option<String> {
        if self.s[self.i] == b'"' { self.double_quoted() } else { self.single_quoted() }
    }

    /// A single-quoted string: `\\` is `\`, and `\'` is `'`.
    fn single_quoted(&mut self) -> Option<String> {
        self.i += 1;

        let mut bytes = Vec::new();
        loop {
            match *self.s.get(self.i)? {
                b'\'' => break,
                b'\\' if matches!(self.s.get(self.i + 1), Some(b'\\' | b'\'')) => {
                    bytes.push(self.s[self.i + 1]);
                    self.i += 2;
                }
                c => {
                    bytes.push(c);
                    self.i += 1;
                }
            }
        }

        self.i += 1;

        String::from_utf8(bytes).ok()
    }

    /// A double-quoted string with no variable: the escapes of `var_export()` and of the dumper
    /// (`\n`, `\r`, `\t`, `\0`, `\\`, `\"`, `\$`).
    fn double_quoted(&mut self) -> Option<String> {
        self.i += 1;

        let mut bytes = Vec::new();
        loop {
            match *self.s.get(self.i)? {
                b'"' => break,
                b'\\' => {
                    let escaped = match *self.s.get(self.i + 1)? {
                        b'n' => b'\n',
                        b'r' => b'\r',
                        b't' => b'\t',
                        b'0' => 0,
                        c @ (b'\\' | b'"' | b'$') => c,
                        _ => {
                            bytes.push(b'\\');
                            self.i += 1;
                            continue;
                        }
                    };
                    bytes.push(escaped);
                    self.i += 2;
                }
                c => {
                    bytes.push(c);
                    self.i += 1;
                }
            }
        }

        self.i += 1;

        String::from_utf8(bytes).ok()
    }

    /// `[...]`: the plain items and the `key => value` items.
    fn list(&mut self) -> Option<Vec<(Option<String>, Value)>> {
        self.i += 1;

        let mut items = Vec::new();
        loop {
            self.ws();
            if self.eat("]") {
                return Some(items);
            }

            let mut value = self.value()?;
            let mut key = None;
            self.ws();
            if self.eat("=>") {
                key = string(&value).map(str::to_string);
                value = self.value()?;
                self.ws();
            }

            items.push((key, value));
            if !self.eat(",") && !self.s[self.i..].starts_with(b"]") {
                return None;
            }
        }
    }

    /// A scalar that is not a string: its text ends at `,`, `]` or a space.
    fn scalar(&mut self) -> Option<Value> {
        let start = self.i;
        while self.s.get(self.i).is_some_and(|c| !matches!(c, b',' | b']' | b'[' | b'\'' | b'"') && !c.is_ascii_whitespace()) {
            self.i += 1;
        }

        (self.i > start).then_some(Value::Other)
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::tests::temp_dir;
    use std::fs::File;
    use std::time::Duration;

    fn routes(lines: &[&str]) -> Vec<Route> {
        parse(&format!("<?php\n\n// This file has been auto-generated by the Symfony Routing Component.\n\nreturn [\n{}\n];\n", lines.iter().map(|l| format!("    {l}")).collect::<Vec<_>>().join("\n")), Path::new("/app/var/cache/dev/url_generating_routes.php"))
    }

    fn path(tokens: &str) -> String {
        let line = format!("'r' => [[], ['_controller' => 'C::m'], [], {tokens}, [], [], []],");
        routes(&[&line]).remove(0).path
    }

    #[test]
    fn parse_reads_the_name_the_path_and_the_controller() {
        let list = routes(&[r"'legal_terms' => [[], ['_controller' => 'App\\Controller\\LegalController::terms'], [], [['text', '/legal/terms']], [], [], []],"]);
        assert_eq!(list.len(), 1);
        assert_eq!(list[0].name, "legal_terms");
        assert_eq!(list[0].path, "/legal/terms");
        assert_eq!(list[0].fqn, r"App\Controller\LegalController::terms");
        assert_eq!(list[0].kind, RouteKind::Cached);
        assert!(!list[0].default_name);
        assert_eq!(list[0].file, Path::new("/app/var/cache/dev/url_generating_routes.php"));
    }

    /// Lines of a file that Symfony wrote (`CompiledUrlGeneratorDumper`, the fixture app of the
    /// PHPUnit tests).
    #[test]
    fn parse_reads_the_lines_of_a_symfony_dump() {
        let list = routes(&[
            r"'app_ui_path_shelfpage' => [['id', 'limit'], ['_route_mapping' => ['id' => 'scientist'], 'id' => null, 'limit' => 10, '_controller' => 'phem.controller.page', '_phem_page' => 'App\\Ui\\Path\\ShelfPage'], [], [['variable', '/', '[^/]++', 'limit', true], ['variable', '/', '[^/]++', 'id', true], ['text', '/shelves']], [], [], []],",
            r"'_preview_error' => [['code', '_format'], ['_controller' => 'error_controller::preview', '_format' => 'html'], ['code' => '\\d+'], [['variable', '.', '[^/]++', '_format', true], ['variable', '/', '\\d+', 'code', true], ['text', '/_error']], [], [], []],",
            r"'routed_in_config' => [['id'], ['_route_mapping' => ['id' => 'scientist'], '_controller' => 'phem.controller.page', '_phem_page' => 'App\\Ui\\Path\\RoutedInConfigPage'], [], [['variable', '/', '[^/]++', 'id', true], ['text', '/routed-in-config']], [], [], []],",
            r"'App\\Ui\\Path\\RoutedInConfigPage' => [['id'], ['_route_mapping' => ['id' => 'scientist'], '_controller' => 'phem.controller.page', '_phem_page' => 'App\\Ui\\Path\\RoutedInConfigPage'], [], [['variable', '/', '[^/]++', 'id', true], ['text', '/routed-in-config']], [], [], []],",
        ]);
        let routes: Vec<_> = list.iter().map(|r| (r.name.as_str(), r.path.as_str(), r.fqn.as_str())).collect();
        assert_eq!(routes, [
            ("app_ui_path_shelfpage", "/shelves/{id}/{limit}", r"App\Ui\Path\ShelfPage"),
            ("_preview_error", "/_error/{code}.{_format}", "error_controller::preview"),
            ("routed_in_config", "/routed-in-config/{id}", r"App\Ui\Path\RoutedInConfigPage"),
        ]);
    }

    #[test]
    fn parse_puts_the_tokens_in_order() {
        assert_eq!(path("[['variable', '/', '[^/]++', 'token', true], ['text', '/_wdt']]"), "/_wdt/{token}");
        assert_eq!(path("[['variable', '/', '[^/]++', 'slug', true], ['variable', '/', '\\d+', 'year', true], ['text', '/blog']]"), "/blog/{year}/{slug}");
        assert_eq!(path(r"[['variable', '/', '[^/\\],\']++', 'name', true, false], ['text', '/x']]"), "/x/{name}");
        assert_eq!(path("[['text', '/']]"), "/");
        assert_eq!(path("[]"), "/");
    }

    #[test]
    fn parse_skips_the_event_routes_and_the_aliases() {
        let list = routes(&[
            r"'phem_event.welcome' => [[], ['_controller' => 'phem.controller.event', '_phem_page' => 'App\\Ui\\About\\WelcomePage', '_phem_methods' => [], '_canonical_route' => 'welcome'], [], [['text', '/welcome']], [], [], []],",
            r"'about_us' => [[], ['_controller' => 'phem.controller.page', '_phem_page' => 'App\\Ui\\About\\AboutPage'], [], [['text', '/about-us']], [], [], []],",
            r"'App\\Ui\\About\\AboutPage' => [[], ['_controller' => 'phem.controller.page', '_phem_page' => 'App\\Ui\\About\\AboutPage'], [], [['text', '/about-us']], [], [], []],",
        ]);
        let names: Vec<_> = list.iter().map(|r| r.name.as_str()).collect();
        assert_eq!(names, ["about_us"]);
    }

    #[test]
    fn parse_reads_an_integer_key_and_joined_strings() {
        let list = routes(&[
            r#"'tags' => [[], ['_controller' => 'App\\Controller\\TagController::list', 'tags' => [1 => 'b', 5 => 'c'], 'note' => 'a'."\n".'b', 'nul' => '' . "\0" . ''], [], [['text', '/tags']], [], [], []],"#,
            r#"'quoted' => [[], ['_controller' => "App\\Controller\\Q::m"], [], [['text', "/q\$"]], [], [], []],"#,
        ]);
        let routes: Vec<_> = list.iter().map(|r| (r.name.as_str(), r.path.as_str(), r.fqn.as_str())).collect();
        assert_eq!(routes, [("tags", "/tags", r"App\Controller\TagController::list"), ("quoted", "/q$", r"App\Controller\Q::m")]);
    }

    #[test]
    fn parse_gives_one_route_for_the_locales_of_a_localized_route() {
        let list = routes(&[
            r"'about.en' => [[], ['_locale' => 'en', '_controller' => 'App\\Controller\\AboutController::show', '_canonical_route' => 'about'], ['_locale' => 'en'], [['text', '/about']], [], [], []],",
            r"'about.fr' => [[], ['_locale' => 'fr', '_controller' => 'App\\Controller\\AboutController::show', '_canonical_route' => 'about'], ['_locale' => 'fr'], [['text', '/a-propos']], [], [], []],",
        ]);
        let routes: Vec<_> = list.iter().map(|r| (r.name.as_str(), r.path.as_str())).collect();
        assert_eq!(routes, [("about", "/about")]);
    }

    #[test]
    fn parse_takes_the_page_of_a_page_route() {
        let list = routes(&[r"'routed_in_config' => [[], ['_controller' => 'phem.controller.page', '_phem_page' => 'App\\Ui\\Path\\RoutedInConfigPage'], [], [['text', '/routed']], [], [], []],"]);
        assert_eq!(list[0].fqn, r"App\Ui\Path\RoutedInConfigPage");

        let list = routes(&["'no_controller' => [[], [], [], [['text', '/none']], [], [], []],"]);
        assert_eq!(list[0].fqn, "");
    }

    #[test]
    fn parse_skips_a_broken_line() {
        let list = routes(&[
            r"'cut' => [[], ['_controller' => 'App\\Controller\\X::y'], [], [['text', '/cut",
            "'no_list' => 'x',",
            "'bad_token' => [[], [], [], [['other', '/x']], [], [], []],",
            r"'ok' => [[], ['_controller' => 'App\\Controller\\X::y'], [], [['text', '/ok']], [], [], []],",
        ]);
        let names: Vec<_> = list.iter().map(|r| r.name.as_str()).collect();
        assert_eq!(names, ["ok"]);
        assert!(parse("<?php\nreturn [\n];\n", Path::new("x")).is_empty());
    }

    fn live(name: &str, path: &str) -> Route {
        Route { kind: RouteKind::Controller, name: name.into(), default_name: false, path: path.into(), fqn: format!("App\\Controller\\{name}"), file: PathBuf::new(), offset: 0 }
    }

    #[test]
    fn merge_keeps_the_live_routes_first() {
        let cached = routes(&[
            "'legal_terms' => [[], [], [], [['text', '/legal/terms']], [], [], []],",
            "'api_export' => [[], [], [], [['text', '/stale']], [], [], []],",
        ]);
        let list = merge(vec![live("home", "/"), live("api_export", "/api/export")], &cached);
        let names: Vec<_> = list.iter().map(|r| (r.name.as_str(), r.path.as_str())).collect();
        assert_eq!(names, [("home", "/"), ("api_export", "/api/export"), ("legal_terms", "/legal/terms")]);
    }

    #[test]
    fn merge_drops_the_old_name_of_a_live_page_or_controller() {
        let cached = routes(&[
            r"'about' => [[], ['_controller' => 'phem.controller.page', '_phem_page' => 'App\\Controller\\about_us'], [], [['text', '/about']], [], [], []],",
            r"'old_export' => [[], ['_controller' => 'App\\Controller\\api_export'], [], [['text', '/export']], [], [], []],",
            r"'legal_terms' => [[], ['_controller' => 'App\\Controller\\LegalController::terms'], [], [['text', '/legal/terms']], [], [], []],",
            "'no_controller' => [[], [], [], [['text', '/none']], [], [], []],",
        ]);
        let list = merge(vec![live("about_us", "/about"), live("api_export", "/api/export")], &cached);
        let names: Vec<_> = list.iter().map(|r| r.name.as_str()).collect();
        assert_eq!(names, ["about_us", "api_export", "legal_terms", "no_controller"]);
    }

    #[test]
    fn routes_read_the_file_again_when_its_mtime_changes() {
        let root = temp_dir();
        let file = root.join(FILE);
        let cache = RouterCache::new(&root);
        assert!(cache.routes().is_empty(), "no file");

        // The names have the same length, so the file keeps its size.
        let write = |name: &str| std::fs::write(&file, format!("<?php\nreturn [\n    '{name}' => [[], [], [], [['text', '/{name}']], [], [], []],\n];\n")).unwrap();
        std::fs::create_dir_all(file.parent().unwrap()).unwrap();
        write("one");
        let names = |cache: &RouterCache| cache.routes().iter().map(|r| r.name.clone()).collect::<Vec<_>>();
        assert_eq!(names(&cache), ["one"]);

        // The same mtime and size: the kept list.
        let mtime = std::fs::metadata(&file).unwrap().modified().unwrap();
        write("two");
        File::options().write(true).open(&file).unwrap().set_modified(mtime).unwrap();
        assert_eq!(names(&cache), ["one"]);

        // A new mtime: the new list.
        File::options().write(true).open(&file).unwrap().set_modified(mtime + Duration::from_secs(10)).unwrap();
        assert_eq!(names(&cache), ["two"]);

        // The same mtime and a new size: the new list.
        write("three");
        File::options().write(true).open(&file).unwrap().set_modified(mtime + Duration::from_secs(10)).unwrap();
        assert_eq!(names(&cache), ["three"]);

        std::fs::remove_file(&file).unwrap();
        assert!(cache.routes().is_empty(), "a removed file");
    }
}
