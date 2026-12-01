//! The Twig extensions and the controller routes of the `.php` files of a project. The index reads
//! a file when it needs it, and it keeps each file until its modification time changes.

use crate::data;
use crate::decl::{parse, Attribute, Class, Method, Param, Parsed};
use crate::project::{controller_routes, quoted, Route, ATTR_NAME};
use crate::types::resolve_name;
use phemc_syntax::doc::doc_tags;
use regex::Regex;
use std::cell::RefCell;
use std::collections::{BTreeSet, HashMap};
use std::path::{Path, PathBuf};
use std::rc::Rc;
use std::sync::LazyLock;

static FIRST_STRING: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"^\s*(?:'([^']*)'|"([^"]*)")"#).unwrap());
static TRUE_OPTION: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"\b(needsCharset|needsEnvironment|needsContext|needsIsSandboxed)\s*:\s*(?i:(true|false))\b").unwrap());

#[derive(Clone, Copy, Debug, PartialEq, Eq, Hash)]
pub enum TwigKind {
    Filter,
    Function,
    Test,
}

impl TwigKind {
    /// The kind of a Twig attribute: `AsTwigFilter`, `\Twig\Attribute\AsTwigFunction`.
    fn of(attr: &Attribute) -> Option<Self> {
        match attr.name.rsplit('\\').next()? {
            "AsTwigFilter" => Some(Self::Filter),
            "AsTwigFunction" => Some(Self::Function),
            "AsTwigTest" => Some(Self::Test),
            _ => None,
        }
    }
}

/// A filter, a function or a test of a Twig extension of the application.
#[derive(Clone, Debug)]
pub struct AppTwig {
    pub kind: TwigKind,
    pub name: String,
    /// `money(currency = 'EUR')`, or `money` for a filter with no argument.
    pub signature: String,
    /// The text to insert for a test: `weekend` or `divisible(${1})`.
    pub snippet: String,
    pub doc: String,
    /// `App\Twig\AppExtension::formatMoney`.
    pub method: String,
    pub file: PathBuf,
    /// The offset of the name of the method.
    pub offset: usize,
}

/// The app items of one `.php` file.
#[derive(Debug, Default)]
pub struct AppItems {
    pub twig: Vec<AppTwig>,
    pub routes: Vec<Route>,
}

/// The app items of the source files of a project: the `.php` files of the `autoload` PSR-4
/// directories of `composer.json` (see `Project::load`). The index reads a file when it needs it,
/// and it keeps the file until the server tells it that the file changed (see `changed()`): the
/// requests do not check the files on disk.
#[derive(Default)]
pub struct AppIndex {
    files: BTreeSet<PathBuf>,
    cache: RefCell<HashMap<PathBuf, Rc<AppItems>>>,
    /// The merged Twig items of each kind (see `merge()`).
    merged: RefCell<HashMap<TwigKind, Rc<Vec<TwigCallable>>>>,
}

impl AppIndex {
    pub fn new(files: BTreeSet<PathBuf>) -> Self {
        AppIndex { files, ..Self::default() }
    }

    /// Whether a file is a source file of the app: a `.php` file of the `autoload` PSR-4
    /// directories.
    pub fn contains(&self, file: &Path) -> bool {
        self.files.contains(file)
    }

    /// A file of the index changed on disk: the next request reads it again.
    pub fn changed(&self, file: &Path) {
        if self.cache.borrow_mut().remove(file).is_some() {
            self.merged.borrow_mut().clear();
        }
    }

    /// The items of each file. A file that the index cannot read has no items.
    pub fn items(&self) -> Vec<Rc<AppItems>> {
        let mut cache = self.cache.borrow_mut();

        self.files
            .iter()
            .map(|file| {
                cache
                    .entry(file.clone())
                    .or_insert_with(|| Rc::new(std::fs::read_to_string(file).map(|code| read(&code, file)).unwrap_or_default()))
                    .clone()
            })
            .collect()
    }

    /// The routes of the controllers.
    pub fn routes(&self) -> Vec<Route> {
        self.items().iter().flat_map(|i| i.routes.iter().cloned()).collect()
    }

    /// The built-in and the app Twig items of a kind (see `merge()`).
    pub fn twig(&self, kind: TwigKind) -> Rc<Vec<TwigCallable>> {
        if let Some(list) = self.merged.borrow().get(&kind) {
            return list.clone();
        }

        let list = Rc::new(merge(kind, &self.items()));
        self.merged.borrow_mut().insert(kind, list.clone());

        list
    }
}

