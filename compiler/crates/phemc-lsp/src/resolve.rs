//! The symbol at an offset, for go to definition and hover.

use crate::app_index::{TwigCallable, TwigKind};
use crate::asset_call::is_asset_call;
use crate::callable::Callable;
use crate::classes::{Found, Index, Member, MemberKind};
use crate::complete::{is_image, rel};
use crate::controllers::{self, Part};
use crate::data;
use crate::decl::{join_name, param_text, Component, ComponentKind, UseKind};
use crate::imports::{imports_of, resolve_component};
use crate::markup_classes::{markup_class, MarkupClass};
use crate::project::{FileComponent, Route, RouteKind, SymbolKind};
use crate::scanner::{scan, Context, TwigContext};
use crate::scope::{chain_start, ends_with_word, trim_end, Scope};
use crate::stubs;
use crate::twig::{AttrKind, TwigEnv, VarSource};
use crate::types::resolve_name;
use phemc_syntax::doc::doc_tags;
use regex::Regex;
use std::path::{Path, PathBuf};
use std::sync::LazyLock;

macro_rules! re {
    ($name:ident, $re:expr) => {
        static $name: LazyLock<Regex> = LazyLock::new(|| Regex::new($re).unwrap());
    };
}

re!(ROUTE_CALL, r"\b(path|url)\s*\(\s*$");
re!(CONSTANT_CALL, r"(?:^|[^\w.$])constant\s*\(\s*$");
re!(WORD_END, r"[A-Za-z_]\w*$");
re!(TAG_HEAD, r"^[-~]?\s*$");
re!(FILTER_HEAD, r"\|\s*$");
re!(TEST_HEAD, r"(?:^|[^\w.])is\s+(?:not\s+)?$");
re!(CHAIN_HEAD, r"([A-Za-z_][\w.]*(?:\[[^\]]*\])*(?:\s*\|\s*\w+)*)\s*\.\s*$");
re!(RANGE_HEAD, r"\.\.\s*$");

const EVENT_DOC: &str = "Phem event: the handler runs on the server. It receives a `Phem\\Event`, and a `Phem\\Reply` to reply.";

/// A place in a file.
#[derive(Clone, Debug, PartialEq)]
pub struct Location {
    pub file: PathBuf,
    pub offset: usize,
}

/// What a symbol is, for the semantic tokens.
#[derive(Clone, Copy, Debug, PartialEq)]
pub enum Role {
    /// An HTML element, or an HTML or a controller attribute.
    Html,
    /// A component. `builtin` for a built-in component of Phem.
    Component { builtin: bool },
    /// A prop or a slot of a component, in its tag.
    Prop,
    /// An event attribute: `onClick`.
    Event,
    /// A Twig tag: `for`, `endfor`.
    TwigTag,
    /// A Twig filter, function or test. `builtin` for an item that is not of the app.
    TwigCallable { builtin: bool },
    /// A route name: `path('login')`.
    Route,
    /// An asset path: `asset('images/logo.svg')`.
    Asset,
    /// A class. `enumeration` for an enum.
    Class { enumeration: bool },
    Function,
    Method,
    Property,
    Constant,
    EnumCase,
    /// An array key: `{{ item.price }}`.
    Key,
    Parameter,
    /// A local variable, or a `{% for %}` or `{% set %}` variable.
    Variable,
}

#[derive(Clone, Debug)]
pub struct Symbol {
    /// The byte range of the symbol at the cursor.
    pub range: (usize, usize),
    pub role: Role,
    pub location: Option<Location>,
    /// Markdown.
    pub hover: Option<String>,
    /// The signatures of a function or a method, for a call. An overloaded PHP built-in function
    /// (`strtr`) has one signature for each declaration.
    pub calls: Vec<Callable>,
    /// The declaration of a PHP built-in function, class, member or constant, in the PHP stubs.
    /// The symbol has no `location`, and it cannot change. The stub file never goes to the
    /// editor: the references of the symbol use it to find its usages.
    pub built_in: Option<Location>,
}

/// Whether a controller is a method of a class (`App\\Controller\\LegalController::terms`), not a
/// method of a service (`web_profiler.controller.profiler::homeAction`).
fn is_class_method(controller: &str) -> bool {
    controller.split_once("::").is_some_and(|(class, method)| !class.is_empty() && !class.contains('.') && !method.is_empty() && method.bytes().all(is_word))
}

/// Whether the Twig code before the quote of a string opens a `constant(` call: the string is
/// the fully qualified name of a global constant (`constant('App\\Ui\\LIMIT')`).
pub fn is_constant_call(head: &str) -> bool {
    CONSTANT_CALL.is_match(head)
}

/// The controller of a route of the router cache, with its declaration.
enum CachedTarget {
    /// The class, the method and the declaration of the method.
    Method(String, String, Location),
    Page(Location),
}

fn code(lang: &str, text: &str) -> String {
    format!("```{lang}\n{text}\n```")
}

/// The symbol at `offset` of the current source of `index`.
pub fn symbol_at(index: &Index, offset: usize) -> Option<Symbol> {
    let text = index.current.text.as_str();
    let mut offset = offset.min(text.len());
    while !text.is_char_boundary(offset) {
        offset -= 1;
    }

    Resolver { index, text, offset }.run()
}

