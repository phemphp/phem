//! The Twig extensions and the controller routes of the `.php` files of a project. The index reads
//! a file when it needs it, and it keeps each file until its modification time changes.
//!
//! A Twig item comes from an attribute (`#[AsTwigFilter('money')]`) or from the `getFilters()`,
//! `getFunctions()` and `getTests()` methods of an extension (see `twig_extension`). The
//! extensions of the Composer vendor dir give the declarations of the built-in items.

use crate::data;
use crate::decl::{parse, Attribute, Class, Method, Param, Parsed};
use crate::project::{controller_routes, quoted, Route, ATTR_NAME};
use crate::twig_extension::{declared, may_declare, Declared};
use crate::types::resolve_name;
use phemc_syntax::doc::doc_tags;
use regex::Regex;
use std::cell::RefCell;
use std::collections::{BTreeSet, HashMap};
use std::path::{Path, PathBuf};
use std::rc::Rc;
use std::sync::LazyLock;

static FIRST_STRING: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"^\s*(?:'([^']*)'|"([^"]*)")"#).unwrap());
static ATTRIBUTE_OPTION: LazyLock<Regex> = LazyLock::new(|| Regex::new(r"\b(needsCharset|needsEnvironment|needsContext|needsIsSandboxed)\s*:\s*(?i:(true|false))\b").unwrap());
static ARRAY_OPTION: LazyLock<Regex> = LazyLock::new(|| Regex::new(r#"['"](needs_charset|needs_environment|needs_context|needs_is_sandboxed)['"]\s*=>\s*(?i:(true|false))\b"#).unwrap());

/// Finds the file of a class: the class index of the project.
pub type ClassFile<'a> = &'a dyn Fn(&str) -> Option<PathBuf>;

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

/// A filter, a function or a test of a Twig extension.
#[derive(Clone, Debug)]
pub struct AppTwig {
    pub kind: TwigKind,
    pub name: String,
    /// `money(currency = 'EUR')`, or `money` for a filter with no argument.
    pub signature: String,
    /// The text to insert for a test: `weekend` or `divisible(${1})`.
    pub snippet: String,
    pub doc: String,
    /// `App\Twig\AppExtension::formatMoney`. `None` when the index does not find the method.
    pub method: Option<String>,
    pub file: PathBuf,
    /// The offset of the declaration: the name of the method of an attribute, or the name in
    /// `new TwigFilter('money', ...)`.
    pub offset: usize,
}

/// The declaration of a Twig item in a vendor extension: `new TwigFilter('upper', ...)`.
#[derive(Clone, Debug)]
pub struct Declaration {
    pub kind: TwigKind,
    pub name: String,
    pub file: PathBuf,
    /// The offset of the name, after the quote.
    pub offset: usize,
}

/// The app items of one `.php` file.
#[derive(Debug, Default)]
pub struct AppItems {
    pub file: PathBuf,
    /// The items of the attributes.
    pub twig: Vec<AppTwig>,
    /// The items of `getFilters()`, `getFunctions()` and `getTests()`. Their method can be in
    /// another file, so the index finds it when it merges the items (see `AppIndex::twig()`).
    pub declared: Vec<Declared>,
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
    /// The Twig extensions of the Composer vendor dir.
    vendor_files: Vec<PathBuf>,
    /// The declarations of the vendor extensions. The index reads them once: a Composer update
    /// loads the project again.
    vendor: RefCell<Option<Rc<Vec<Declaration>>>>,
    /// The merged Twig items of each kind (see `merge()`).
    merged: RefCell<HashMap<TwigKind, Rc<Vec<TwigCallable>>>>,
}

impl AppIndex {
    pub fn new(files: BTreeSet<PathBuf>, vendor_files: Vec<PathBuf>) -> Self {
        AppIndex { files, vendor_files, ..Self::default() }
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

    /// The built-in, the app and the vendor Twig items of a kind (see `merge()`). `class_file`
    /// finds the method of an item of `getFilters()` in the file of its class.
    pub fn twig(&self, kind: TwigKind, class_file: ClassFile) -> Rc<Vec<TwigCallable>> {
        if let Some(list) = self.merged.borrow().get(&kind) {
            return list.clone();
        }

        let mut methods = Methods::new(class_file);
        let mut app = Vec::new();
        for items in self.items() {
            app.extend(items.twig.iter().cloned());
            app.extend(items.declared.iter().filter_map(|d| methods.item(d, &items.file)));
        }

        let list = Rc::new(merge(kind, &app, &self.vendor()));
        self.merged.borrow_mut().insert(kind, list.clone());

        list
    }

    /// The declarations of the Twig extensions of the Composer vendor dir.
    fn vendor(&self) -> Rc<Vec<Declaration>> {
        if let Some(list) = self.vendor.borrow().as_ref() {
            return list.clone();
        }

        let mut list = Vec::new();
        for file in &self.vendor_files {
            let Ok(code) = std::fs::read_to_string(file) else { continue };
            if !may_declare(&code) {
                continue;
            }

            let parsed = parse(&code);
            list.extend(declared(&code, &parsed).into_iter().map(|d| Declaration { kind: d.kind, name: d.name, file: file.clone(), offset: d.offset }));
        }

        let list = Rc::new(list);
        *self.vendor.borrow_mut() = Some(list.clone());

        list
    }
}

/// The app items of the code of one `.php` file.
pub fn read(code: &str, file: &Path) -> AppItems {
    if !code.contains("AsTwig") && !code.contains("Route") && !may_declare(code) {
        return AppItems::default();
    }

    let parsed = parse(code);

    let mut items = AppItems { file: file.to_path_buf(), declared: declared(code, &parsed), ..AppItems::default() };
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

        let params = twig_params(parsed, kind, Needs::of_attribute(&attr.args), &method.params);
        let (signature, snippet) = signature(kind, &name, Some(&params));

        list.push(AppTwig { kind, name, signature, snippet, doc: doc_tags(&method.doc).summary, method: Some(format!("{}::{}", class.fqn, method.name)), file: file.to_path_buf(), offset: method.offset });
    }

    list
}

/// The signature and the snippet of an item with the parameters of its Twig signature. `None`
/// when the index does not know the parameters: the signature is then `name(...)`.
fn signature(kind: TwigKind, name: &str, params: Option<&[String]>) -> (String, String) {
    let Some(params) = params else { return (format!("{name}(...)"), name.to_string()) };

    let call = format!("{name}({})", params.join(", "));
    let signature = match kind {
        TwigKind::Function => call,
        _ if params.is_empty() => name.to_string(),
        _ => call,
    };

    let snippet = if kind == TwigKind::Test && !params.is_empty() { format!("{name}(${{1}})") } else { name.to_string() };

    (signature, snippet)
}

/// Finds the methods of the declared items. It parses each file once.
struct Methods<'a> {
    class_file: ClassFile<'a>,
    parsed: HashMap<PathBuf, Option<Rc<Parsed>>>,
}

impl<'a> Methods<'a> {
    fn new(class_file: ClassFile<'a>) -> Self {
        Methods { class_file, parsed: HashMap::new() }
    }

    fn parsed(&mut self, file: &Path) -> Option<Rc<Parsed>> {
        self.parsed.entry(file.to_path_buf()).or_insert_with(|| std::fs::read_to_string(file).ok().map(|code| Rc::new(parse(&code)))).clone()
    }

    /// The parsed file and the class with a name: in the file of the extension, else in the file
    /// of the class.
    fn class(&mut self, fqn: &str, file: &Path) -> Option<(Rc<Parsed>, Class)> {
        let find = |parsed: &Parsed| parsed.classes.iter().find(|c| c.fqn.eq_ignore_ascii_case(fqn)).cloned();

        if let Some(here) = self.parsed(file) {
            if let Some(class) = find(&here) {
                return Some((here, class));
            }
        }

        let other = self.parsed(&(self.class_file)(fqn)?)?;
        let class = find(&other)?;

        Some((other, class))
    }

    /// A method of a class, of its parent classes or of their traits, and its parsed file.
    fn method(&mut self, class: &str, method: &str, file: &Path) -> Option<(Rc<Parsed>, Method)> {
        let mut queue = vec![class.to_string()];
        let mut seen = Vec::new();
        while let Some(fqn) = queue.pop() {
            if seen.len() > 16 || seen.iter().any(|s: &String| s.eq_ignore_ascii_case(&fqn)) {
                continue;
            }

            seen.push(fqn.clone());
            let Some((parsed, class)) = self.class(&fqn, file) else { continue };
            if let Some(found) = class.methods.iter().find(|m| m.name.eq_ignore_ascii_case(method)) {
                return Some((parsed, found.clone()));
            }

            // The traits first, as PHP finds a method of a trait before a method of the parent.
            queue.extend(class.extends.iter().filter_map(|n| resolve_name(&parsed, n)));
            queue.extend(class.traits.iter().rev().filter_map(|n| resolve_name(&parsed, n)));
        }

        None
    }

    /// The item of a declaration. A name with the prefix of the functions of the compiled
    /// templates (`phem_on`) gives no item.
    fn item(&mut self, d: &Declared, file: &Path) -> Option<AppTwig> {
        if d.name.starts_with(data::INTERNAL_PREFIX) {
            return None;
        }

        let found = d.method.as_ref().and_then(|(class, method)| Some((format!("{class}::{method}"), self.method(class, method, file)?)));
        let (params, doc) = match &found {
            Some((_, (parsed, method))) => (Some(twig_params(parsed, d.kind, Needs::of_options(&d.options), &method.params)), doc_tags(&method.doc).summary),
            None => (None, String::new()),
        };

        let (signature, snippet) = signature(d.kind, &d.name, params.as_deref());

        Some(AppTwig { kind: d.kind, name: d.name.clone(), signature, snippet, doc, method: found.map(|(name, _)| name), file: file.to_path_buf(), offset: d.offset })
    }
}

/// The options that make Twig give values before the arguments. `None` when the declaration does
/// not set the option.
#[derive(Clone, Copy, Debug, Default)]
struct Needs {
    charset: Option<bool>,
    environment: Option<bool>,
    context: Option<bool>,
    sandboxed: Option<bool>,
}

impl Needs {
    /// The named arguments of an attribute: `needsEnvironment: true`.
    fn of_attribute(args: &str) -> Self {
        Self::of(&ATTRIBUTE_OPTION, args, ["needsCharset", "needsEnvironment", "needsContext", "needsIsSandboxed"])
    }

    /// The options of `new TwigFilter()`: `['needs_environment' => true]`. Twig gives the
    /// environment only with the option.
    fn of_options(options: &str) -> Self {
        let needs = Self::of(&ARRAY_OPTION, options, ["needs_charset", "needs_environment", "needs_context", "needs_is_sandboxed"]);

        Needs { environment: Some(needs.environment.unwrap_or(false)), ..needs }
    }

    fn of(re: &Regex, text: &str, [charset, environment, context, sandboxed]: [&str; 4]) -> Self {
        let option = |name: &str| re.captures_iter(text).find(|c| &c[1] == name).map(|c| c[2].eq_ignore_ascii_case("true"));

        Needs { charset: option(charset), environment: option(environment), context: option(context), sandboxed: option(sandboxed) }
    }
}

/// The parameters of the Twig signature: the PHP parameters, without the parameters that Twig
/// gives before the arguments, in the order of `Twig\Node\Expression\CallExpression`: the charset,
/// the environment, the context, the sandbox state, and the value of a filter or a test.
fn twig_params(parsed: &Parsed, kind: TwigKind, needs: Needs, params: &[Param]) -> Vec<String> {
    // Without the option, Twig gives the environment when the first parameter has its type.
    let needs_environment = needs.environment.unwrap_or_else(|| params.first().is_some_and(|p| is_environment(parsed, p)));
    let mut drop = [needs.charset, Some(needs_environment), needs.context, needs.sandboxed].iter().filter(|o| **o == Some(true)).count();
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

/// A Twig filter, function or test: built-in (`data.rs`), of the application, or of a package.
#[derive(Clone, Debug)]
pub struct TwigCallable {
    pub name: String,
    pub signature: String,
    pub snippet: String,
    pub doc: String,
    /// The PHP method of an app item: `App\Twig\AppExtension::formatMoney`.
    pub method: Option<String>,
    /// The file and the offset of the declaration. `None` for a built-in item that no extension
    /// of the Composer vendor dir declares.
    pub location: Option<(PathBuf, usize)>,
    /// An item of Twig or of a package, not of the app.
    pub builtin: bool,
}

impl TwigCallable {
    /// A built-in item, with the declaration of a vendor extension.
    fn builtin(kind: TwigKind, (name, second, doc): &(&str, &str, &str), declaration: Option<&Declaration>) -> Self {
        let (signature, snippet) = match kind {
            TwigKind::Test => ("test".to_string(), second.to_string()),
            _ => (second.to_string(), name.to_string()),
        };

        TwigCallable { name: name.to_string(), signature, snippet, doc: doc.to_string(), method: None, location: declaration.map(|d| (d.file.clone(), d.offset)), builtin: true }
    }

    fn app(t: &AppTwig) -> Self {
        TwigCallable { name: t.name.clone(), signature: t.signature.clone(), snippet: t.snippet.clone(), doc: t.doc.clone(), method: t.method.clone(), location: Some((t.file.clone(), t.offset)), builtin: false }
    }
}

/// The app items of a kind and the built-in items. An app item replaces a built-in item with the
/// same name, and a built-in item gets the declaration of the vendor item with its name. Of two
/// app items with the same name, the first one wins.
///
/// A vendor item that the built-in list does not have gives no item: the server does not know
/// whether the app registers its extension (Twig Bridge has the extensions of all the optional
/// components).
pub fn merge(kind: TwigKind, app: &[AppTwig], vendor: &[Declaration]) -> Vec<TwigCallable> {
    let builtin = match kind {
        TwigKind::Filter => data::FILTERS,
        TwigKind::Function => data::FUNCTIONS,
        TwigKind::Test => data::TESTS,
    };

    let mut list: Vec<TwigCallable> = Vec::new();
    for t in app.iter().filter(|t| t.kind == kind) {
        if !list.iter().any(|a| a.name == t.name) {
            list.push(TwigCallable::app(t));
        }
    }

    let declaration = |name: &str| vendor.iter().find(|v| v.kind == kind && v.name == name);
    let mut builtins: Vec<TwigCallable> = builtin.iter().filter(|b| !list.iter().any(|a| a.name == b.0)).map(|b| TwigCallable::builtin(kind, b, declaration(b.0))).collect();

    // The built-in items come first, then the app items.
    builtins.extend(list);

    builtins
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
        let summary: Vec<_> = list.iter().map(|t| (t.kind, t.name.as_str(), t.signature.as_str(), t.snippet.as_str(), t.method.as_deref().unwrap())).collect();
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
        let names = |index: &AppIndex| index.twig(TwigKind::Filter, &no_class).iter().filter(|t| !t.builtin).map(|t| t.name.clone()).collect::<Vec<_>>();

        let index = AppIndex::new(BTreeSet::from([file.clone()]), Vec::new());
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
        let filters = merge(TwigKind::Filter, &twig(&code), &[]);
        let upper: Vec<_> = filters.iter().filter(|f| f.name == "upper").collect();
        assert_eq!(upper.len(), 1);
        assert_eq!(upper[0].signature, "upper(suffix = '!')");
        assert_eq!(upper[0].method.as_deref(), Some("App\\Twig\\X::shout"));
        assert!(!upper[0].builtin);
        assert!(filters.iter().any(|f| f.name == "lower" && f.builtin && f.location.is_none()));
    }

    fn no_class(_: &str) -> Option<PathBuf> {
        None
    }

    #[test]
    fn reads_the_items_of_get_filters_and_their_methods_in_a_runtime() {
        let dir = crate::tests::temp_dir();
        let extension = dir.join("AppExtension.php");
        let runtime = dir.join("AppRuntime.php");
        let extension_code = "<?php\nnamespace App\\Twig;\n\nuse Twig\\Extension\\AbstractExtension;\nuse Twig\\TwigFilter;\nuse Twig\\TwigFunction;\n\nfinal class AppExtension extends BaseExtension\n{\n    public function getFilters(): array\n    {\n        return [new TwigFilter('money', [AppRuntime::class, 'money'], ['needs_environment' => true])];\n    }\n\n    public function getFunctions(): array\n    {\n        return [\n            new TwigFunction('initials', $this->initials(...)),\n            new TwigFunction('phem_on', [$this, 'initials']),\n            new TwigFunction('lost', [Lost::class, 'lost']),\n            new TwigFunction('inherited', [$this, 'base']),\n        ];\n    }\n\n    /** The initials of a name. */\n    public function initials(string $name, int $max = 2): string\n    {\n        return '';\n    }\n}\n";
        std::fs::write(&extension, extension_code).unwrap();
        std::fs::write(&runtime, "<?php\nnamespace App\\Twig;\n\nuse Twig\\Environment;\n\nfinal class AppRuntime\n{\n    /** Formats cents as money. */\n    public function money(Environment $env, int $cents, string $currency = 'EUR'): string\n    {\n        return '';\n    }\n}\n").unwrap();

        let base = dir.join("BaseExtension.php");
        std::fs::write(&base, "<?php\nnamespace App\\Twig;\n\nabstract class BaseExtension\n{\n    use Helpers;\n}\n\ntrait Helpers\n{\n    public function base(string $id): string\n    {\n        return '';\n    }\n}\n").unwrap();

        let index = AppIndex::new(BTreeSet::from([extension.clone(), runtime.clone()]), Vec::new());
        let class_file = |fqn: &str| match fqn {
            "App\\Twig\\AppRuntime" => Some(runtime.clone()),
            "App\\Twig\\BaseExtension" | "App\\Twig\\Helpers" => Some(base.clone()),
            _ => None,
        };

        // The method of the runtime gives the signature. The item goes to its name in `getFilters()`.
        let filters = index.twig(TwigKind::Filter, &class_file);
        let money = filters.iter().find(|f| f.name == "money").unwrap();
        assert_eq!((money.signature.as_str(), money.doc.as_str(), money.method.as_deref(), money.builtin), ("money(currency = 'EUR')", "Formats cents as money.", Some("App\\Twig\\AppRuntime::money"), false));
        let (file, offset) = money.location.clone().unwrap();
        assert_eq!((file, &extension_code[offset..offset + 5]), (extension.clone(), "money"));

        // A function of the compiled templates gives no item, a method of a parent class gives
        // the signature, and a method that the index does not find gives no parameters.
        let functions = index.twig(TwigKind::Function, &class_file);
        let app: Vec<_> = functions.iter().filter(|f| !f.builtin).map(|f| (f.name.as_str(), f.signature.as_str(), f.method.as_deref())).collect();
        assert_eq!(app, [("initials", "initials(name, max = 2)", Some("App\\Twig\\AppExtension::initials")), ("lost", "lost(...)", None), ("inherited", "inherited(id)", Some("App\\Twig\\AppExtension::base"))]);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_vendor_extension_gives_the_declaration_of_a_builtin_item() {
        let dir = crate::tests::temp_dir();
        let core = dir.join("CoreExtension.php");
        let code = "<?php\nnamespace Twig\\Extension;\n\nuse Twig\\TwigFilter;\n\nfinal class CoreExtension extends AbstractExtension\n{\n    public function getFilters(): array\n    {\n        return [\n            new TwigFilter('upper', [self::class, 'upper'], ['needs_charset' => true]),\n            new TwigFilter('shout', [self::class, 'upper'], ['needs_charset' => true]),\n            new TwigFilter('phem_head', [self::class, 'upper']),\n        ];\n    }\n\n    /** Upper case. */\n    public static function upper(string $charset, $string, string $suffix = ''): string\n    {\n        return '';\n    }\n}\n";
        std::fs::write(&core, code).unwrap();

        let index = AppIndex::new(BTreeSet::new(), vec![core.clone()]);
        let filters = index.twig(TwigKind::Filter, &no_class);

        // The built-in item keeps its signature and its doc, and gets the declaration.
        let upper = filters.iter().find(|f| f.name == "upper").unwrap();
        let (file, offset) = upper.location.clone().unwrap();
        assert_eq!((upper.signature.as_str(), upper.builtin, upper.method.as_deref()), ("upper", true, None));
        assert_eq!((file, &code[offset..offset + 5]), (core.clone(), "upper"));

        // An item that the built-in list does not have gives no item: the app may not register
        // the extension.
        assert!(!filters.iter().any(|f| f.name == "shout" || f.name == "phem_head"));

        std::fs::remove_dir_all(dir).unwrap();
    }
}