/// The app items of the code of one `.php` file.
pub fn read(code: &str, file: &Path) -> AppItems {
    if !code.contains("AsTwig") && !code.contains("Route") {
        return AppItems::default();
    }

    let parsed = parse(code);

    let mut items = AppItems::default();
    for class in &parsed.classes {
        for method in &class.methods {
            items.twig.extend(twig_of(&parsed, class, method, file));
        }

        items.routes.extend(controller_routes(class, file));
    }

    items
}

/// The Twig items of the attributes of one method.
fn twig_of(parsed: &Parsed, class: &Class, method: &Method, file: &Path) -> Vec<AppTwig> {
    let mut list = Vec::new();
    for attr in &method.attributes {
        let Some(kind) = TwigKind::of(attr) else { continue };
        let Some(name) = quoted(&FIRST_STRING, &attr.args).or_else(|| quoted(&ATTR_NAME, &attr.args)).filter(|n| !n.is_empty()) else { continue };

        let params = twig_params(parsed, kind, attr, &method.params);
        let call = format!("{name}({})", params.join(", "));
        let signature = match kind {
            TwigKind::Function => call.clone(),
            _ if params.is_empty() => name.clone(),
            _ => call,
        };

        let snippet = if kind == TwigKind::Test && !params.is_empty() { format!("{name}(${{1}})") } else { name.clone() };

        list.push(AppTwig { kind, name, signature, snippet, doc: doc_tags(&method.doc).summary, method: format!("{}::{}", class.fqn, method.name), file: file.to_path_buf(), offset: method.offset });
    }

    list
}

/// The parameters of the Twig signature: the PHP parameters, without the parameters that Twig
/// gives before the arguments, in the order of `Twig\Node\Expression\CallExpression`: the charset,
/// the environment, the context, the sandbox state, and the value of a filter or a test.
fn twig_params(parsed: &Parsed, kind: TwigKind, attr: &Attribute, params: &[Param]) -> Vec<String> {
    let option = |name: &str| TRUE_OPTION.captures_iter(&attr.args).find(|c| &c[1] == name).map(|c| c[2].eq_ignore_ascii_case("true"));

    // Without the option, Twig gives the environment when the first parameter has its type.
    let needs_environment = option("needsEnvironment").unwrap_or_else(|| params.first().is_some_and(|p| is_environment(parsed, p)));
    let mut drop = [option("needsCharset"), Some(needs_environment), option("needsContext"), option("needsIsSandboxed")].iter().filter(|o| **o == Some(true)).count();
    if kind != TwigKind::Function {
        drop += 1;
    }

    params.iter().skip(drop).map(twig_param).collect()
}

/// A parameter of the type `Twig\Environment`, as `AttributeExtension::needsEnvironment()` checks
/// it: one class type, nullable or not. The `use` imports and the namespace of the file resolve
/// the name.
fn is_environment(parsed: &Parsed, p: &Param) -> bool {
    let ty = p.ty.strip_prefix('?').unwrap_or(&p.ty);
    let types: Vec<&str> = ty.split('|').map(str::trim).filter(|t| !t.eq_ignore_ascii_case("null")).collect();

    !p.variadic && types.len() == 1 && resolve_name(parsed, types[0]).is_some_and(|fqn| fqn.eq_ignore_ascii_case("Twig\\Environment"))
}

/// `currency = 'EUR'`, `...values`: no type and no `$`, as in the built-in lists.
fn twig_param(p: &Param) -> String {
    let mut s = if p.variadic { format!("...{}", p.name) } else { p.name.clone() };
    if let Some(d) = &p.default {
        s += &format!(" = {d}");
    }

    s
}

/// A Twig filter, function or test: built-in (`data.rs`) or of the application.
#[derive(Clone, Debug)]
pub struct TwigCallable {
    pub name: String,
    pub signature: String,
    pub snippet: String,
    pub doc: String,
    /// The method of an app item, with its file and offset. `None` for a built-in item.
    pub app: Option<(String, PathBuf, usize)>,
}

impl TwigCallable {
    fn builtin(kind: TwigKind, (name, second, doc): &(&str, &str, &str)) -> Self {
        let (signature, snippet) = match kind {
            TwigKind::Test => ("test".to_string(), second.to_string()),
            _ => (second.to_string(), name.to_string()),
        };

        TwigCallable { name: name.to_string(), signature, snippet, doc: doc.to_string(), app: None }
    }