struct Resolver<'a, 'p> {
    index: &'a Index<'p>,
    text: &'a str,
    offset: usize,
}

fn is_word(c: u8) -> bool {
    c.is_ascii_alphanumeric() || c == b'_'
}

/// A named slot, or the children: a prop with markup (`footer={{ <em>Saved</em> }}`).
fn is_slot(comp: &Component, name: &str) -> bool {
    comp.slots.iter().any(|s| s == name) || (name == "children" && comp.children)
}

impl Resolver<'_, '_> {
    fn root(&self) -> &Path {
        self.index.root()
    }

    fn file(&self) -> &Path {
        &self.index.current.file
    }

    fn defined_in(&self, file: Option<&Path>) -> String {
        match file {
            Some(f) if stubs::is_stub(f) => stubs::origin(f).map_or(String::new(), |o| format!("\n\n{o}")),
            Some(f) => format!("\n\nDefined in `{}`", rel(self.root(), f)),
            None => String::new(),
        }
    }

    /// The location of a declaration. A PHP built-in symbol has none: its file is not on disk.
    fn location(&self, file: &Path, offset: usize) -> Option<Location> {
        (!stubs::is_stub(file)).then(|| Location { file: file.to_path_buf(), offset })
    }

    /// The declaration of a PHP built-in symbol, in its stub file. Other symbols have none.
    fn built_in(&self, file: &Path, offset: usize) -> Option<Location> {
        stubs::is_stub(file).then(|| Location { file: file.to_path_buf(), offset })
    }

    fn components(&self) -> &[FileComponent] {
        self.index.components()
    }

    fn run(&self) -> Option<Symbol> {
        let t = self.text.as_bytes();
        // A tag or an attribute name can have `-` (aria-label); a PHP or Twig name cannot
        // (`$a->b`, `i-1`).
        let extend = |f: fn(u8) -> bool| self.offset + t[self.offset..].iter().take_while(|&&c| f(c)).count();
        let start = self.offset - t[..self.offset].iter().rev().take_while(|&&c| is_word(c) || matches!(c, b'$' | b'\\' | b'-')).count();
        let mut end = extend(|c| is_word(c) || c == b'-');
        if start == end {
            return None;
        }

        let mut context = scan(&self.text[..end]).context?;
        // A PHP or a Twig name ends before a `-` (`i-1`). Scan again only when the end changes.
        if matches!(context, Context::Php { .. } | Context::Twig(_)) && extend(is_word) != end {
            end = extend(is_word);
            context = scan(&self.text[..end]).context?;
        }

        match context {
            Context::TagName { partial, start } => self.tag(&partial, start, end),
            Context::CloseTag { partial: Some(partial), start, .. } => self.tag(&partial, start, end),
            Context::Attr { tag, partial, .. } => self.attr(&tag, &partial, end),
            Context::AttrValue { attr: Some(attr), quote, .. } => self.attr_value(&attr, (start.max(quote + 1), end)),
            Context::Twig(ctx) => self.twig(&ctx, end),
            Context::Php { string: false, comment: false } => self.php(end),
            _ => None,
        }
    }

    /// `<Name`, `<Name.slot`, `</Name`, `<div`.
    fn tag(&self, name: &str, start: usize, end: usize) -> Option<Symbol> {
        if name.starts_with(|c: char| c.is_ascii_lowercase()) && !name.contains('.') {
            let (doc, _) = data::element(name)?;
            return Some(Symbol { built_in: None, role: Role::Html, calls: Vec::new(), range: (start, end), location: None, hover: Some(format!("{}\n\n{doc}", code("html", &format!("<{name}>")))) });
        }

        let dot = name.find('.');
        let comp_name = dot.map_or(name, |d| &name[..d]);
        let components = self.components();
        let comp = resolve_component(&self.index.current.parsed, components, comp_name)?;
        if let Some(dot) = dot.filter(|d| self.offset > start + d) {
            let slot = &name[dot + 1..];

            // The slot of the replacement gets the content, as a prop (see `attr()`).
            let target = match self.replacement(&components, comp) {
                Some(r) if !self.inside(r, &comp.fqn) && r.slots.iter().any(|s| s == slot) => r,
                _ => comp,
            };

            let replaces = if target.fqn != comp.fqn { format!(", the replacement of `{}`", comp.fqn) } else { String::new() };
            let location = self.prop_decl(target, slot).and_then(|offset| self.location(target.file.as_ref()?, offset));
            let hover = format!("{}\n\nSlot of `{}`{replaces}{}", code("php", &format!("?Html ${slot}")), target.fqn, self.defined_in(target.file.as_deref()));
            return Some(Symbol { built_in: None, role: Role::Prop, calls: Vec::new(), range: (start + dot + 1, end), location, hover: Some(hover) });
        }

        let range = (start, start + comp_name.len());

        // A tag of a replaced component renders the replacement, except in the replacement itself.
        let hover = match self.replacement(&components, comp) {
            Some(r) if !self.inside(r, &comp.fqn) => {
                let location = r.file.as_ref().zip(r.offset).and_then(|(f, o)| self.location(f, o));
                let hover = format!("{}\n\n---\n\nReplaces `{}`:\n\n{}", self.component_hover(r), comp.fqn, self.component_hover(comp));
                return Some(Symbol { built_in: None, role: Role::Component { builtin: r.file.is_none() }, calls: Vec::new(), range, location, hover: Some(hover) });
            }
            Some(r) => format!("{}\n\nReplaced by `{}` in the other tags", self.component_hover(comp), r.fqn),
            None => self.component_hover(comp),
        };

        let location = comp.file.as_ref().zip(comp.offset).and_then(|(f, o)| self.location(f, o));
        Some(Symbol { built_in: None, role: Role::Component { builtin: comp.file.is_none() }, calls: Vec::new(), range, location, hover: Some(hover) })
    }

