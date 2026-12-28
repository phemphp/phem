//! A structural scan of PHP tokens: namespace, imports, functions, classes, and the
//! function that contains each markup literal. It is not a PHP parser; it reads only the
//! declarations that the compiler needs.

use crate::{Kind, ATTR_ASYNC, ATTR_BROADCAST, ATTR_CACHE, ATTR_BROADCAST_KEY, ATTR_COMPONENT, ATTR_CONTEXT, ATTR_ERROR_PAGE, ATTR_HEADER, ATTR_ID, ATTR_ON, ATTR_PAGE, ATTR_PATH, ATTR_PROP, ATTR_PROVIDE, ATTR_ROUTE, ATTR_STATE, ATTR_STREAMED, ATTR_SYMFONY_CACHE, ATTR_VALIDATED};
use phemc_syntax::php::{Lexed, TokKind, Token};
use phemc_syntax::Span;
use std::collections::HashMap;

#[derive(Clone, Debug, Default)]
pub struct FileInfo {
    /// The key of the file in the build, with `/` separators (see `phemc_codegen::SourceInput`).
    pub rel: String,
    /// The path of the file from the project root, for the messages. Empty when it is the key.
    pub path: String,
    pub namespace: String,
    /// Class imports: lowercase alias → FQCN.
    pub class_uses: HashMap<String, String>,
    /// Function imports: lowercase alias → FQN.
    pub function_uses: HashMap<String, String>,
    pub functions: Vec<Func>,
    pub classes: Vec<Class>,
    /// The enums: a prop of a backed enum type takes the value of a case, and the markup reads
    /// the cases (`OrderStatus.Cancelled`).
    pub enums: Vec<EnumDecl>,
    /// The declarations marked with `#[Page]` or `#[Route]`: the pages.
    pub routes: Vec<RouteDecl>,
    /// The declarations marked with `#[ErrorPage]`: the pages of the HTTP errors. Only a function
    /// is one; the compiler reports a class.
    pub error_pages: Vec<ErrorPageDecl>,
    /// The declarations with `#[Broadcast]` that are not pages or components (the compiler
    /// reports them).
    pub broadcasts: Vec<(String, Span)>,
    /// The pages with the `#[Cache]` of Symfony for a shared cache (`public: true`, `smaxage`,
    /// `target`): the FQN of the page and the span of the attribute name (the compiler reports
    /// them).
    pub shared_caches: Vec<(String, Span)>,
    /// The pages with the `#[Cache]` of Phem and the `#[Cache]` of Symfony: the FQN of the page and
    /// the span of the name of the attribute of Symfony (the compiler reports them).
    pub mixed_caches: Vec<(String, Span)>,
    /// `export default` keywords (not PHP; the compiler reports them).
    pub export_defaults: Vec<Span>,
    /// Attributes with a known short name (`Page`, `Route`, `Component`, `State`, `Prop`, `Path`,
    /// `Context`, `Provide`) that resolve to another class.
    pub foreign_attrs: Vec<ForeignAttr>,
    /// For each markup literal (by index), the function or method that contains it.
    pub markup_scopes: Vec<MarkupScope>,
    /// For each markup literal (by index), whether it is the value of a `return` statement:
    /// `return <div />;` or `return (<div />);`.
    pub returned_markups: Vec<bool>,
    /// The `use` statements of the file, in source order.
    pub imports: Vec<UseDecl>,
}

impl FileInfo {
    /// A class name as PHP resolves it: a fully qualified name (`\A\B`), an imported first
    /// segment (`use App\Ui;` → `Ui\Card`), or a name in the namespace.
    pub fn resolve_class(&self, name: &str) -> String {
        if let Some(rest) = name.strip_prefix('\\') {
            return rest.to_string();
        }

        let (first, tail) = name.split_once('\\').map_or((name, None), |(a, b)| (a, Some(b)));
        if let Some(fqn) = self.class_uses.get(&first.to_ascii_lowercase()) {
            return match tail {
                Some(t) => format!("{fqn}\\{t}"),
                None => fqn.clone(),
            };
        }

        qualify(&self.namespace, name)
    }

    /// The FQN of a component tag: a function imported with `use function`, or a class name.
    pub fn resolve_component(&self, name: &str) -> String {
        if !name.contains('\\') {
            if let Some(f) = self.function_uses.get(&name.to_ascii_lowercase()) {
                return f.clone();
            }
        }

        self.resolve_class(name)
    }

    /// The class of a type with one class, nullable or not, resolved: `?Variant` →
    /// `App\Variant`. None for a built-in type, a union or an intersection.
    pub fn class_type(&self, ty: &str) -> Option<String> {
        let mut parts = ty.trim().trim_start_matches('?').split('|').map(str::trim).filter(|t| !t.eq_ignore_ascii_case("null"));
        let t = parts.next()?;
        if parts.next().is_some() || t.is_empty() || t.contains(['&', '(']) || crate::is_builtin_type(t) {
            return None;
        }

        Some(self.resolve_class(t))
    }

    /// Whether a component tag is `<Dynamic>`, `<Head>` or `<Image>`: phemc compiles it in the template of
    /// its parent, so its children are in the markup of its parent, not in a slot.
    pub fn is_inline(&self, name: &str) -> bool {
        crate::is_inline(&self.resolve_component(name))
    }
}

/// An attribute with the short name of a Phem attribute that resolves to another class (usually
/// a missing `use ...;`).
#[derive(Clone, Debug)]
pub struct ForeignAttr {
    /// The short name: `Component`.
    pub short: String,
    /// The Phem attribute with this short name: `Phem\Attribute\Component`.
    pub expected: &'static str,
    /// The class that the name resolves to.
    pub resolved: String,
    pub span: Span,
    /// The source has the short name (`#[Component]`, not `#[\App\Component]`): an import of
    /// the expected attribute solves it.
    pub written_short: bool,
}

#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum MarkupScope {
    TopLevel,
    Function(usize),
    /// (class index, method index)
    Method(usize, usize),
}

/// A declaration marked with `#[ErrorPage]`: the page of an HTTP error. It has no route.
#[derive(Clone, Debug)]
pub struct ErrorPageDecl {
    pub fqn: String,
    /// The attribute name.
    pub span: Span,
    /// False for a class: an error page has no state, so it is a function.
    pub is_function: bool,
}

/// A declaration marked with the `#[Page]` or the Symfony `#[Route]` attribute: a page.
#[derive(Clone, Debug)]
pub struct RouteDecl {
    pub fqn: String,
    /// The short name of the attribute: `Page` or `Route`.
    pub attr: &'static str,
    /// The attribute name.
    pub span: Span,
    /// False for a class without `#[Component]`, or a function with `#[Route]`: a page is a
    /// component (`#[Page]` makes it one).
    pub is_component: bool,
    /// A function page: its parameters get the route values, the request and the services.
    pub is_function: bool,
}

#[derive(Clone, Debug)]
pub struct Func {
    pub name: String,
    pub fqn: String,
    pub name_span: Span,
    /// From the `function` keyword to the closing brace.
    pub span: Span,
    /// The body, without the braces.
    pub body: Span,
    pub params: Vec<Param>,
    /// A function with `#[Component]`: a function or a template component.
    pub component_kind: Option<Kind>,
    /// For a template component, the index of its markup literal.
    pub template_markup: Option<usize>,
    /// A `private` method: a child class cannot call it, but a class that uses its trait can.
    pub is_private: bool,
    /// The span of a `#[Broadcast]` attribute on the function or the method.
    pub broadcast_attr: Option<Span>,
    /// `#[Broadcast(handlers: false)]` on the function or the method: only a class component
    /// takes this argument (see `Phem\Attribute\Broadcast`).
    pub receive_only: bool,
    /// The span of a `#[Validated]` attribute on the method.
    pub validated_attr: Option<Span>,
    /// The `#[Async]` attribute of the function or the method.
    pub async_attr: Option<AsyncAttr>,
    /// `#[Component(replaces: ...)]` on a function component.
    pub replaces: Option<Replaces>,
    /// `#[Component(persistent: true)]` on a function component: it needs a fiber, so it is
    /// never a template component.
    pub persistent: bool,
}

/// `#[Async]` on a handler, with what makes it wrong (see `async_handlers.rs`).
#[derive(Clone, Copy, Debug)]
pub struct AsyncAttr {
    pub span: Span,
    /// The attribute that an async handler cannot have too (`On`).
    pub conflict: Option<&'static str>,
    pub is_static: bool,
}

/// The `replaces` argument of `#[Component(replaces: Button::class)]`: the component replaces
/// another component in all the tags of the project.
#[derive(Clone, Debug)]
pub struct Replaces {
    /// The FQCN of the replaced component. It is empty when the compiler cannot read the value:
    /// the value must be `Name::class` or a string.
    pub fqcn: String,
    /// The value of the argument.
    pub span: Span,
}

/// An enum: `enum Variant: string { case Outline = 'outline'; }`, or a pure enum.
#[derive(Clone, Debug)]
pub struct EnumDecl {
    pub fqn: String,
    pub name_span: Span,
    /// The names of the cases (`Outline`).
    pub cases: Vec<String>,
    /// The names of the constants (`const DEFAULT = self::Outline;`).
    pub constants: Vec<String>,
    /// The enum implements an interface or uses a trait: it can have constants that the
    /// compiler does not see.
    pub open: bool,
    /// The values of the cases of a backed enum, as strings (`'outline'`, `3`). None for a pure
    /// enum, and when the value of a case is not a literal (a constant expression): the compiler
    /// cannot check the values.
    pub values: Option<Vec<String>>,
}