    fn app(t: &AppTwig) -> Self {
        TwigCallable { name: t.name.clone(), signature: t.signature.clone(), snippet: t.snippet.clone(), doc: t.doc.clone(), app: Some((t.method.clone(), t.file.clone(), t.offset)) }
    }
}

/// The built-in items of a kind, and the app items. An app item replaces a built-in item with the
/// same name. Of two app items with the same name, the first one wins.
pub fn merge(kind: TwigKind, items: &[Rc<AppItems>]) -> Vec<TwigCallable> {
    let builtin = match kind {
        TwigKind::Filter => data::FILTERS,
        TwigKind::Function => data::FUNCTIONS,
        TwigKind::Test => data::TESTS,
    };

    let mut app: Vec<TwigCallable> = Vec::new();
    for t in items.iter().flat_map(|i| &i.twig).filter(|t| t.kind == kind) {
        if !app.iter().any(|a| a.name == t.name) {
            app.push(TwigCallable::app(t));
        }
    }

    let mut list: Vec<TwigCallable> = builtin.iter().filter(|b| !app.iter().any(|a| a.name == b.0)).map(|b| TwigCallable::builtin(kind, b)).collect();
    list.extend(app);

    list
}

#[cfg(test)]
mod tests {
    use super::*;

    const EXTENSION: &str = r"<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use Twig\Attribute\AsTwigTest;
use Twig\Environment;

final class AppExtension
{
    /**
     * Formats an amount of cents as money.
     */
    #[AsTwigFilter('money')]
    public function formatMoney(int $cents, string $currency = 'EUR'): string
    {
        return number_format($cents / 100, 2).' '.$currency;
    }

    /**
     * The initials of a name.
     */
    #[AsTwigFunction(name: 'initials')]
    public function initials(Environment $env, string $name, int $max = 2): string
    {
        return '';
    }

    #[AsTwigTest('weekend')]
    public function isWeekend(\DateTimeInterface $date): bool
    {
        return $date->format('N') >= 6;
    }
}
";

    fn twig(code: &str) -> Vec<AppTwig> {
        read(code, Path::new("src/Twig/AppExtension.php")).twig
    }

    fn signatures(code: &str) -> Vec<String> {
        twig(code).into_iter().map(|t| t.signature).collect()
    }

    fn extension(methods: &str) -> String {
        format!("<?php\nnamespace App\\Twig;\n\nfinal class X\n{{\n{methods}\n}}\n")
    }

    #[test]
    fn reads_the_twig_filters_functions_and_tests() {
        let list = twig(EXTENSION);
        let summary: Vec<_> = list.iter().map(|t| (t.kind, t.name.as_str(), t.signature.as_str(), t.snippet.as_str(), t.method.as_str())).collect();
        assert_eq!(
            summary,
            [
                (TwigKind::Filter, "money", "money(currency = 'EUR')", "money", "App\\Twig\\AppExtension::formatMoney"),
                (TwigKind::Function, "initials", "initials(name, max = 2)", "initials", "App\\Twig\\AppExtension::initials"),
                (TwigKind::Test, "weekend", "weekend", "weekend", "App\\Twig\\AppExtension::isWeekend"),
            ]
        );
        assert_eq!(list[0].doc, "Formats an amount of cents as money.");
        assert_eq!(&EXTENSION[list[0].offset..list[0].offset + 11], "formatMoney");
        assert_eq!(list[0].file, Path::new("src/Twig/AppExtension.php"));
    }

    #[test]
    fn drops_the_parameters_that_twig_gives() {
        let code = extension(
            r"
    #[AsTwigFilter('a', needsContext: true)]
    public function a(array $context, $value, int $size) {}

    #[AsTwigFilter('b', needsCharset: true, needsEnvironment: true)]
    public function b(string $charset, Environment $env, $value, $mode = null) {}

    #[AsTwigFunction('c', needsEnvironment: false)]
    public function c(Environment $env, int $n) {}

    #[AsTwigFunction('d')]
    public function d(?\Twig\Environment $env, int $n) {}

    #[AsTwigFunction('e', needsIsSandboxed: true)]
    public function e(bool $sandboxed, string ...$values) {}

    #[AsTwigTest('f')]
    public function f($value, int $by) {}

    #[AsTwigFilter('g')]
    public function g($value) {}
",
        );
        assert_eq!(signatures(&code), ["a(size)", "b(mode = null)", "c(env, n)", "d(n)", "e(...values)", "f(by)", "g"]);
        assert_eq!(twig(&code)[5].snippet, "f(${1})");
    }