    /// The replacement of a component, with the rules of the compiler (E017): one replacement, in
    /// the app, of a component that is not a built-in, a page, a replacement or itself.
    fn replacement<'c>(&self, components: &'c [FileComponent], original: &FileComponent) -> Option<&'c FileComponent> {
        if original.file.is_none() || original.page || original.replaces.is_some() {
            return None;
        }

        let found: Vec<&FileComponent> = components
            .iter()
            .filter(|c| c.replaces.as_deref() == Some(original.fqn.as_str()) && c.fqn != original.fqn && !c.page)
            .filter(|c| c.file.as_deref().is_some_and(|f| self.index.project.package_file(f).is_none()))
            .collect();

        match found[..] {
            [r] => Some(r),
            _ => None,
        }
    }

    /// Whether the cursor is in the markup of a replacement: in its declaration, or in a parent
    /// class or a trait of it, up to the original (as in the compiler).
    fn inside(&self, replacement: &FileComponent, original: &str) -> bool {
        if replacement.file.as_deref() == Some(self.file()) && replacement.span.is_some_and(|(start, end)| (start..end).contains(&self.offset)) {
            return true;
        }

        let here = self.index.current.parsed.classes.iter().find(|c| (c.start..c.end).contains(&self.offset));
        here.is_some_and(|c| self.index.inherits(&replacement.fqn, &c.fqn, original))
    }

    fn component_hover(&self, comp: &FileComponent) -> String {
        let mut lines = vec![code("php", &comp.signature)];
        if let Some(doc) = comp.doc {
            lines.extend([String::new(), doc.to_string()]);
        }

        if comp.page {
            let routes: Vec<_> = self.index.project.routes(self.file(), &self.index.current.parsed).into_iter().filter(|r| r.fqn == comp.fqn).collect();
            let list = routes.iter().map(|r| format!("`{}` (`{}`)", r.path, r.name)).collect::<Vec<_>>().join(", ");

            // An error page has no route.
            if !list.is_empty() || comp.error_pages.is_empty() {
                lines.extend([String::new(), if list.is_empty() { "Page".into() } else { format!("Page: {list}") }]);
            }
        }

        if !comp.error_pages.is_empty() {
            let list = comp.error_pages.iter().map(|a| if a.is_empty() { "all the statuses".to_string() } else { format!("`{a}`") }).collect::<Vec<_>>().join(", ");
            lines.extend([String::new(), format!("Error page: {list}")]);
        }

        if !comp.slots.is_empty() {
            lines.extend([String::new(), format!("Slots: {}", comp.slots.iter().map(|s| format!("`{s}`")).collect::<Vec<_>>().join(", "))]);
        }

        lines.join("\n") + &self.defined_in(comp.file.as_deref())
    }

    /// The offset of the parameter or the property of a prop (or a slot) of a component.
    fn prop_decl(&self, comp: &FileComponent, name: &str) -> Option<usize> {
        let source = self.index.source(comp.file.as_ref()?)?;
        match comp.kind {
            ComponentKind::Class => {
                let cls = source.parsed.classes.iter().find(|c| c.fqn == comp.fqn)?;
                cls.properties.iter().find(|p| p.name == name).map(|p| p.offset)
            }
            ComponentKind::Function => {
                let f = source.parsed.functions.iter().find(|f| f.fqn == comp.fqn)?;
                f.params.iter().find(|p| p.name == name).map(|p| p.offset)
            }
        }
    }

    /// An attribute name: a prop of a component, or an HTML attribute.
    fn attr(&self, tag: &str, name: &str, end: usize) -> Option<Symbol> {
        let range = (end - name.len(), end);
        if tag.trim_start_matches('\\').starts_with(|c: char| c.is_ascii_uppercase()) && !tag.contains('.') {
            let components = self.components();
            let original = resolve_component(&self.index.current.parsed, components, tag)?;
            // Not a prop: the component can give the attribute to an element (a rest prop).
            if !original.props.iter().any(|p| p.name == name) && !is_slot(original, name) {
                return self.controller_attr(name, range);
            }

            // The tag renders the replacement: its prop gets the value. A prop that the
            // replacement takes in its rest prop goes to the original.
            let comp = match self.replacement(&components, original) {
                Some(r) if !self.inside(r, &original.fqn) && (r.props.iter().any(|p| p.name == name) || is_slot(r, name)) => r,
                _ => original,
            };

            let replaces = if comp.fqn != original.fqn { format!(", the replacement of `{}`", original.fqn) } else { String::new() };

            // A named slot as a prop: `footer={{ <em>Saved</em> }}`.
            if is_slot(comp, name) {
                let location = self.prop_decl(comp, name).and_then(|o| self.location(comp.file.as_ref()?, o));
                let hover = format!("{}\n\nSlot of `{}`{replaces}{}", code("php", &format!("?Html ${name}")), comp.fqn, self.defined_in(comp.file.as_deref()));
                return Some(Symbol { built_in: None, role: Role::Prop, calls: Vec::new(), range, location, hover: Some(hover) });
            }

            let prop = comp.props.iter().find(|p| p.name == name)?;
            let location = self.prop_decl(comp, name).and_then(|o| self.location(comp.file.as_ref()?, o));
            let text = format!(
                "{}${}{}",
                if prop.ty.is_empty() { String::new() } else { format!("{} ", prop.ty) },
                prop.name,
                prop.default.as_ref().map_or(String::new(), |d| format!(" = {d}"))
            );
            let hover = format!(
                "{}\n\nProp of `{}`{replaces}{}{}",
                code("php", &text),
                comp.fqn,
                if prop.required { " (required)" } else { "" },
                self.defined_in(comp.file.as_deref())
            );
            return Some(Symbol { built_in: None, role: Role::Prop, calls: Vec::new(), range, location, hover: Some(hover) });
        }

        if name.len() > 2 && name.starts_with("on") && name.as_bytes()[2].is_ascii_uppercase() {
            return Some(Symbol { built_in: None, role: Role::Event, calls: Vec::new(), range, location: None, hover: Some(format!("{}\n\n{EVENT_DOC}", code("html", name))) });
        }

        if let Some(symbol) = self.controller_attr(name, range) {
            return Some(symbol);
        }

        let doc = data::global_attribute(name).map(str::to_string).or_else(|| match name {
            "className" => Some("Alias for class".into()),
            "htmlFor" => Some("Alias for for".into()),
            _ => data::attributes_for(tag).contains(&name).then(|| format!("<{tag}> attribute")),
        })?;

        Some(Symbol { built_in: None, role: Role::Html, calls: Vec::new(), range, location: None, hover: Some(format!("{}\n\n{doc}", code("html", name))) })
    }

    /// `data-controller`, or an attribute of a controller: a part or a value. The attribute of a
    /// value goes to the value in the controller file.
    fn controller_attr(&self, name: &str, range: (usize, usize)) -> Option<Symbol> {
        if name == "data-controller" {
            let doc = "The Stimulus controllers of the element: a list of names with spaces. The names of the built-in controllers of Phem start with `phem-`.";
            let hover = format!("{}\n\n{doc}", code("html", name));

            return Some(Symbol { built_in: None, role: Role::Html, calls: Vec::new(), range, location: None, hover: Some(hover) });
        }

        let all = self.index.project.stimulus.controllers();
        let (controller, part) = all.attribute(name)?;
        let location = match part {
            Part::Target => controller.location.clone(),
            Part::Value(value) => value.location.clone(),
        };
        let hover = controllers::hover(controller, Some(&part), None);

        Some(Symbol { built_in: None, role: Role::Html, calls: Vec::new(), range, location, hover: Some(hover) })
    }

    /// A word of a quoted attribute value: the name of a controller in `data-controller`, or the
    /// name of a part in a `-target` attribute. It goes to the controller file.
    fn attr_value(&self, attr: &str, range: (usize, usize)) -> Option<Symbol> {
        let word = self.text.get(range.0..range.1)?;
        let all = self.index.project.stimulus.controllers();
        let (hover, location) = if attr == "data-controller" {
            let controller = all.find(word)?;

            (controllers::hover(controller, None, None), controller.location.clone())
        } else {
            let (controller, Part::Target) = all.attribute(attr)? else { return None };
            let target = controller.target(word)?;

            (controllers::hover(controller, Some(&Part::Target), Some(&target.name)), target.location.clone())
        };

        Some(Symbol { built_in: None, role: Role::Html, calls: Vec::new(), range, location, hover: Some(hover) })
    }

    /// A Twig filter, function or test: `head` is the Twig code of the hover. An item goes to its
    /// declaration: the method of an attribute, or the name in `new TwigFilter('money', ...)`.
    fn twig_callable_result(&self, f: &TwigCallable, head: &str, range: (usize, usize)) -> Symbol {
        let mut hover = code("twig", head);
        if !f.doc.is_empty() {
            hover += &format!("\n\n{}", f.doc);
        }

        if let Some(method) = &f.method {
            hover += &format!("\n\n`{method}()`");
        }

        let file = f.location.as_ref().map(|(file, _)| file.as_path());
        hover += &self.defined_in(file);

        let location = f.location.as_ref().and_then(|(file, offset)| self.location(file, *offset));

        Symbol { built_in: None, role: Role::TwigCallable { builtin: f.builtin }, calls: Callable::parse(&f.signature, &f.doc).into_iter().collect(), range, location, hover: Some(hover) }
    }

    /// A route of the router cache: the hover shows its path and its controller. The route comes
    /// from a route file or a bundle, so the hover shows no attribute. A controller of the app
    /// (`Class::method`, or an invokable class) and a page go to their declaration.
    fn cached_route(&self, route: &Route, range: (usize, usize)) -> Symbol {
        let target = self.cached_route_target(&route.fqn);

        let mut hover = code("text", &route.path);
        match &target {
            Some(CachedTarget::Method(class, method, _)) => hover += &format!("\n\nThe route of `{class}::{method}()`"),
            Some(CachedTarget::Page(..)) | None if !route.fqn.is_empty() => hover += &format!("\n\nThe route of `{}`", route.fqn),
            _ => {}
        }

        hover += &format!("\n\nFrom the router cache `{}`", rel(self.root(), &route.file));

        let location = match target {
            Some(CachedTarget::Method(_, _, location) | CachedTarget::Page(location)) => Some(location),
            None => None,
        };

        Symbol { built_in: None, role: Role::Route, calls: Vec::new(), range, location, hover: Some(hover) }
    }

    /// The controller of a cached route: a method of a class of the app (`Class::method`, or
    /// `__invoke()` of an invokable class), or a page. A service controller
    /// (`web_profiler.controller.profiler::homeAction`) and a class outside the app have none.
    fn cached_route_target(&self, fqn: &str) -> Option<CachedTarget> {
        if is_class_method(fqn) {
            let (class, method) = fqn.split_once("::")?;

            return self.app_method(class, method);
        }

        if fqn.is_empty() || fqn.contains(['.', ':']) {
            return None;
        }

        if let Some(file) = self.index.project.file_of(SymbolKind::Class, fqn).filter(|f| f.extension().is_some_and(|e| e == "phem")) {
            let source = self.index.source(&file)?;
            let offset = source.parsed.classes.iter().find(|c| c.fqn.eq_ignore_ascii_case(fqn)).map(|c| c.offset)?;

            return self.location(&file, offset).map(CachedTarget::Page);
        }

        self.app_method(fqn, "__invoke")
    }

    /// A method of a class of the app: a `.php` file of the `autoload` PSR-4 directories.
    fn app_method(&self, class: &str, method: &str) -> Option<CachedTarget> {
        let member = self.index.member(class, method, Some(MemberKind::Method))?;
        if !self.index.project.app.contains(&member.file) {
            return None;
        }

        let location = self.location(&member.file, member.offset)?;

        Some(CachedTarget::Method(class.to_string(), method.to_string(), location))
    }

    /// `asset('images/logo.svg')`: the file of the path. An image shows in the hover.
    fn asset(&self, quote: usize, end: usize) -> Option<Symbol> {
        let t = self.text;
        let q = t.as_bytes()[quote] as char;
        let close = t[quote + 1..].find(q).map_or(end, |i| quote + 1 + i);
        let path = &t[quote + 1..close];
        let file = self.index.project.assets.mapping().file(path)?;

        let mut hover = format!("{}\n\n`{}`", code("text", path), rel(self.root(), &file));
        if is_image(path) {
            if let Ok(url) = lsp_types::Url::from_file_path(&file) {
                hover += &format!("\n\n![{path}]({url})");
            }
        }

        Some(Symbol { built_in: None, role: Role::Asset, calls: Vec::new(), range: (quote + 1, close), location: Some(Location { file, offset: 0 }), hover: Some(hover) })
    }

    /// The global constant of a `constant('App\\Ui\\LIMIT')` call: the string is its fully
    /// qualified name, with the Twig escape of `\`. The range is the string body. A class constant
    /// (`constant('App\\Ui\\Card::SIZE')`) and a call with an object (`constant('SIZE', card)`)
    /// are not global constants. A single `\` is not a name: Twig removes it
    /// (`'App\Ui\LIMIT'` is `AppUiLIMIT`).
    fn twig_constant(&self, quote: usize, end: usize) -> Option<Symbol> {
        let t = self.text;
        let q = t.as_bytes()[quote] as char;
        let close = t[quote + 1..].find(q).map_or(end, |i| quote + 1 + i);
        let body = &t[quote + 1..close];
        let escaped = body.bytes().all(|c| is_word(c) || c == b'\\') && !body.replace("\\\\", "").contains('\\');
        let is_name = !body.is_empty() && escaped;
        if !is_name || !t[close..].get(1..).is_some_and(|rest| rest.trim_start().starts_with(')')) {
            return None;
        }

        let fqn = body.replace("\\\\", "\\");

        self.constant_result(&format!("\\{}", fqn.trim_start_matches('\\')), (quote + 1, close))
    }

    fn twig(&self, ctx: &TwigContext, end: usize) -> Option<Symbol> {
        let t = self.text;
        if let Some(quote) = ctx.quote {
            if is_asset_call(&t[ctx.start..quote]) {
                return self.asset(quote, end);
            }

            if is_constant_call(&t[ctx.start..quote]) {
                return self.twig_constant(quote, end);
            }

            // path('route_name')
            if !ROUTE_CALL.is_match(&t[ctx.start..quote]) {
                return None;
            }

            let q = t.as_bytes()[quote] as char;
            let close = t[quote + 1..].find(q).map_or(end, |i| quote + 1 + i);
            let name = &t[quote + 1..close];
            let route = self.index.project.routes(self.file(), &self.index.current.parsed).into_iter().find(|r| r.name == name)?;
            let range = (quote + 1, quote + 1 + name.len());
            let (attr, target) = match route.kind {
                RouteKind::Page => ("Page", route.fqn.clone()),
                RouteKind::Controller => ("Route", format!("{}()", route.fqn)),
                RouteKind::Cached => return Some(self.cached_route(&route, range)),
            };

            let hover = format!("{}\n\nThe route of `{target}`{}", code("php", &format!("#[{attr}('{}')]", route.path)), self.defined_in(Some(&route.file)));
            return Some(Symbol { built_in: None, role: Role::Route, calls: Vec::new(), range, location: self.location(&route.file, route.offset), hover: Some(hover) });
        }

        let expr = &t[ctx.start..end];
        let word = WORD_END.find(expr)?.as_str();
        let range = (end - word.len(), end);
        let head = &expr[..expr.len() - word.len()];

        if ctx.open == "{%" && TAG_HEAD.is_match(head) {
            let tag = data::tag(word);
            // Each end tag is `end` and the name of the tag that it closes.
            let opener = word.strip_prefix("end").filter(|o| tag.is_none() && !o.is_empty() && o.as_bytes()[0].is_ascii_alphanumeric());
            let doc = match (tag, opener) {
                (Some(t), _) => t.2.to_string(),
                (None, Some(o)) => format!("The end of the {{% {o} %}} block"),
                _ => return None,
            };

            return Some(Symbol { built_in: None, role: Role::TwigTag, calls: Vec::new(), range, location: None, hover: Some(format!("{}\n\n{doc}", code("twig", &format!("{{% {word} %}}")))) });
        }

        if FILTER_HEAD.is_match(head) {
            let f = self.index.project.twig_callable(TwigKind::Filter, word)?;
            return Some(self.twig_callable_result(&f, &format!("|{}", f.signature), range));
        }

        if TEST_HEAD.is_match(head) {
            let test = self.index.project.twig_callable(TwigKind::Test, word)?;
            return Some(self.twig_callable_result(&test, &format!("is {word}"), range));
        }

        let env = TwigEnv::new(self.index, ctx.literal, ctx.start - 2);
        if let Some(m) = CHAIN_HEAD.captures(head).filter(|_| !RANGE_HEAD.is_match(head)) {
            // `OrderStatus.Cancelled` and `OrderStatus.cases()`.
            if let Some(MarkupClass::Class(fqn, found)) = markup_class(self.index, &env, &m[1]) {
                if word == "cases" && found.class().kind == "enum" {
                    let hover = format!("{}\n\nThe cases of `{fqn}`, in order.", code("php", &format!("{fqn}::cases(): array")));
                    return Some(Symbol { built_in: None, role: Role::Method, calls: Vec::new(), range, location: None, hover: Some(hover) });
                }

                return Some(self.member_result(&self.index.member(&fqn, word, Some(MemberKind::Constant))?, range));
            }

            let ty = env.type_of(&m[1])?;
            let attr = env.attribute(&ty, word)?;
            if attr.kind == AttrKind::Key {
                let key = attr.key?;
                let hover = format!("{}\n\n{}", code("twig", word), key.doc.unwrap_or("Array key"));
                return Some(Symbol { built_in: None, role: Role::Key, calls: Vec::new(), range, location: key.offset.and_then(|o| self.location(self.file(), o)), hover: Some(hover) });
            }

            return Some(self.member_result(&attr.member?, range));
        }

        let call = t[end..].trim_start().starts_with('(');
        let v = env.variable(word);

        // A class name: `OrderStatus.Cancelled`, `path(ProductPage)`.
        if let (false, Some(class)) = (call, markup_class(self.index, &env, word)) {
            return match class {
                MarkupClass::Class(fqn, _) => self.class_result(&fqn, range),
                MarkupClass::Function(found) => Some(self.function_result(&found, range)),
            };
        }
        if call && v.is_none() {
            if let Some(f) = self.index.project.twig_callable(TwigKind::Function, word) {
                return Some(self.twig_callable_result(&f, &f.signature, range));
            }
        }

        let Some(v) = v else {
            let f = self.index.project.twig_callable(TwigKind::Function, word)?;
            return Some(self.twig_callable_result(&f, &f.signature, range));
        };

        if let Some(m) = &v.member {
            return Some(self.member_result(m, range));
        }

        let (kind, role) = match &v.kind {
            VarSource::Twig(d) => (d.to_string(), Role::Variable),
            VarSource::Param => ("Parameter".into(), Role::Parameter),
            VarSource::Local => ("Local variable".into(), Role::Variable),
            VarSource::Property => ("property".into(), Role::Property),
            VarSource::Method => ("method".into(), Role::Method),
        };

        let ty = if v.type_text.is_empty() { String::new() } else { format!("{} ", v.type_text) };
        Some(Symbol { built_in: None, role, calls: Vec::new(), range, location: v.offset.and_then(|o| self.location(&v.file, o)), hover: Some(format!("{}\n\n{kind}", code("php", &format!("{ty}${}", v.name)))) })
    }

    fn member_result(&self, m: &Member, range: (usize, usize)) -> Symbol {
        let doc = if m.doc.is_empty() { String::new() } else { format!("\n\n{}", m.doc) };
        let hover = format!("{}{doc}\n\n`{}`{}", code("php", m.signature.trim()), m.owner, self.defined_in(Some(&m.file)));
        let call = (m.kind == MemberKind::Method).then(|| Callable::method(&m.name, m));
        let role = match m.kind {
            MemberKind::Method => Role::Method,
            MemberKind::Property => Role::Property,
            MemberKind::Constant if m.enum_case => Role::EnumCase,
            MemberKind::Constant => Role::Constant,
        };

        Symbol { built_in: self.built_in(&m.file, m.offset), role, calls: call.into_iter().collect(), range, location: self.location(&m.file, m.offset), hover: Some(hover) }
    }

    fn class_result(&self, fqn: &str, range: (usize, usize)) -> Option<Symbol> {
        let found = self.index.find(SymbolKind::Class, fqn)?;
        let cls = found.class();
        let mut sig = format!("{} {}", cls.kind, cls.fqn);
        if !cls.extends.is_empty() {
            sig += &format!(" extends {}", cls.extends.join(", "));
        }

        if !cls.implements.is_empty() {
            sig += &format!(" implements {}", cls.implements.join(", "));
        }

        let summary = doc_tags(&cls.doc).summary;
        let summary = if summary.is_empty() { String::new() } else { format!("\n\n{summary}") };
        let hover = format!("{}{summary}{}", code("php", &sig), self.defined_in(Some(&found.source.file)));
        Some(Symbol { built_in: self.built_in(&found.source.file, cls.offset), role: Role::Class { enumeration: cls.kind == "enum" }, calls: Vec::new(), range, location: self.location(&found.source.file, cls.offset), hover: Some(hover) })
    }

    /// A global constant: an imported constant (`use const`), else of the namespace of the file,
    /// else of the global namespace, as in PHP.
    fn constant_result(&self, name: &str, range: (usize, usize)) -> Option<Symbol> {
        let current = &self.index.current;
        let mut candidates = Vec::new();
        match name.strip_prefix('\\') {
            Some(fqn) => candidates.push(fqn.to_string()),
            None if name.contains('\\') => candidates.extend(resolve_name(&current.parsed, name)),
            None => {
                // The names of the constants have case.
                candidates.extend(imports_of(&current.parsed, UseKind::Const).filter(|i| i.alias == name).map(|i| i.fqn.clone()));
                if !current.parsed.namespace.is_empty() {
                    candidates.push(join_name(&current.parsed.namespace, name));
                }

                candidates.push(name.to_string());
            }
        }

        // The current file, the project and `vendor/`, then PHP.
        let file_of = |fqn: &str| {
            if current.parsed.constants.iter().any(|c| c.fqn == fqn) {
                return Some(current.file.clone());
            }

            self.index.project.file_of(SymbolKind::Const, fqn).or_else(|| stubs::file_of(SymbolKind::Const, fqn))
        };

        let (fqn, file) = candidates.into_iter().find_map(|fqn| file_of(&fqn).map(|file| (fqn, file)))?;
        let offset = self.index.source(&file).and_then(|s| s.parsed.constants.iter().find(|c| c.fqn == fqn).map(|c| c.offset));
        let hover = format!("{}{}", code("php", &format!("const {fqn}")), self.defined_in(Some(&file)));

        Some(Symbol {
            built_in: offset.and_then(|o| self.built_in(&file, o)),
            role: Role::Constant,
            calls: Vec::new(),
            range,
            location: offset.and_then(|o| self.location(&file, o)),
            hover: Some(hover),
        })
    }

    fn function_result(&self, found: &Found, range: (usize, usize)) -> Symbol {
        let f = found.function();

        // Each declaration of the function in its file: a PHP built-in function can have overloads.
        let mut lines = Vec::new();
        let mut calls = Vec::new();
        for d in found.source.parsed.functions.iter().filter(|d| d.fqn.eq_ignore_ascii_case(&f.fqn)) {
            let tags = doc_tags(&d.doc);
            let ret = if tags.ret.is_empty() { &d.return_type } else { &tags.ret };
            let ret = if ret.is_empty() { String::new() } else { format!(": {ret}") };
            let params: Vec<String> = d.params.iter().map(param_text).collect();
            lines.push(format!("function {}({}){ret}", d.fqn, params.join(", ")));
            calls.push(Callable::new(&d.name, &params, &ret, &tags.summary));
        }

        let summary = doc_tags(&f.doc).summary;
        let summary = if summary.is_empty() { String::new() } else { format!("\n\n{summary}") };
        let hover = format!("{}{summary}{}", code("php", &lines.join("\n")), self.defined_in(Some(&found.source.file)));

        Symbol { built_in: self.built_in(&found.source.file, f.offset), role: Role::Function, calls, range, location: self.location(&found.source.file, f.offset), hover: Some(hover) }
    }

    fn php(&self, end: usize) -> Option<Symbol> {
        let masked = self.index.current.code();
        let start = end - masked[..end].iter().rev().take_while(|&&c| is_word(c) || c == b'\\').count();
        let is_var = start > 0 && masked[start - 1] == b'$';
        let name = &self.text[start..end];
        if name.is_empty() {
            return None;
        }

        let range = (if is_var { start - 1 } else { start }, end);
        let scope = Scope::at(self.index, start);
        let before = trim_end(&masked[..range.0]);
        let call = masked[end..].iter().find(|c| !c.is_ascii_whitespace()) == Some(&b'(');

        // $a->b, $a?->b, A::b, A::$b
        if before.ends_with(b"->") || before.ends_with(b"::") {
            let op_len = if before.ends_with(b"?->") { 3 } else { 2 };
            let op_start = before.len() - op_len;
            let is_static = before.ends_with(b"::");
            let expr_start = chain_start(masked, op_start);
            let expr = String::from_utf8_lossy(&masked[expr_start..op_start]).trim().to_string();
            if is_static && name.eq_ignore_ascii_case("class") {
                return None;
            }

            let simple = expr.trim_start_matches('\\').starts_with(|c: char| c.is_ascii_alphabetic() || c == '_')
                && expr.chars().all(|c| c.is_ascii_alphanumeric() || c == '_' || c == '\\');
            let ty = if simple { scope.class_type(&expr) } else { scope.type_of_range(expr_start, op_start) };
            let fqn = ty?.fqn?;
            let kind = if is_var {
                MemberKind::Property
            } else if call {
                MemberKind::Method
            } else if is_static {
                MemberKind::Constant
            } else {
                MemberKind::Property
            };

            let m = self.index.member(&fqn, name, Some(kind))?;
            return Some(self.member_result(&m, range));
        }

        if is_var {
            if name == "this" {
                let cls = scope.self_.clone()?;
                return self.class_result(&cls, range);
            }

            let v = scope.var(name)?;
            let ty = if v.type_text.is_empty() { String::new() } else { format!("{} ", v.type_text) };
            let (kind, role) = if v.kind == crate::scope::VarKind::Param { ("Parameter", Role::Parameter) } else { ("Local variable", Role::Variable) };
            return Some(Symbol { built_in: None, role, calls: Vec::new(), range, location: self.location(self.file(), v.offset), hover: Some(format!("{}\n\n{kind}", code("php", &format!("{ty}${}", v.name)))) });
        }

        // A name in a use statement: use Foo\Bar; use function Foo\bar;
        let stmt = self.index.current.parsed.uses.iter().find(|u| u.start <= start && u.end >= end);
        if let Some(stmt) = stmt {
            // The name, or its last parts (an item of a group), at a namespace boundary: `Card` is
            // not `BigCard`.
            let bare = name.trim_start_matches('\\');
            let item = stmt.items.iter().find(|i| i.fqn == bare || i.fqn.ends_with(&format!("\\{bare}")) || i.alias == name)?;
            if item.kind == UseKind::Function {
                let found = self.index.find(SymbolKind::Function, &item.fqn)?;
                return Some(self.function_result(&found, range));
            }

            if item.kind == UseKind::Const {
                return self.constant_result(&format!("\\{}", item.fqn), range);
            }

            return self.class_result(&item.fqn, range);
        }

        if ["function", "class", "interface", "trait", "enum", "const", "namespace"].iter().any(|w| ends_with_word(before, w.as_bytes())) {
            return None;
        }

        // The label of a named argument (`currency: Currency::Eur`) and the name of an enum case
        // (`case Card;`) are not the names of a class. `Card::` after `case` is a class.
        let mut after = masked[end..].iter().filter(|c| !c.is_ascii_whitespace());
        let (next, then) = (after.next(), after.next());
        let scoped = next == Some(&b':') && then == Some(&b':');
        let label = next == Some(&b':') && !scoped && (before.ends_with(b"(") || before.ends_with(b","));
        if label || (ends_with_word(before, b"case") && !scoped) {
            return None;
        }

        if call && !ends_with_word(before, b"new") {
            let found = scope.find_function(name)?;
            return Some(self.function_result(&found, range));
        }

        if name.eq_ignore_ascii_case("self") || name.eq_ignore_ascii_case("static") {
            let cls = scope.self_.clone()?;
            return self.class_result(&cls, range);
        }

        if name.eq_ignore_ascii_case("parent") {
            let parent = scope.parent.clone()?;
            return self.class_result(&parent, range);
        }

        let fqn = resolve_name(&self.index.current.parsed, name)?;
        let Some(mut symbol) = self.class_result(&fqn, range) else {
            return if call { None } else { self.constant_result(name, range) };
        };

        // `new Scientist(`: the constructor.
        if call && ends_with_word(before, b"new") {
            let short = fqn.rsplit('\\').next().unwrap_or(&fqn);
            symbol.calls = vec![self.index.member(&fqn, "__construct", Some(MemberKind::Method)).map_or_else(|| Callable::new(short, &[], "", ""), |m| Callable::method(short, &m))];
        }

        Some(symbol)
    }
}