#[derive(Clone, Debug)]
pub struct Param {
    pub name: String,
    pub ty: String,
    pub default: Option<String>,
    pub variadic: bool,
    pub promoted: bool,
    pub promoted_public: bool,
    pub promoted_private: bool,
    /// The attribute names of the parameter, as written.
    pub attrs: Vec<(String, Span)>,
    /// `#[Context]` on a parameter of a function component: a context, not a prop.
    pub is_context: bool,
    /// `#[Id]` on a parameter of a function component: the stable id of the instance, not a prop.
    pub is_id: bool,
    /// The class of the type, resolved in the file of the declaration (see
    /// `FileInfo::class_type()`). Only for the parameters of a function.
    pub class_ty: Option<String>,
    /// The variable name.
    pub span: Span,
}

#[derive(Clone, Debug)]
pub struct Class {
    pub name: String,
    pub fqn: String,
    pub name_span: Span,
    pub span: Span,
    pub is_component: bool,
    /// `#[Component]` or `#[Page]` on an `abstract` class (E045): the class is not a component.
    pub abstract_component: bool,
    /// A `trait`: its members go into the classes that use it.
    pub is_trait: bool,
    /// The parent class (`extends`), resolved.
    pub parent: Option<String>,
    /// The traits that the class uses, resolved.
    pub traits: Vec<String>,
    pub props: Vec<Prop>,
    pub methods: Vec<Func>,
    /// The properties from the parent classes and the traits in the sources that the class can
    /// read (see `resolve_inheritance()`).
    pub inherited_props: Vec<Prop>,
    /// The method names from the parent classes and the traits in the sources.
    pub inherited_methods: Vec<String>,
    /// A parent class or a trait is not in the sources (a `.php` file, a library), so the class
    /// can have more members than the compiler sees.
    pub open: bool,
    /// A parent class is not in the sources, so the class can get `#[Provide]` from it. A trait
    /// cannot: PHP does not give its attributes to the class.
    pub parent_open: bool,
    /// The interfaces that the class implements, resolved.
    pub interfaces: Vec<String>,
    /// `#[Provide]` on the class: the component provides itself as a context.
    pub provides_self: bool,
    /// A parent class in the sources has `#[Provide]`: the component provides itself too (see
    /// `resolve_inheritance()`).
    pub inherited_provide: bool,
    /// `#[Broadcast]` on the class.
    pub has_broadcast: bool,
    /// The span of `#[Broadcast(handlers: false)]` on the class: the component gets the streams,
    /// and its handlers do not refresh it.
    pub receive_only: Option<Span>,
    /// `#[Page]` on the class: a page, not a component that other pages render.
    pub is_page: bool,
    /// A parent class or a trait in the sources has a method with `#[Broadcast]` (see
    /// `resolve_inheritance()`).
    pub inherited_broadcast: bool,
    /// The methods with `#[Validated]` of the parent classes and the traits that the class does
    /// not override.
    pub inherited_validated: Vec<String>,
    /// `#[Component(replaces: ...)]` on the class.
    pub replaces: Option<Replaces>,
}

impl Class {
    /// The properties of the class, then the inherited ones.
    pub fn all_props(&self) -> impl Iterator<Item = &Prop> {
        self.props.iter().chain(&self.inherited_props)
    }

    pub fn has_method(&self, name: &str) -> bool {
        self.methods.iter().any(|m| m.name.eq_ignore_ascii_case(name)) || self.inherited_methods.iter().any(|m| m.eq_ignore_ascii_case(name))
    }
}

#[derive(Clone, Debug)]
pub struct Prop {
    pub name: String,
    pub ty: String,
    pub is_public: bool,
    /// `private`: a child class cannot read it, but a class that uses its trait can.
    pub is_private: bool,
    pub is_readonly: bool,
    pub is_static: bool,
    pub is_state: bool,
    /// The attribute that marks the property as a prop: `Prop`, or `Path` or `Header` on a page.
    pub prop_attr: Option<&'static str>,
    /// `#[Prop(rest: true)]`: the prop gets the props that no other prop takes.
    pub is_rest: bool,
    /// A promoted constructor parameter: a service that the container injects, not a prop.
    pub is_promoted: bool,
    /// The default value, as written (`null`, `'primary'`), or `None`.
    pub default: Option<String>,
    /// `#[Context]`: the property gets the context of its type.
    pub is_context: bool,
    /// `#[Provide]`: the property is a context for the components below.
    pub is_provide: bool,
    /// The span of a `#[BroadcastKey]`: the prop identifies an instance of the component.
    pub broadcast_key: Option<Span>,
    /// The class of the type, resolved in the file of the declaration (see
    /// `FileInfo::class_type()`): a child class in another file keeps it.
    pub class_ty: Option<String>,
    pub span: Span,
}

impl Prop {
    /// A `#[Prop]` (or `#[Path]`, `#[Header]`) property that is public, not static, not promoted, and not
    /// `#[State]`: a prop of the class component.
    pub fn is_prop(&self) -> bool {
        self.prop_attr.is_some() && self.is_public && !self.is_static && !self.is_state && !self.is_promoted
    }
}

/// Significant tokens (no whitespace or comments), with the helpers of the scanners.
pub struct Toks<'a> {
    pub src: &'a str,
    pub t: Vec<Token>,
}

impl<'a> Toks<'a> {
    /// The significant tokens of `tokens`.
    pub fn new(src: &'a str, tokens: impl IntoIterator<Item = Token>) -> Self {
        Toks { src, t: tokens.into_iter().filter(|t| !t.is_trivia()).collect() }
    }

    pub fn text(&self, i: usize) -> &'a str {
        self.t.get(i).map_or("", |t| t.text(self.src))
    }

    pub fn is_op(&self, i: usize, op: &str) -> bool {
        self.t.get(i).is_some_and(|t| t.kind == TokKind::Op) && self.text(i) == op
    }

    pub fn is_word(&self, i: usize, w: &str) -> bool {
        self.t.get(i).is_some_and(|t| t.kind == TokKind::Ident) && self.text(i).eq_ignore_ascii_case(w)
    }

    /// The token `i` opens a bracket: `(`, `[`, `{`, or the `#[` of an attribute.
    pub fn opens(&self, i: usize) -> bool {
        self.t.get(i).is_some_and(|t| t.kind == TokKind::AttrOpen || (t.kind == TokKind::Op && matches!(self.text(i), "(" | "[" | "{")))
    }

    /// The token `i` closes a bracket.
    pub fn closes(&self, i: usize) -> bool {
        self.t.get(i).is_some_and(|t| t.kind == TokKind::Op && matches!(self.text(i), ")" | "]" | "}"))
    }

    /// The index of the token that closes the bracket at `open`, or the last token.
    pub fn matching(&self, open: usize) -> usize {
        let mut depth = 0i32;
        for i in open..self.t.len() {
            if self.opens(i) {
                depth += 1;
            } else if self.closes(i) {
                depth -= 1;
                if depth == 0 {
                    return i;
                }
            }
        }

        self.t.len().saturating_sub(1)
    }

    /// The index of the token that opens the bracket that closes at `close`, if there is one.
    pub fn matching_back(&self, close: usize) -> Option<usize> {
        let mut depth = 0i32;
        for i in (0..=close.min(self.t.len().checked_sub(1)?)).rev() {
            if self.closes(i) {
                depth += 1;
            } else if self.opens(i) {
                depth -= 1;
                if depth == 0 {
                    return Some(i);
                }
            }
        }

        None
    }
}