    #[test]
    fn a_twig_attribute_without_a_name_gives_no_item() {
        let code = extension("    #[AsTwigFilter]\n    public function a($v) {}\n\n    #[AsTwigFilter(isSafe: ['html'])]\n    public function b($v) {}\n");
        assert!(twig(&code).is_empty());
    }

    #[test]
    fn a_function_is_not_a_twig_item() {
        let code = "<?php\nnamespace App\\Twig;\n\n#[AsTwigFunction('money')]\nfunction money($v) {}\n";
        assert!(twig(code).is_empty());
    }

    #[test]
    fn a_file_without_the_attributes_is_not_parsed() {
        let items = read("<?php\nnamespace App;\n\nfinal class Plain\n{\n    public function a() {}\n}\n", Path::new("src/Plain.php"));
        assert!(items.twig.is_empty());
        assert!(items.routes.is_empty());
    }

    #[test]
    fn the_environment_is_the_class_twig_environment() {
        let code = |uses: &str| format!("<?php\nnamespace App\\Twig;\n\n{uses}\nfinal class X\n{{\n    #[AsTwigFunction('f')]\n    public function f(Environment $env, int $n) {{}}\n\n    #[AsTwigFunction('g')]\n    public function g(Environment|null $env, int $n) {{}}\n\n    #[AsTwigFunction('h')]\n    public function h(Environment|string $env, int $n) {{}}\n\n    #[AsTwigFunction('i')]\n    public function i(Environment ...$envs) {{}}\n}}\n");

        // `Environment` of the namespace of the file is `App\Twig\Environment`.
        assert_eq!(signatures(&code("")), ["f(env, n)", "g(env, n)", "h(env, n)", "i(...envs)"]);
        assert_eq!(signatures(&code("use Twig\\Environment;\n")), ["f(n)", "g(n)", "h(env, n)", "i(...envs)"]);
        assert_eq!(signatures(&code("use App\\Domain\\Environment;\n")), ["f(env, n)", "g(env, n)", "h(env, n)", "i(...envs)"]);
        assert_eq!(signatures(&code("use Twig\\Environment as Env;\nuse App\\Domain\\Environment;\n")), ["f(env, n)", "g(env, n)", "h(env, n)", "i(...envs)"]);
    }

    #[test]
    fn the_index_reads_a_file_again_after_a_change() {
        let dir = crate::tests::temp_dir();
        let file = dir.join("AppExtension.php");
        let write = |name: &str| std::fs::write(&file, extension(&format!("    #[AsTwigFilter('{name}')]\n    public function f($v) {{}}\n"))).unwrap();
        let names = |index: &AppIndex| index.twig(TwigKind::Filter).iter().filter(|t| t.app.is_some()).map(|t| t.name.clone()).collect::<Vec<_>>();

        let index = AppIndex::new(BTreeSet::from([file.clone()]));
        write("money");
        assert_eq!(names(&index), ["money"]);

        // The index keeps the file until the server tells it about the change.
        write("price");
        assert_eq!(names(&index), ["money"]);
        index.changed(&file);
        assert_eq!(names(&index), ["price"]);

        // A file that the index cannot read has no items.
        std::fs::remove_file(&file).unwrap();
        index.changed(&file);
        assert!(names(&index).is_empty());

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn an_app_item_replaces_a_builtin_item() {
        let code = extension("    #[AsTwigFilter('upper')]\n    public function shout(string $s, string $suffix = '!') {}\n\n    #[AsTwigFilter('upper')]\n    public function other($s) {}\n");
        let items = [Rc::new(read(&code, Path::new("src/X.php")))];
        let filters = merge(TwigKind::Filter, &items);
        let upper: Vec<_> = filters.iter().filter(|f| f.name == "upper").collect();
        assert_eq!(upper.len(), 1);
        assert_eq!(upper[0].signature, "upper(suffix = '!')");
        assert_eq!(upper[0].app.as_ref().unwrap().0, "App\\Twig\\X::shout");
        assert!(filters.iter().any(|f| f.name == "lower" && f.app.is_none()));
    }
}