pub fn scan(rel: &str, src: &str, lexed: &Lexed) -> FileInfo {
    let toks = Toks::new(src, lexed.tokens.iter().copied());
    let mut info = FileInfo { rel: rel.to_string(), ..Default::default() };
    let mut attrs: Vec<(String, Span)> = Vec::new();
    // The names of the attributes with `handlers: false` (see `receive_only_attrs()`).
    let mut receive_only: Vec<String> = Vec::new();
    let mut replaces: Option<Replaces> = None;
    let mut persistent = false;
    // The span of a `#[Cache]` of Symfony for a shared cache (see `shared_cache_arg()`).
    let mut shared_cache: Option<Span> = None;
    let mut i = 0;
    let n = toks.t.len();
    while i < n {
        let t = toks.t[i];
        match t.kind {
            TokKind::AttrOpen => {
                let end = toks.matching(i);
                attrs.extend(attr_names(&toks, i + 1, end));
                receive_only.extend(receive_only_attrs(&toks, i + 1, end));
                replaces = replaces.or_else(|| replaces_arg(&toks, i + 1, end, &info));
                persistent = persistent || persistent_arg(&toks, i + 1, end, &info);
                shared_cache = shared_cache.or_else(|| shared_cache_arg(&toks, i + 1, end, &info));
                i = end + 1;
                continue;
            }
            TokKind::Ident => {
                let w = toks.text(i).to_ascii_lowercase();
                match w.as_str() {
                    "namespace" if !toks.is_op(i + 1, "\\") => {
                        info.namespace = toks.text(i + 1).trim_start_matches('\\').to_string();
                        i += 2;
                        continue;
                    }
                    // Not the `use` of a closure: `function () use ($x)`.
                    "use" if !toks.is_op(i + 1, "(") => {
                        i = parse_use(&toks, i, &mut info);
                        continue;
                    }
                    "export" if toks.is_word(i + 1, "default") => {
                        info.export_defaults.push(Span::new(t.span.start, toks.t[i + 1].span.end));
                        i += 2;
                        continue;
                    }
                    "function" if toks.t.get(i + 1).is_some_and(|x| x.kind == TokKind::Ident) || toks.is_op(i + 1, "&") => {
                        let (mut f, end) = parse_function(&toks, i, &info.namespace);
                        let attrs = std::mem::take(&mut attrs);
                        check_attrs(&mut info, &attrs);
                        for p in &mut f.params {
                            check_attrs(&mut info, &p.attrs);
                            p.is_context = p.attrs.iter().any(|(a, _)| info.resolve_class(a) == ATTR_CONTEXT);
                            p.is_id = p.attrs.iter().any(|(a, _)| info.resolve_class(a) == ATTR_ID);
                        }

                        // Only a function with `#[Component]` (or `#[Page]`, `#[ErrorPage]`) is a
                        // component: the other functions of the file are plain PHP functions.
                        if attrs.iter().any(|(a, _)| matches!(info.resolve_class(a).as_str(), ATTR_COMPONENT | ATTR_PAGE | ATTR_ERROR_PAGE)) {
                            f.component_kind = Some(Kind::Function);
                        }

                        if let Some(span) = error_page_attr(&info, &attrs) {
                            info.error_pages.push(ErrorPageDecl { fqn: f.fqn.clone(), span, is_function: true });
                        }

                        // The Symfony `#[Route]` cannot mark a function: report it before `#[Page]`.
                        let route = attrs.iter().find(|(a, _)| info.resolve_class(a) == ATTR_ROUTE).map(|(_, s)| ("Route", *s)).or_else(|| route_attr(&info, &attrs));
                        if let Some((attr, span)) = route {
                            info.routes.push(RouteDecl { fqn: f.fqn.clone(), attr, span, is_component: attr == "Page", is_function: true });
                        }

                        let function_shared_cache = shared_cache.take();
                        let mixed_cache = mixed_cache_attr(&info, &attrs);
                        if route.is_some() {
                            page_cache(&mut info, &f.fqn, mixed_cache, function_shared_cache);
                        }

                        f.broadcast_attr = broadcast_attr(&info, &attrs);
                        f.receive_only = is_receive_only(&info, &std::mem::take(&mut receive_only));
                        if let Some(span) = f.broadcast_attr.filter(|_| f.component_kind.is_none()) {
                            info.broadcasts.push((f.fqn.clone(), span));
                        }

                        f.validated_attr = validated_attr(&info, &attrs);
                        f.async_attr = async_attr(&info, &attrs, false);
                        f.replaces = replaces.take();
                        f.persistent = std::mem::take(&mut persistent);
                        info.functions.push(f);
                        i = end + 1;
                        continue;
                    }
                    "final" | "abstract" | "readonly" => {
                        i += 1;
                        continue;
                    }
                    "class" if i == 0 || !toks.is_op(i - 1, "::") => {
                        if toks.t.get(i + 1).is_some_and(|x| x.kind == TokKind::Ident) {
                            let attrs = std::mem::take(&mut attrs);
                            check_attrs(&mut info, &attrs);
                            let route = route_attr(&info, &attrs);
                            let error_page = error_page_attr(&info, &attrs);
                            let mixed_cache = mixed_cache_attr(&info, &attrs);
                            let broadcast = broadcast_attr(&info, &attrs);
                            let receive_only = is_receive_only(&info, &std::mem::take(&mut receive_only));
                            let (mut c, end) = parse_class(&toks, i, &mut info, attrs.into_iter().map(|(a, _)| a).collect());
                            c.replaces = replaces.take();
                            persistent = false;
                            let class_shared_cache = shared_cache.take();
                            c.receive_only = broadcast.filter(|_| receive_only);
                            if let Some(span) = broadcast.filter(|_| !c.is_component && !c.abstract_component) {
                                info.broadcasts.push((c.fqn.clone(), span));
                            }

                            // An abstract page has no route: E045 reports it.
                            if let Some((attr, span)) = route.filter(|_| !c.abstract_component) {
                                info.routes.push(RouteDecl { fqn: c.fqn.clone(), attr, span, is_component: c.is_component, is_function: false });

                                page_cache(&mut info, &c.fqn, mixed_cache, class_shared_cache);
                            }

                            if let Some(span) = error_page {
                                info.error_pages.push(ErrorPageDecl { fqn: c.fqn.clone(), span, is_function: false });
                            }

                            info.classes.push(c);
                            i = end + 1;
                            continue;
                        }

                        // An anonymous class (`new class { use HasName; }`): skip its body, so that
                        // the `use` of a trait is not an import.
                        if i > 0 && toks.is_word(i - 1, "new") {
                            let mut j = i;
                            while j < n && !toks.is_op(j, "{") {
                                j += 1;
                            }

                            i = toks.matching(j) + 1;
                            continue;
                        }
                    }
                    "trait" if toks.t.get(i + 1).is_some_and(|x| x.kind == TokKind::Ident) => {
                        attrs.clear();
                        receive_only.clear();
                        replaces = None;
                        persistent = false;
                        shared_cache = None;
                        let (mut c, end) = parse_class(&toks, i, &mut info, vec![]);
                        c.is_trait = true;
                        info.classes.push(c);
                        i = end + 1;
                        continue;
                    }
                    "enum" if toks.t.get(i + 1).is_some_and(|x| x.kind == TokKind::Ident) => {
                        attrs.clear();
                        receive_only.clear();
                        replaces = None;
                        persistent = false;
                        shared_cache = None;
                        let (e, end) = parse_enum(&toks, i, &info.namespace);
                        info.enums.push(e);
                        i = end + 1;
                        continue;
                    }
                    "interface" | "trait" | "enum" => {
                        // Skip the whole declaration.
                        let mut j = i;
                        while j < n && !toks.is_op(j, "{") {
                            j += 1;
                        }

                        attrs.clear();
                        receive_only.clear();
                        replaces = None;
                        persistent = false;
                        shared_cache = None;
                        i = toks.matching(j) + 1;
                        continue;
                    }
                    _ => {}
                }
            }
            _ => {}
        }

        i += 1;
    }

    info.markup_scopes = lexed
        .markups
        .iter()
        .map(|m| {
            for (ci, c) in info.classes.iter().enumerate() {
                for (mi, f) in c.methods.iter().enumerate() {
                    if f.body.contains(m.span) {
                        return MarkupScope::Method(ci, mi);
                    }
                }
            }

            info.functions.iter().position(|f| f.body.contains(m.span)).map_or(MarkupScope::TopLevel, MarkupScope::Function)
        })
        .collect();

    let mut returned = vec![false; lexed.markups.len()];
    for (k, t) in toks.t.iter().enumerate() {
        if let TokKind::Markup(index) = t.kind {
            let before = if k >= 1 && toks.is_op(k - 1, "(") { k.checked_sub(2) } else { k.checked_sub(1) };
            if let (Some(b), Some(slot)) = (before, returned.get_mut(index)) {
                *slot = toks.is_word(b, "return");
            }
        }
    }

    info.returned_markups = returned;

    // The class types, with the imports of this file: a child class in another file keeps them.
    let params: Vec<Vec<Option<String>>> = info.functions.iter().map(|f| f.params.iter().map(|p| info.class_type(&p.ty)).collect()).collect();
    let props: Vec<Vec<Option<String>>> = info.classes.iter().map(|c| c.props.iter().map(|p| info.class_type(&p.ty)).collect()).collect();
    for (f, types) in info.functions.iter_mut().zip(params) {
        for (p, ty) in f.params.iter_mut().zip(types) {
            p.class_ty = ty;
        }
    }

    for (c, types) in info.classes.iter_mut().zip(props) {
        for (p, ty) in c.props.iter_mut().zip(types) {
            p.class_ty = ty;
        }
    }

    // A component function whose body is only `return <markup>;` is a template component. A
    // function with a `#[Context]` or an `#[Id]` parameter, or a persistent function, needs a
    // fiber: it is not one.
    for f in &mut info.functions {
        if f.component_kind == Some(Kind::Function) && !f.persistent && !f.params.iter().any(|p| p.is_context || p.is_id) {
            f.template_markup = template_body(&toks, f.body);
            if f.template_markup.is_some() {
                f.component_kind = Some(Kind::Template);
            }
        }
    }

    info
}

fn template_body(toks: &Toks, body: Span) -> Option<usize> {
    let inner: Vec<&Token> = toks.t.iter().filter(|t| body.contains(t.span)).collect();
    let texts: Vec<&str> = inner.iter().map(|t| t.text(toks.src)).collect();
    let markup = |t: &Token| match t.kind {
        TokKind::Markup(i) => Some(i),
        _ => None,
    };

    match inner.len() {
        3 if texts[0].eq_ignore_ascii_case("return") && texts[2] == ";" => markup(inner[1]),
        5 if texts[0].eq_ignore_ascii_case("return") && texts[1] == "(" && texts[3] == ")" && texts[4] == ";" => markup(inner[2]),
        _ => None,
    }
}

/// Attribute names in `#[A, B(1)]` (with their spans), resolved later against the imports.
fn attr_names(toks: &Toks, from: usize, to: usize) -> Vec<(String, Span)> {
    let mut out = Vec::new();
    let mut i = from;
    let mut expect_name = true;
    while i < to {
        if expect_name && toks.t[i].kind == TokKind::Ident {
            out.push((toks.text(i).to_string(), toks.t[i].span));
            expect_name = false;
        } else if toks.is_op(i, "(") || toks.is_op(i, "[") {
            i = toks.matching(i);
        } else if toks.is_op(i, ",") {
            expect_name = true;
        }

        i += 1;
    }

    out
}

/// The `replaces` argument of a `#[Component(...)]` in a list of attributes: the named argument
/// `replaces`, or the first argument with no name.
fn replaces_arg(toks: &Toks, from: usize, to: usize, info: &FileInfo) -> Option<Replaces> {
    let mut i = from;
    while i < to {
        if toks.t[i].kind == TokKind::Ident && toks.is_op(i + 1, "(") {
            let end = toks.matching(i + 1);
            if info.resolve_class(toks.text(i)) == ATTR_COMPONENT {
                return component_replaces(toks, i + 2, end, info);
            }

            i = end;
        } else if toks.is_op(i, "(") || toks.is_op(i, "[") {
            i = toks.matching(i);
        }

        i += 1;
    }

    None
}

/// Whether a list of attributes has a `#[Component]` that can be persistent: a `persistent`
/// argument (by name, or the second one by position) whose value is not `false`. The runtime reads
/// the value, so a constant or an expression counts: the function gets a fiber, and the runtime
/// decides.
fn persistent_arg(toks: &Toks, from: usize, to: usize, info: &FileInfo) -> bool {
    let mut i = from;
    while i < to {
        if toks.t[i].kind == TokKind::Ident && toks.is_op(i + 1, "(") {
            let end = toks.matching(i + 1);
            if info.resolve_class(toks.text(i)) == ATTR_COMPONENT {
                return component_persistent(toks, i + 2, end);
            }

            i = end;
        } else if toks.is_op(i, "(") || toks.is_op(i, "[") {
            i = toks.matching(i);
        }

        i += 1;
    }

    false
}

/// The `persistent` value in the arguments of `#[Component(...)]` is not `false` (see
/// `persistent_arg()`).
fn component_persistent(toks: &Toks, from: usize, to: usize) -> bool {
    let mut start = from;
    let mut position = 0;
    while start < to {
        let mut end = start;
        while end < to && !toks.is_op(end, ",") {
            if toks.is_op(end, "(") || toks.is_op(end, "[") {
                end = toks.matching(end);
            }

            end += 1;
        }

        let named = toks.t[start].kind == TokKind::Ident && toks.is_op(start + 1, ":");
        let value = if named && toks.is_word(start, "persistent") {
            Some(start + 2)
        } else if !named && position == 1 {
            Some(start)
        } else {
            None
        };

        if let Some(v) = value.filter(|v| *v < end) {
            return !(end - v == 1 && toks.is_word(v, "false"));
        }

        position += 1;
        start = end + 1;
    }

    false
}

/// Records the `#[Cache]` of Symfony that a page must not have: next to the `#[Cache]` of Phem
/// (E071), else for a shared cache (E070). One error is enough: the fix of E071 removes the
/// attribute of E070.
fn page_cache(info: &mut FileInfo, fqn: &str, mixed: Option<Span>, shared: Option<Span>) {
    if let Some(span) = mixed {
        info.mixed_caches.push((fqn.to_string(), span));
    } else if let Some(span) = shared {
        info.shared_caches.push((fqn.to_string(), span));
    }
}

/// The span of the name of the `#[Cache]` of Symfony in the attributes of a declaration that has
/// the `#[Cache]` of Phem too.
fn mixed_cache_attr(info: &FileInfo, attrs: &[(String, Span)]) -> Option<Span> {
    if !attrs.iter().any(|(a, _)| info.resolve_class(a) == ATTR_CACHE) {
        return None;
    }

    attrs.iter().find(|(a, _)| info.resolve_class(a) == ATTR_SYMFONY_CACHE).map(|(_, s)| *s)
}

/// The span of the name of a `#[Cache]` of Symfony for a shared cache in a list of attributes (see
/// `cache_is_shared()`). A constant (`public: self::SHARED`) is not read: the runtime refuses it
/// (`PageAttributesListener`).
fn shared_cache_arg(toks: &Toks, from: usize, to: usize, info: &FileInfo) -> Option<Span> {
    let mut i = from;
    while i < to {
        if toks.t[i].kind == TokKind::Ident && toks.is_op(i + 1, "(") {
            let end = toks.matching(i + 1);
            if info.resolve_class(toks.text(i)) == ATTR_SYMFONY_CACHE && cache_is_shared(toks, i + 2, end) {
                return Some(toks.t[i].span);
            }

            i = end;
        } else if toks.is_op(i, "(") || toks.is_op(i, "[") {
            i = toks.matching(i);
        }

        i += 1;
    }

    None
}

/// The arguments of a `#[Cache(...)]` of Symfony let a shared cache keep the response: `public:
/// true`, an `smaxage` that is not `null`, or a `target` that is not empty (`CDN-Cache-Control`).
/// `noStore: true` supersedes them. An argument is read by its name (PHP names are case-sensitive)
/// or by its position in the constructor of Symfony.
fn cache_is_shared(toks: &Toks, from: usize, to: usize) -> bool {
    const SMAXAGE: usize = 2;
    const PUBLIC: usize = 3;
    const NO_STORE: usize = 11;
    const TARGET: usize = 13;

    let mut shared = false;
    let mut no_store = false;
    let mut start = from;
    let mut position = 0;
    while start < to {
        let mut end = start;
        while end < to && !toks.is_op(end, ",") {
            if toks.is_op(end, "(") || toks.is_op(end, "[") {
                end = toks.matching(end);
            }

            end += 1;
        }

        let named = toks.t[start].kind == TokKind::Ident && toks.is_op(start + 1, ":");
        let (name, value) = if named { (toks.text(start), start + 2) } else { ("", start) };
        let is = |argument: &str, index: usize| if named { name == argument } else { position == index };
        let single = |word: &str| end == value + 1 && toks.is_word(value, word);
        let empty_list = end == value + 2 && toks.is_op(value, "[") && toks.is_op(value + 1, "]");

        if value < end {
            shared = shared || (is("public", PUBLIC) && single("true")) || (is("smaxage", SMAXAGE) && !single("null")) || (is("target", TARGET) && !empty_list);
            no_store = no_store || (is("noStore", NO_STORE) && single("true"));
        }

        position += 1;
        start = end + 1;
    }

    shared && !no_store
}

/// The `replaces` value in the arguments of `#[Component(...)]`: `Name::class` (resolved with the
/// imports) or a string.
fn component_replaces(toks: &Toks, from: usize, to: usize, info: &FileInfo) -> Option<Replaces> {
    let mut start = from;
    let mut first = true;
    while start < to {
        let mut end = start;
        while end < to && !toks.is_op(end, ",") {
            if toks.is_op(end, "(") || toks.is_op(end, "[") {
                end = toks.matching(end);
            }

            end += 1;
        }

        let named = toks.t[start].kind == TokKind::Ident && toks.is_op(start + 1, ":");
        let value = if named && toks.text(start).eq_ignore_ascii_case("replaces") {
            Some(start + 2)
        } else if !named && first {
            Some(start)
        } else {
            None
        };

        if let Some(v) = value.filter(|v| *v < end) {
            // `replaces: null`, the default value: no replacement.
            if end - v == 1 && toks.is_word(v, "null") {
                return None;
            }

            let span = Span::new(toks.t[v].span.start, toks.t[end - 1].span.end);
            let fqcn = match end - v {
                1 if toks.t[v].kind == TokKind::Str => {
                    let raw = toks.text(v);
                    raw.get(1..raw.len().saturating_sub(1)).unwrap_or_default().replace("\\\\", "\\").trim_start_matches('\\').to_string()
                }
                // `self::class`, `static::class` and `parent::class` are not a class name.
                3 if toks.t[v].kind == TokKind::Ident && toks.is_op(v + 1, "::") && toks.is_word(v + 2, "class") && !["self", "static", "parent"].iter().any(|w| toks.is_word(v, w)) => {
                    info.resolve_class(toks.text(v))
                }
                _ => String::new(),
            };

            return Some(Replaces { fqcn, span });
        }

        first = false;
        start = end + 1;
    }

    None
}

/// The attributes of a list whose only argument is `rest: true` (or `true`): `#[Prop(rest: true)]`.
fn rest_attrs(toks: &Toks, from: usize, to: usize) -> Vec<String> {
    flag_attrs(toks, from, to, "rest", "true")
}

/// The attributes of a list whose only argument is `handlers: false` (or `false`):
/// `#[Broadcast(handlers: false)]`.
fn receive_only_attrs(toks: &Toks, from: usize, to: usize) -> Vec<String> {
    flag_attrs(toks, from, to, "handlers", "false")
}

/// The attributes of a list whose only argument is `name: value` (or `value`).
fn flag_attrs(toks: &Toks, from: usize, to: usize, flag: &str, value: &str) -> Vec<String> {
    let mut out = Vec::new();
    let mut i = from;
    let mut name = None;
    while i < to {
        if name.is_none() && toks.t[i].kind == TokKind::Ident {
            name = Some(toks.text(i));
        } else if toks.is_op(i, "(") || toks.is_op(i, "[") {
            let end = toks.matching(i);
            let args: Vec<String> = (i + 1..end).map(|k| toks.text(k).to_ascii_lowercase()).collect();
            let args: Vec<&str> = args.iter().map(String::as_str).collect();
            if toks.is_op(i, "(") && (args == [value] || args == [flag, ":", value]) {
                out.extend(name.map(str::to_string));
            }

            i = end;
        } else if toks.is_op(i, ",") {
            name = None;
        }

        i += 1;
    }

    out
}

/// Parses a `use` statement from its `use` token, and returns the index after its `;`.
fn parse_use(toks: &Toks, start: usize, info: &mut FileInfo) -> usize {
    let mut i = start + 1;
    let kind = if toks.is_word(i, "function") {
        i += 1;
        UseKind::Function
    } else if toks.is_word(i, "const") {
        i += 1;
        UseKind::Const
    } else {
        UseKind::Class
    };

    let mut decl = UseDecl { span: toks.t[start].span, kind, group: None, items: Vec::new() };
    let span_of = |from: usize, to: usize| Span::new(toks.t[from.min(toks.t.len() - 1)].span.start, toks.t[to.min(toks.t.len() - 1)].span.end);

    loop {
        let first = i;
        let name = toks.text(i).trim_start_matches('\\').to_string();
        i += 1;

        // Group use: `use App\Ui\Common\{A, B as C};`
        if toks.is_op(i, "\\") && toks.is_op(i + 1, "{") {
            let end = toks.matching(i + 1);
            let mut j = i + 2;
            decl.group = Some(name.clone());
            while j < end {
                let mut k = kind;
                if toks.is_word(j, "function") {
                    k = UseKind::Function;
                    j += 1;
                } else if toks.is_word(j, "const") {
                    k = UseKind::Const;
                    j += 1;
                }

                let from = j;
                let inner = toks.text(j).to_string();
                j += 1;
                let alias = if toks.is_word(j, "as") {
                    j += 2;
                    Some(toks.text(j - 1).to_string())
                } else {
                    None
                };

                decl.items.push(UseItem { kind: k, fqn: format!("{name}\\{inner}"), alias, span: span_of(from, j - 1) });
                if toks.is_op(j, ",") {
                    j += 1;
                }
            }

            i = end + 1;
        } else {
            let alias = if toks.is_word(i, "as") {
                i += 2;
                Some(toks.text(i - 1).to_string())
            } else {
                None
            };

            decl.items.push(UseItem { kind, fqn: name, alias, span: span_of(first, i - 1) });
        }

        if toks.is_op(i, ",") {
            i += 1;
            continue;
        }

        for item in &decl.items {
            let alias = item.name().to_ascii_lowercase();
            match item.kind {
                UseKind::Class => info.class_uses.insert(alias, item.fqn.clone()),
                UseKind::Function => info.function_uses.insert(alias, item.fqn.clone()),
                UseKind::Const => None,
            };
        }

        // A statement without its `;` (the user types it) resolves its names, but it is not in
        // `imports`: an edit of its span could take the next token. The next token stays.
        if !toks.is_op(i, ";") {
            return i;
        }

        decl.span = span_of(start, i);
        info.imports.push(decl);

        return i + 1;
    }
}

/// The kind of a `use` import.
#[derive(Clone, Copy, Debug, PartialEq, Eq, PartialOrd, Ord)]
pub enum UseKind {
    Class,
    Function,
    Const,
}

impl UseKind {
    /// The keyword after `use`: `use function`.
    pub fn keyword(self) -> &'static str {
        match self {
            UseKind::Class => "",
            UseKind::Function => "function ",
            UseKind::Const => "const ",
        }
    }
}

/// A `use` statement.
#[derive(Clone, Debug)]
pub struct UseDecl {
    /// From `use` to `;`.
    pub span: Span,
    /// The kind of the keyword after `use`.
    pub kind: UseKind,
    /// The prefix of a group use, without the last `\`: `App\Ui` in `use App\Ui\{Card, Panel};`.
    pub group: Option<String>,
    pub items: Vec<UseItem>,
}

/// A name that a `use` statement imports.
#[derive(Clone, Debug)]
pub struct UseItem {
    pub kind: UseKind,
    pub fqn: String,
    /// The alias after `as`, as written.
    pub alias: Option<String>,
    /// The name and its alias: `Card as Panel`.
    pub span: Span,
}

impl UseItem {
    /// The name that the file uses: the alias, or the short name.
    pub fn name(&self) -> &str {
        self.alias.as_deref().unwrap_or_else(|| self.fqn.rsplit('\\').next().unwrap_or(&self.fqn))
    }
}

fn qualify(ns: &str, name: &str) -> String {
    if ns.is_empty() {
        name.to_string()
    } else {
        format!("{ns}\\{name}")
    }
}

/// Parses `enum Name: string { case A = 'a'; ... }` or `enum Name { case A; ... }` starting at
/// the `enum` token. The `case` statements of the methods (`switch`) are in nested braces, so
/// they are not cases.
fn parse_enum(toks: &Toks, at: usize, ns: &str) -> (EnumDecl, usize) {
    let fqn = qualify(ns, toks.text(at + 1));
    let name_span = toks.t[at + 1].span;
    let backed = toks.is_op(at + 2, ":");
    let mut open = at + 2;
    let mut implements = false;
    while open < toks.t.len() && !toks.is_op(open, "{") {
        implements |= toks.is_word(open, "implements");
        open += 1;
    }

    let close = toks.matching(open);
    let mut cases = Vec::new();
    let mut constants = Vec::new();
    let mut uses_trait = false;
    let mut values = if backed { Some(Vec::new()) } else { None };
    let mut i = open + 1;
    while i < close {
        if toks.is_op(i, "{") || toks.is_op(i, "(") || toks.is_op(i, "[") || toks.t[i].kind == TokKind::AttrOpen {
            i = toks.matching(i) + 1;
            continue;
        }

        if toks.is_word(i, "case") && toks.t.get(i + 1).is_some_and(|x| x.kind == TokKind::Ident) && (toks.is_op(i + 2, "=") || toks.is_op(i + 2, ";")) {
            cases.push(toks.text(i + 1).to_string());
        }

        uses_trait |= toks.is_word(i, "use");

        // `const A = 1, B = 2;`, with a type or not (`const ?string LABEL = null;`): each name
        // is the word before a `=` of the statement.
        if toks.is_word(i, "const") {
            let mut j = i + 1;
            while j < close && !toks.is_op(j, ";") {
                if toks.is_op(j, "(") || toks.is_op(j, "[") || toks.is_op(j, "{") {
                    j = toks.matching(j) + 1;
                    continue;
                }

                if toks.is_op(j + 1, "=") && toks.t[j].kind == TokKind::Ident {
                    constants.push(toks.text(j).to_string());
                }

                j += 1;
            }
        }

        if toks.is_word(i, "case") && toks.is_op(i + 2, "=") {
            let value = case_value(toks, i + 3);
            values = values.zip(value).map(|(mut v, x)| {
                v.push(x);
                v
            });
        }

        i += 1;
    }

    (EnumDecl { fqn, name_span, cases, constants, open: implements || uses_trait, values }, close)
}

/// The value of a case as a string, when it is a literal: `'a'`, `"a"`, `3`, `-1`.
fn case_value(toks: &Toks, at: usize) -> Option<String> {
    let negative = toks.is_op(at, "-");
    let at = if negative { at + 1 } else { at };
    if !toks.is_op(at + 1, ";") || !matches!(toks.t.get(at)?.kind, TokKind::Number | TokKind::Str) {
        return None;
    }

    case_literal(&format!("{}{}", if negative { "-" } else { "" }, toks.text(at)))
}

/// The value of a case as a string, when its text is a literal: `'a'`, `"a"`, `3`, `-1`. `raw` is
/// the text of the value, as written. None for another value (`self::P`, `'a' . 'b'`).
pub fn case_literal(raw: &str) -> Option<String> {
    let raw = raw.trim();
    let negative = raw.starts_with('-');
    let raw = raw.strip_prefix('-').map_or(raw, str::trim_start);

    // The canonical text of the int, as the runtime compares it: no `-0`, no leading zero.
    if !raw.is_empty() && raw.bytes().all(|b| b.is_ascii_digit()) {
        return (raw == "0" || !raw.starts_with('0')).then(|| if negative && raw != "0" { format!("-{raw}") } else { raw.to_string() });
    }

    let quote = raw.chars().next().filter(|c| matches!(c, '\'' | '"'))?;
    if negative || raw.len() < 2 || !raw.ends_with(quote) {
        return None;
    }

    let inner = &raw[1..raw.len() - 1];
    if quote == '"' {
        // A double-quoted string with no escape and no variable.
        return (!inner.contains(['\\', '$', '"'])).then(|| inner.to_string());
    }

    // One string: each quote in it has an escape.
    let unescaped = inner.replace("\\\\", "\u{0}").replace("\\'", "\u{1}");
    if unescaped.contains('\'') {
        return None;
    }

    Some(unescaped.replace('\u{1}', "'").replace('\u{0}', "\\"))
}

/// The default value of a property, as written: from the token `from` to the `;`, the `,` or the
/// hook list at the top level.
fn default_value(toks: &Toks, from: usize, close: usize) -> Option<String> {
    let mut i = from;
    while i < close && !toks.is_op(i, ";") && !toks.is_op(i, ",") && !toks.is_op(i, "{") {
        if toks.is_op(i, "(") || toks.is_op(i, "[") {
            i = toks.matching(i);
        }

        i += 1;
    }

    (i > from).then(|| toks.src[toks.t[from].span.start..toks.t[i.min(close) - 1].span.end].to_string())
}

/// Parses `function name(params): type { body }` starting at the `function` token.
fn parse_function(toks: &Toks, at: usize, ns: &str) -> (Func, usize) {
    let mut i = at + 1;
    if toks.is_op(i, "&") {
        i += 1;
    }

    // The source can stop anywhere while the user types: a missing token is an empty span at
    // the end of the source.
    let eof = Span::new(toks.src.len(), toks.src.len());
    let span = |k: usize| toks.t.get(k).map_or(eof, |t| t.span);

    let name = toks.text(i).to_string();
    let name_span = span(i);
    i += 1;

    let params_end = toks.matching(i);
    let params = parse_params(toks, i + 1, params_end);

    let mut j = params_end + 1;
    while j < toks.t.len() && !toks.is_op(j, "{") && !toks.is_op(j, ";") {
        j += 1;
    }

    let (body, end) = if toks.is_op(j, "{") {
        let close = toks.matching(j);
        (Span::new(span(j).end, span(close).start), close)
    } else {
        (Span::new(span(j).start, span(j).start), j)
    };

    let f = Func {
        fqn: qualify(ns, &name),
        name,
        name_span,
        span: Span::new(span(at).start, span(end).end),
        body,
        params,
        component_kind: None,
        template_markup: None,
        is_private: false,
        broadcast_attr: None,
        receive_only: false,
        validated_attr: None,
        async_attr: None,
        replaces: None,
        persistent: false,
    };

    (f, end)
}

fn parse_params(toks: &Toks, from: usize, to: usize) -> Vec<Param> {
    let mut out = Vec::new();
    let mut i = from;
    while i < to {
        // One parameter: up to the next top-level comma.
        let mut j = i;
        while j < to && !toks.is_op(j, ",") {
            if toks.is_op(j, "(") || toks.is_op(j, "[") || toks.is_op(j, "{") || toks.t[j].kind == TokKind::AttrOpen {
                j = toks.matching(j);
            }
            j += 1;
        }

        let mut p = Param {
            name: String::new(),
            ty: String::new(),
            default: None,
            variadic: false,
            promoted: false,
            promoted_public: false,
            promoted_private: false,
            attrs: vec![],
            is_context: false,
            is_id: false,
            class_ty: None,
            span: Span::default(),
        };

        let mut ty_start: Option<usize> = None;
        let mut k = i;
        while k < j {
            let t = toks.t[k];
            if t.kind == TokKind::AttrOpen {
                let end = toks.matching(k);
                p.attrs.extend(attr_names(toks, k + 1, end));
                k = end + 1;
                continue;
            }

            let text = toks.text(k);
            let lower = text.to_ascii_lowercase();
            if t.kind == TokKind::Ident && matches!(lower.as_str(), "public" | "private" | "protected" | "readonly") {
                p.promoted = true;
                p.promoted_public |= lower == "public";
                p.promoted_private |= lower == "private";
            } else if t.kind == TokKind::Var {
                p.name = text[1..].to_string();
                p.span = t.span;
                if let Some(s) = ty_start {
                    p.ty = toks.src[toks.t[s].span.start..toks.t[k - 1].span.end].replace("...", "").replace('&', "").trim().to_string();
                }

                if toks.is_op(k + 1, "=") && k + 2 < j {
                    p.default = Some(toks.src[toks.t[k + 2].span.start..toks.t[j - 1].span.end].to_string());
                }

                break;
            } else if text == "..." {
                p.variadic = true;
            } else if ty_start.is_none() && text != "&" {
                ty_start = Some(k);
            }

            k += 1;
        }

        if !p.name.is_empty() {
            out.push(p);
        }

        i = j + 1;
    }

    out
}

/// The first `#[Page]` or `#[Route]` attribute in a list of attributes (they are repeatable):
/// its short name and its span.
fn route_attr(info: &FileInfo, attrs: &[(String, Span)]) -> Option<(&'static str, Span)> {
    attrs.iter().find_map(|(a, s)| match info.resolve_class(a).as_str() {
        ATTR_PAGE => Some(("Page", *s)),
        ATTR_ROUTE => Some(("Route", *s)),
        _ => None,
    })
}

/// The span of the first `#[ErrorPage]` of a declaration (it is repeatable).
fn error_page_attr(info: &FileInfo, attrs: &[(String, Span)]) -> Option<Span> {
    attrs.iter().find(|(a, _)| info.resolve_class(a) == ATTR_ERROR_PAGE).map(|(_, s)| *s)
}

/// The span of a `#[Broadcast]` of a declaration.
fn broadcast_attr(info: &FileInfo, attrs: &[(String, Span)]) -> Option<Span> {
    attrs.iter().find(|(a, _)| info.resolve_class(a) == ATTR_BROADCAST).map(|(_, s)| *s)
}

/// Whether the `#[Broadcast]` of a declaration has `handlers: false` (see `receive_only_attrs()`).
fn is_receive_only(info: &FileInfo, names: &[String]) -> bool {
    names.iter().any(|a| info.resolve_class(a) == ATTR_BROADCAST)
}

/// The span of a `#[Validated]` of a function or a method.
fn validated_attr(info: &FileInfo, attrs: &[(String, Span)]) -> Option<Span> {
    attrs.iter().find(|(a, _)| info.resolve_class(a) == ATTR_VALIDATED).map(|(_, s)| *s)
}

/// The `#[Async]` of a function or a method.
fn async_attr(info: &FileInfo, attrs: &[(String, Span)], is_static: bool) -> Option<AsyncAttr> {
    let has = |fqcn: &str| attrs.iter().find(|(a, _)| info.resolve_class(a) == fqcn);
    let (_, span) = has(ATTR_ASYNC)?;
    let conflict = [(ATTR_ON, "On"), (ATTR_VALIDATED, "Validated"), (ATTR_STREAMED, "Streamed")].into_iter().find(|(fqcn, _)| has(fqcn).is_some()).map(|(_, short)| short);

    Some(AsyncAttr { span: *span, conflict, is_static })
}

/// Records `#[Page]` / `#[Route]` / `#[Component]` / `#[State]` / `#[Prop]` / `#[Path]` / `#[Header]` that do not resolve to the expected
/// attributes (usually a missing `use ...;`).
fn check_attrs(info: &mut FileInfo, attrs: &[(String, Span)]) {
    for (a, span) in attrs {
        let short = a.rsplit('\\').next().unwrap_or(a);
        let expected = match short {
            "Page" => ATTR_PAGE,
            "ErrorPage" => ATTR_ERROR_PAGE,
            "Route" => ATTR_ROUTE,
            "Component" => ATTR_COMPONENT,
            "State" => ATTR_STATE,
            "Prop" => ATTR_PROP,
            "Path" => ATTR_PATH,
            // `Header` is a common name: only a short name with no import at all is reported.
            "Header" if a == short && !info.class_uses.contains_key("header") => ATTR_HEADER,
            "Context" => ATTR_CONTEXT,
            "Provide" => ATTR_PROVIDE,
            "Broadcast" => ATTR_BROADCAST,
            "BroadcastKey" => ATTR_BROADCAST_KEY,
            "Validated" => ATTR_VALIDATED,
            "Async" => ATTR_ASYNC,
            _ => continue,
        };

        let resolved = info.resolve_class(a);
        if resolved != expected {
            info.foreign_attrs.push(ForeignAttr { short: short.to_string(), expected, resolved, span: *span, written_short: a == short });
        }
    }
}

/// Whether the modifiers before the `class` keyword at `at` have `abstract`.
fn is_abstract(toks: &Toks, at: usize) -> bool {
    let mut j = at;
    while j > 0 && ["abstract", "final", "readonly"].iter().any(|m| toks.is_word(j - 1, m)) {
        j -= 1;
        if toks.is_word(j, "abstract") {
            return true;
        }
    }

    false
}

fn parse_class(toks: &Toks, at: usize, info: &mut FileInfo, attrs: Vec<String>) -> (Class, usize) {
    let name = toks.text(at + 1).to_string();
    let name_span = toks.t[at + 1].span;

    let mut j = at + 2;
    let mut parent = None;
    let mut interfaces = vec![];
    let mut in_implements = false;
    while j < toks.t.len() && !toks.is_op(j, "{") {
        if toks.is_word(j, "extends") && toks.t.get(j + 1).is_some_and(|x| x.kind == TokKind::Ident) {
            parent = Some(info.resolve_class(toks.text(j + 1)));
            in_implements = false;
        } else if toks.is_word(j, "implements") {
            in_implements = true;
        } else if in_implements && toks.t[j].kind == TokKind::Ident {
            interfaces.push(info.resolve_class(toks.text(j)));
        }
        j += 1;
    }

    let close = toks.matching(j);

    // A `#[Page]` class is a component too, but an abstract class is not one.
    let component_attr = attrs.iter().any(|a| matches!(info.resolve_class(a).as_str(), ATTR_COMPONENT | ATTR_PAGE));
    let is_abstract = is_abstract(toks, at);
    let provides_self = attrs.iter().any(|a| info.resolve_class(a) == ATTR_PROVIDE);
    let has_broadcast = attrs.iter().any(|a| info.resolve_class(a) == ATTR_BROADCAST);
    let is_page = attrs.iter().any(|a| info.resolve_class(a) == ATTR_PAGE);
    let mut class = Class {
        fqn: qualify(&info.namespace, &name),
        name,
        name_span,
        span: Span::new(toks.t[at].span.start, toks.t[close].span.end),
        is_component: component_attr && !is_abstract,
        abstract_component: component_attr && is_abstract,
        is_trait: false,
        parent,
        traits: vec![],
        props: vec![],
        methods: vec![],
        inherited_props: vec![],
        inherited_methods: vec![],
        open: false,
        parent_open: false,
        interfaces,
        provides_self,
        inherited_provide: false,
        has_broadcast,
        receive_only: None,
        is_page,
        inherited_broadcast: false,
        inherited_validated: Vec::new(),
        replaces: None,
    };

    let mut i = j + 1;
    let mut member_attrs: Vec<(String, Span)> = Vec::new();
    let mut member_rest: Vec<String> = Vec::new();
    let mut member_receive_only: Vec<String> = Vec::new();
    let mut mods: Vec<String> = Vec::new();
    let mut ty_start: Option<usize> = None;
    while i < close {
        let t = toks.t[i];
        let text = toks.text(i);
        let lower = text.to_ascii_lowercase();
        if t.kind == TokKind::AttrOpen {
            let end = toks.matching(i);
            member_attrs.extend(attr_names(toks, i + 1, end));
            member_rest.extend(rest_attrs(toks, i + 1, end));
            member_receive_only.extend(receive_only_attrs(toks, i + 1, end));
            i = end + 1;
            continue;
        }

        if t.kind == TokKind::Ident && matches!(lower.as_str(), "public" | "private" | "protected" | "readonly" | "static" | "var" | "final" | "abstract") {
            mods.push(lower);
            i += 1;
            continue;
        }

        if t.kind == TokKind::Ident && (lower == "const" || lower == "use" || lower == "case") {
            let is_use = lower == "use";
            i += 1;
            while i < close && !toks.is_op(i, ";") {
                if toks.is_op(i, "{") {
                    // `use A, B { A::x insteadof B; }` ends without `;`.
                    i = toks.matching(i);
                    break;
                }

                if is_use && toks.t[i].kind == TokKind::Ident {
                    class.traits.push(info.resolve_class(toks.text(i)));
                }

                i += 1;
            }

            member_attrs.clear();
            member_rest.clear();
            member_receive_only.clear();
            mods.clear();
            ty_start = None;
            i += 1;
            continue;
        }

        if t.kind == TokKind::Ident && lower == "function" {
            let (m, end) = parse_function(toks, i, "");
            if m.name.eq_ignore_ascii_case("__construct") {
                for p in m.params.iter().filter(|p| p.promoted) {
                    check_attrs(info, &p.attrs);
                    class.props.push(Prop {
                        name: p.name.clone(),
                        ty: p.ty.clone(),
                        is_public: p.promoted_public,
                        is_private: p.promoted_private,
                        is_readonly: false,
                        is_static: false,
                        is_state: false,
                        prop_attr: None,
                        is_rest: false,
                        is_promoted: true,
                        default: p.default.clone(),
                        is_context: false,
                        is_provide: false,
                        // A promoted parameter is a service, not a prop: the analysis reports it.
                        broadcast_key: p.attrs.iter().find(|(a, _)| info.resolve_class(a) == ATTR_BROADCAST_KEY).map(|(_, s)| *s),
                        class_ty: None,
                        span: m.name_span,
                    });
                }
            }

            check_attrs(info, &member_attrs);
            let broadcast_attr = broadcast_attr(info, &member_attrs);
            let receive_only = is_receive_only(info, &member_receive_only);
            let validated_attr = validated_attr(info, &member_attrs);
            let async_attr = async_attr(info, &member_attrs, mods.iter().any(|x| x == "static"));
            class.methods.push(Func { fqn: format!("{}::{}", class.fqn, m.name), is_private: mods.iter().any(|x| x == "private"), broadcast_attr, receive_only, validated_attr, async_attr, ..m });

            member_attrs.clear();
            member_rest.clear();
            member_receive_only.clear();
            mods.clear();
            ty_start = None;
            i = end + 1;
            continue;
        }

        if t.kind == TokKind::Var {
            let ty = ty_start.map_or(String::new(), |s| toks.src[toks.t[s].span.start..toks.t[i - 1].span.end].trim().to_string());
            let default = toks.is_op(i + 1, "=").then(|| default_value(toks, i + 2, close)).flatten();
            check_attrs(info, &member_attrs);
            let has_attr = |name: &str| member_attrs.iter().any(|(a, _)| info.resolve_class(a) == name);
            class.props.push(Prop {
                name: text[1..].to_string(),
                ty,
                is_public: mods.iter().any(|m| m == "public" || m == "var") || !mods.iter().any(|m| m == "private" || m == "protected"),
                is_private: mods.iter().any(|m| m == "private"),
                is_readonly: mods.iter().any(|m| m == "readonly"),
                is_static: mods.iter().any(|m| m == "static"),
                is_state: has_attr(ATTR_STATE),
                prop_attr: if has_attr(ATTR_PROP) {
                    Some("Prop")
                } else if has_attr(ATTR_PATH) {
                    Some("Path")
                } else if has_attr(ATTR_HEADER) {
                    Some("Header")
                } else {
                    None
                },
                is_rest: member_rest.iter().any(|a| info.resolve_class(a) == ATTR_PROP),
                is_promoted: false,
                default,
                is_context: has_attr(ATTR_CONTEXT),
                is_provide: has_attr(ATTR_PROVIDE),
                broadcast_key: member_attrs.iter().find(|(a, _)| info.resolve_class(a) == ATTR_BROADCAST_KEY).map(|(_, s)| *s),
                class_ty: None,
                span: t.span,
            });

            while i < close && !toks.is_op(i, ";") {
                if toks.is_op(i, "{") {
                    i = toks.matching(i);
                    // A hook list (`$x { get => ...; }`) ends the declaration without `;`. A
                    // closure body in the default value is followed by `;` or `,`.
                    if !toks.is_op(i + 1, ";") && !toks.is_op(i + 1, ",") {
                        break;
                    }
                } else if toks.is_op(i, "(") || toks.is_op(i, "[") {
                    i = toks.matching(i);
                }

                i += 1;
            }

            member_attrs.clear();
            member_rest.clear();
            member_receive_only.clear();
            mods.clear();
            ty_start = None;
            i += 1;
            continue;
        }

        if ty_start.is_none() {
            ty_start = Some(i);
        }

        i += 1;
    }

    (class, close)
}

#[cfg(test)]
mod tests {
    use super::*;
    use phemc_syntax::php::lex;

    fn scan_src(src: &str) -> FileInfo {
        let lexed = lex(src).unwrap();
        scan("component/test.phem", src, &lexed)
    }

    #[test]
    fn namespace_uses_and_functions() {
        let f = scan_src(
            r#"<?phem
namespace App\Ui\Common;
use function Phem\{useState, useEffect as ue};
use App\Ui\Card, App\Ui\Button as Btn;
use Symfony\Component\Routing\Attribute\Route;
use Phem\Attribute\Component;
#[Component]
function MyButton(int $count, ?\Closure $onClick = null, ?Html $children = null) {
    [$c, $s] = useState(0);
    return <button>{{ count }}</button>;
}
#[Component]
#[Route('/card', name: 'card')]
function Card(string $title) { return (<div>{{ title }}</div>); }
function helper() {}
"#,
        );

        assert_eq!(f.namespace, "App\\Ui\\Common");
        assert_eq!(f.function_uses["usestate"], "Phem\\useState");
        assert_eq!(f.function_uses["ue"], "Phem\\useEffect");
        assert_eq!(f.class_uses["btn"], "App\\Ui\\Button");
        assert_eq!(f.functions.len(), 3);

        let b = &f.functions[0];
        assert_eq!(b.fqn, "App\\Ui\\Common\\MyButton");
        assert_eq!(b.component_kind, Some(Kind::Function));
        assert_eq!(b.params[1].name, "onClick");
        assert_eq!(b.params[1].ty, "?\\Closure");
        assert_eq!(b.params[1].default.as_deref(), Some("null"));

        assert_eq!(f.functions[1].component_kind, Some(Kind::Template));
        assert_eq!(f.functions[1].template_markup, Some(1));
        assert_eq!(f.functions[2].component_kind, None);
        assert_eq!(f.routes.len(), 1);
        assert_eq!(f.routes[0].fqn, "App\\Ui\\Common\\Card");
        assert_eq!((f.routes[0].is_component, f.routes[0].is_function), (false, true), "the Symfony #[Route] cannot mark a function");
        assert_eq!(f.markup_scopes, vec![MarkupScope::Function(0), MarkupScope::Function(1)]);
    }

    #[test]
    fn an_unfinished_function_does_not_panic() {
        // The editor scans the file while the user types: the source can stop anywhere.
        for src in [
            "<?phem\nfunction Card()",
            "<?phem\nfunction Card(): string",
            "<?phem\nfunction Card",
            "<?phem\nfunction &",
            "<?phem\nfunction Card(int $a",
            "<?phem\nfinal class Card { function",
            "<?phem\nfinal class Card { public function render()",
            "<?phem\nfinal class Card { public function render(): string",
        ] {
            scan_src(src);
        }
    }

    #[test]
    fn a_function_needs_component_to_be_a_component() {
        let f = scan_src(
            r#"<?phem
namespace App;
use Phem\Attribute\Component;
function Format(string $s) { return <b>{{ s }}</b>; }
#[Component]
function card() { return <div />; }
#[\App\Component]
function Other() { return <p />; }
"#,
        );

        let kinds: Vec<_> = f.functions.iter().map(|x| x.component_kind).collect();
        assert_eq!(kinds, [None, Some(Kind::Template), None], "a plain PHP function can return markup");
        assert_eq!(f.foreign_attrs.len(), 1, "`#[\\App\\Component]` is not the Phem attribute");
    }

    #[test]
    fn an_id_parameter_is_not_a_prop() {
        let f = scan_src("<?phem\nnamespace App;\nuse Phem\\Attribute\\{Component, Id};\n#[Component]\nfunction Hint(string $text, #[Id] string $id) { return <span id={{ id }}>{{ text }}</span>; }\n");
        assert_eq!(f.functions[0].component_kind, Some(Kind::Function), "the stable id needs a fiber: not a template component");
        assert_eq!(f.functions[0].params.iter().map(|p| p.is_id).collect::<Vec<_>>(), [false, true]);
        assert_eq!(crate::components(&f)[0].props, ["text"], "the instance gives the id, not the parent");
    }

    #[test]
    fn a_page_with_the_symfony_cache_for_a_shared_cache_is_recorded() {
        let f = scan_src(
            r#"<?phem
namespace App;
use Phem\Attribute\{Component, Page};
use Symfony\Component\HttpKernel\Attribute\Cache;
#[Page('/a'), Cache(maxage: 30, public: true)]
function Named() { return <p />; }
#[Page('/b')]
#[Cache(smaxage: 60)]
function NamedSmaxage() { return <p />; }
#[Page('/c')]
#[Cache(null, 30, null, TRUE)]
function ByPosition() { return <p />; }
#[Page('/d')]
#[Cache(null, 30, 60)]
function SmaxageByPosition() { return <p />; }
#[Page('/e')]
#[Cache(maxage: 30, public: false, smaxage: null)]
function Private() { return <p />; }
#[Page('/f')]
#[Cache(null, 30, null, false)]
function PrivateByPosition() { return <p />; }
#[Component]
#[Cache(public: true)]
function NotAPage() { return <p />; }
#[Page('/g')]
function After() { return <p />; }
#[Page('/h')]
#[\Phem\Attribute\Cache(maxAge: 60)]
function PhemCache() { return <p />; }
#[Page('/i')]
#[Cache(public: self::SHARED)]
function ByConstant() { return <p />; }
#[Page('/k')]
#[Cache(SMaxAge: 60)]
function WrongCase() { return <p />; }
#[Page('/l')]
#[Cache(maxage: 30, target: 'CDN')]
function Target() { return <p />; }
#[Page('/m')]
#[Cache(public: true, noStore: true)]
function NoStore() { return <p />; }
#[Page('/j')]
#[Cache(smaxage: 60)]
final class Shared { public function render() { return <p />; } }
#[Cache(public: true)]
abstract class Base { public function render() { return <p />; } }
"#,
        );

        let fqns: Vec<_> = f.shared_caches.iter().map(|(fqn, _)| fqn.as_str()).collect();
        assert_eq!(fqns, ["App\\Named", "App\\NamedSmaxage", "App\\ByPosition", "App\\SmaxageByPosition", "App\\Target", "App\\Shared"]);
    }

    #[test]
    fn a_page_with_both_cache_attributes_is_recorded_once() {
        let f = scan_src(
            r#"<?phem
namespace App;
use Phem\Attribute\{Cache, Component, Page};
use Symfony\Component\HttpKernel\Attribute\Cache as HttpCache;
#[Page('/a'), Cache(maxAge: 30), HttpCache(maxage: 60)]
function Private() { return <p />; }
#[HttpCache(public: true)]
#[Page('/b')]
#[Cache(maxAge: 30)]
final class Shared { public function render() { return <p />; } }
#[Component]
#[Cache(maxAge: 30), HttpCache(maxage: 60)]
function NotAPage() { return <p />; }
#[Page('/c'), Cache(maxAge: 30)]
function PhemOnly() { return <p />; }
"#,
        );

        let mixed: Vec<_> = f.mixed_caches.iter().map(|(fqn, _)| fqn.as_str()).collect();
        assert_eq!(mixed, ["App\\Private", "App\\Shared"]);
        assert!(f.shared_caches.is_empty(), "E071 replaces E070: {:?}", f.shared_caches);
    }

    #[test]
    fn a_persistent_function_is_not_a_template_component() {
        let f = scan_src(
            r#"<?phem
namespace App;
use Phem\Attribute\Component;
#[Component(persistent: true)]
function Layout(?Html $children = null) { return <div>{{ children }}</div>; }
#[Component(persistent: false)]
function Plain() { return <div />; }
#[Component(replaces: Plain::class, persistent: true)]
function Replacing() { return <div />; }
#[Component]
function After() { return <div />; }
#[Component(null, TRUE)]
function ByPosition() { return <div />; }
#[Component(persistent: self::KEEP)]
function ByConstant() { return <div />; }
#[Component(null, False)]
function NotByPosition() { return <div />; }
"#,
        );

        let kinds: Vec<_> = f.functions.iter().map(|x| x.component_kind).collect();
        assert_eq!(
            kinds,
            [Some(Kind::Function), Some(Kind::Template), Some(Kind::Function), Some(Kind::Template), Some(Kind::Function), Some(Kind::Function), Some(Kind::Template)],
            "the element of a persistent component needs a fiber"
        );
        assert_eq!(f.functions[2].replaces.as_ref().map(|r| r.fqcn.as_str()), Some("App\\Plain"));
    }

    #[test]
    fn a_persistent_function_with_another_attribute_name_is_not_a_template_component() {
        let f = scan_src(
            r#"<?phem
namespace App;
use Phem\Attribute\Component as C;
#[C(persistent: true)]
function Aliased() { return <div />; }
#[\Phem\Attribute\Component(persistent: true)]
function Qualified() { return <div />; }
#[Deprecated, C(persistent: true)]
function InAGroup() { return <div />; }
#[Deprecated]
#[C(persistent: true)]
function InASecondGroup() { return <div />; }
#[C(persistent: true)]
final class Layout {}
#[C]
function AfterAClass() { return <div />; }
"#,
        );

        let kinds: Vec<_> = f.functions.iter().map(|x| (x.name.as_str(), x.component_kind)).collect();
        assert_eq!(
            kinds,
            [("Aliased", Some(Kind::Function)), ("Qualified", Some(Kind::Function)), ("InAGroup", Some(Kind::Function)), ("InASecondGroup", Some(Kind::Function)), ("AfterAClass", Some(Kind::Template))]
        );
    }

    #[test]
    fn another_id_attribute_is_not_foreign() {
        // `Id` is a common short name: Doctrine marks the primary key of an entity with it.
        let f = scan_src("<?phem\nnamespace App;\nuse Doctrine\\ORM\\Mapping as ORM;\nuse Doctrine\\ORM\\Mapping\\Id;\nclass Product { #[ORM\\Id] public int $id; #[Id] public int $code; }\n");
        assert!(f.foreign_attrs.is_empty());
    }

    #[test]
    fn a_page_class_is_a_component() {
        let f = scan_src("<?phem\nnamespace App;\nuse Phem\\Attribute\\Page;\n#[Page('/')]\nfinal class Home { public function render() { return <p />; } }\n");
        assert!(f.classes[0].is_component, "#[Page] needs no #[Component]");
        assert_eq!((f.routes[0].attr, f.routes[0].is_component, f.routes[0].is_function), ("Page", true, false));
    }

    #[test]
    fn an_error_page_function_is_a_component() {
        let f = scan_src("<?phem\nnamespace App;\nuse Phem\\Attribute\\ErrorPage;\n#[ErrorPage(404)]\n#[ErrorPage(path: '/admin')]\nfunction NotFound() { return <p />; }\n#[ErrorPage]\nfinal class Broken {}\n");
        assert_eq!(f.functions[0].component_kind, Some(Kind::Template), "#[ErrorPage] needs no #[Component]");
        assert!(f.routes.is_empty(), "an error page has no route");
        let pages: Vec<_> = f.error_pages.iter().map(|e| (e.fqn.as_str(), e.is_function)).collect();
        assert_eq!(pages, [("App\\NotFound", true), ("App\\Broken", false)], "one declaration for the repeated #[ErrorPage]");
        assert!(!f.classes[0].is_component, "a class with #[ErrorPage] is not a component (E059)");
    }

    #[test]
    fn a_page_function_is_a_component() {
        let f = scan_src("<?phem\nnamespace App;\nuse Phem\\Attribute\\Page;\n#[Page('/a')]\n#[Page('/b', name: 'b')]\nfunction About() { return <p />; }\n#[Page('/c')]\nfunction Contact() { $to = 'me'; return <p>{{ to }}</p>; }\n");
        let kinds: Vec<_> = f.functions.iter().map(|x| x.component_kind).collect();
        assert_eq!(kinds, [Some(Kind::Template), Some(Kind::Function)], "#[Page] needs no #[Component]");
        let routes: Vec<_> = f.routes.iter().map(|r| (r.fqn.as_str(), r.attr, r.is_component, r.is_function)).collect();
        assert_eq!(routes, [("App\\About", "Page", true, true), ("App\\Contact", "Page", true, true)], "one route declaration for the repeated #[Page]");
    }

    #[test]
    fn class_component() {
        let f = scan_src(
            r#"<?phem
namespace App;
use Phem\Attribute\{Component, Prop, State};
#[Component]
final class Counter {
    #[Prop] public string $label = 'Clicked';
    #[State] public int $count = 0;
    public int $max = 3;
    private int $x;
    public function __construct(public readonly Clock $clock) {}
    public function increment(): void { $this->count++; }
    public function render() { return <button>{{ label }}</button>; }
}
"#,
        );

        let c = &f.classes[0];
        assert!(c.is_component);
        assert_eq!(c.fqn, "App\\Counter");
        let names: Vec<_> = c.props.iter().map(|p| (p.name.as_str(), p.is_public, p.is_state)).collect();
        assert_eq!(names, [("label", true, false), ("count", true, true), ("max", true, false), ("x", false, false), ("clock", true, false)]);
        let props = &crate::components(&f)[0].props;
        assert_eq!(props, &["label"], "only #[Prop] properties are props");
        assert_eq!(c.methods.len(), 3);
        assert_eq!(f.markup_scopes, vec![MarkupScope::Method(0, 2)]);
    }

    #[test]
    fn property_hooks_and_closure_defaults() {
        let f = scan_src(
            r#"<?phem
#[Component]
final class Form {
    private Form $form {
        get => $this->form ??= new Form();
    }
    public int $n = 1 { set => $this->n = $value; }
    private \Closure $f = static function () { return 1; };
    public function render() { return <div />; }
}
"#,
        );

        let c = &f.classes[0];
        let props: Vec<_> = c.props.iter().map(|p| p.name.as_str()).collect();
        assert_eq!(props, ["form", "n", "f"]);
        assert_eq!(c.props[1].default.as_deref(), Some("1"));
        assert_eq!(c.methods.len(), 1);
        assert_eq!(f.markup_scopes, vec![MarkupScope::Method(0, 0)]);
    }

    #[test]
    fn rest_props() {
        let f = scan_src(
            r#"<?phem
use Phem\Attribute\{Component, Prop, State};
#[Component]
final class Link {
    #[Prop] public string $label = '';
    #[Prop(rest: false)] public string $title = '';
    #[State, Prop(rest: true)] public array $attrs = [];
    #[Prop(true)] public array $more = [];
    #[State(rest: true)] public array $other = [];
    public function render() { return <a />; }
}
"#,
        );

        let rest: Vec<_> = f.classes[0].props.iter().map(|p| (p.name.as_str(), p.is_rest)).collect();
        assert_eq!(rest, [("label", false), ("title", false), ("attrs", true), ("more", true), ("other", false)]);
        let def = &crate::components(&f)[0];
        assert_eq!(def.props, ["label", "title"], "a rest prop is not a named prop");
        assert!(def.rest);
    }

    #[test]
    fn the_literal_value_of_a_case() {
        let value = |raw: &str| case_literal(raw);
        assert_eq!(value("'a'").as_deref(), Some("a"));
        assert_eq!(value("\"a\"").as_deref(), Some("a"));
        assert_eq!(value(r"'it\'s'").as_deref(), Some("it's"));
        assert_eq!(value(r"'a\\b'").as_deref(), Some(r"a\b"));
        assert_eq!(value("3").as_deref(), Some("3"));
        assert_eq!(value(" -1 ").as_deref(), Some("-1"));
        assert_eq!(value("-0").as_deref(), Some("0"));
        assert_eq!(value("03"), None);
        assert_eq!(value("\"a$b\""), None);
        assert_eq!(value("self::P"), None);
        assert_eq!(value("'a' . 'b'"), None);
        assert_eq!(value("-'a'"), None);
        assert_eq!(value("1.5"), None);
        assert_eq!(value(""), None);
    }
}
