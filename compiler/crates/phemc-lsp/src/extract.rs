//! Extract Component: the selected markup moves to a new function component in a new file of the
//! same directory and namespace, and a tag of the new component replaces it.
//!
//! Each variable that the markup reads from the code around it becomes a parameter, with its
//! type: a prop, a state, a property, a parameter, a local variable, or a `{% for %}` variable.
//! A handler of the class (`onClick={{ refresh }}`) becomes a `\Closure` parameter. The new
//! component gets the name `NewComponent` (or `NewComponent2`, ...), and the user renames it.

use crate::indent::{indent_at, kept_from, lines, width};
use crate::project::SymbolKind;
use crate::selection::{lists, Selected};
use crate::twig::{TwigEnv, TwigVar, VarSource};
use crate::types::Type;
use phemc_analyze::FileInfo;
use phemc_codegen::{free_vars, SCOPED_TAGS};
use phemc_syntax::markup::{AttrKind, Fragment, Node};
use phemc_syntax::Span;
use std::collections::BTreeMap;
use std::path::{Path, PathBuf};

/// The name of the new component, before the number that makes it unique.
const NAME: &str = "NewComponent";

/// The PHP types that a parameter can have as written.
const NATIVE: &[&str] = &["int", "float", "string", "bool", "array", "iterable", "object", "mixed", "callable", "null", "false", "true"];

/// The attributes that a tag can't pass as props: `key` is the key of a list item, and Phem gives
/// the content of the tag to `children`.
const RESERVED_PROPS: &[&str] = &["key", "children"];

pub struct Extraction {
    pub name: String,
    pub file: PathBuf,
    /// The text of the new file.
    pub text: String,
    /// The tag that replaces the selected markup.
    pub tag: String,
}

/// The extraction of the selected markup of `file`. `None` when the markup can't move: it has a
/// `{% set %}` whose variable the markup after it can read, or it reads a variable named `key` or
/// `children`, which the new tag can't pass.
pub fn extract(file: &Path, text: &str, info: &FileInfo, env: &TwigEnv, selected: &Selected) -> Option<Extraction> {
    if sets_after(&selected.nodes, info) {
        return None;
    }

    // The `key` of a list item goes to the new tag, where the list has it.
    let (content, key) = without_key(text, selected);
    let mut nodes = selected.nodes.clone();
    if let (Some(_), [Node::Element(e)]) = (&key, nodes.as_mut_slice()) {
        e.attrs.retain(|a| !matches!(&a.kind, AttrKind::Plain { name, .. } if name == "key"));
    }

    let root = Node::Fragment(Fragment { children: nodes, span: selected.span });
    let vars: Vec<(String, Option<TwigVar>)> = free_vars(info, &root).into_iter().map(|v| (v.name.clone(), env.variable(&v.name))).collect();
    if vars.iter().any(|(name, v)| v.is_some() && RESERVED_PROPS.contains(&name.as_str())) {
        return None;
    }

    // The imports of the file come first, so a type of the namespace can't take their names. A
    // name that is not a variable (a global Twig variable, an enum, a class) and a component
    // keep their import.
    let mut imports = Imports::new(&info.namespace);
    let mut tags = Vec::new();
    component_names(&root, &mut tags);
    for name in vars.iter().filter(|(_, v)| v.is_none()).map(|(n, _)| n).chain(&tags) {
        imports.keep(info, name);
    }

    // The parameters, in the order of their first use.
    let params: Vec<(String, String)> = vars.iter().filter_map(|(n, v)| Some((n.clone(), param_type(v.as_ref()?, file, info, &mut imports)))).collect();

    let name = unique_name(file, info, env);
    let nl = if text.contains("\r\n") { "\r\n" } else { "\n" };
    let signature = params.iter().map(|(n, ty)| format!("{ty} ${n}")).collect::<Vec<_>>().join(", ");
    let namespace = if info.namespace.is_empty() { String::new() } else { format!("namespace {};{nl}{nl}", info.namespace) };
    let body = body(text, selected, &root, &content, key.as_ref().map(|k| k.range), nl);
    let new_text = format!("<?phem{nl}{nl}{namespace}{}{nl}#[Component]{nl}function {name}({signature}): Node{nl}{{{nl}{body}{nl}}}{nl}", imports.lines(nl));

    let attrs: String = key.map(|k| k.text).into_iter().chain(params.iter().map(|(n, _)| format!("{n}={{{{ {n} }}}}"))).map(|a| format!(" {a}")).collect();
    let tag = format!("<{name}{attrs} />");
    let file = file.with_file_name(format!("{name}.phem"));

    Some(Extraction { name, file, text: new_text, tag })
}

/// A `{% set %}` of the nodes binds its variable after them: it is not in a Twig tag with its own
/// scope (`for`, `with`, ...) or in the content of a component. An element and the other tags
/// (`if`, `apply`) share the scope of their parent (see `phemc_codegen::free_vars`).
fn sets_after(nodes: &[Node], info: &FileInfo) -> bool {
    nodes.iter().any(|n| match n {
        Node::Tag(t) => t.name == "set",
        Node::Block(b) => b.name() == "set" || (!SCOPED_TAGS.contains(&b.name()) && b.branches.iter().any(|br| sets_after(&br.children, info))),
        Node::Element(e) => !(e.is_component() && !info.is_dynamic(&e.name)) && sets_after(&e.children, info),
        Node::Fragment(f) => sets_after(&f.children, info),
        _ => false,
    })
}

/// `NewComponent`, or `NewComponent2`, ...: a name that has no file in the directory, that the
/// file does not declare or import, and that the namespace has not.
fn unique_name(file: &Path, info: &FileInfo, env: &TwigEnv) -> String {
    let taken = |name: &str| {
        let lower = name.to_ascii_lowercase();
        let fqn = if info.namespace.is_empty() { name.to_string() } else { format!("{}\\{name}", info.namespace) };

        file.with_file_name(format!("{name}.phem")).exists()
            || info.class_uses.contains_key(&lower)
            || info.function_uses.contains_key(&lower)
            || info.functions.iter().any(|f| f.name.eq_ignore_ascii_case(name))
            || info.classes.iter().any(|c| c.name.eq_ignore_ascii_case(name))
            || env.scope.index.find(SymbolKind::Function, &fqn).is_some()
            || env.scope.index.find(SymbolKind::Class, &fqn).is_some()
    };

    (1..).map(|i| if i == 1 { NAME.to_string() } else { format!("{NAME}{i}") }).find(|n| !taken(n)).unwrap()
}

/// The type of a parameter: the class of the value, the native type as written, `array` for a
/// list, else `mixed`. A union or an intersection keeps all its types. Its class names resolve
/// in `file`, so a union that another file declares (a parent class) is `mixed`.
fn param_type(var: &TwigVar, file: &Path, info: &FileInfo, imports: &mut Imports) -> String {
    if var.kind == VarSource::Method {
        return "\\Closure".into();
    }

    let written = var.type_text.trim();
    let is_native = |t: &str| NATIVE.contains(&t.trim().to_ascii_lowercase().as_str());
    let sep = if written.contains('&') { '&' } else { '|' };
    let parts: Vec<&str> = written.trim_start_matches('?').split(sep).map(str::trim).collect();
    let classes = parts.iter().filter(|p| !is_native(p)).count();

    if !written.is_empty() && classes == 0 {
        return written.to_string();
    }

    if classes > 1 {
        if var.file != file || written.contains('(') {
            return "mixed".into();
        }

        let names: Vec<String> = parts.iter().map(|p| if is_native(p) { p.to_string() } else { imports.class(&info.resolve_class(p)) }).collect();

        return names.join(&sep.to_string());
    }

    if let Some(fqn) = var.ty.as_ref().and_then(|t| t.fqn.as_deref()) {
        let nullable = written.starts_with('?') || parts.iter().any(|p| p.eq_ignore_ascii_case("null"));
        let name = imports.class(fqn);

        return if nullable { format!("?{name}") } else { name };
    }

    match &var.ty {
        Some(Type { item: Some(_), .. }) | Some(Type { keys: Some(_), .. }) => "array".into(),
        _ => "mixed".into(),
    }
}

/// The `key` attribute of the selected root element: its text, and its range in the selected
/// markup with the white space before it.
struct Key {
    text: String,
    range: Span,
}

/// The selected markup without the `key` attribute of its root element, and the attribute.
fn without_key(text: &str, selected: &Selected) -> (String, Option<Key>) {
    let span = selected.span;
    let content = text[span.start..span.end].to_string();
    let [Node::Element(e)] = selected.nodes.as_slice() else { return (content, None) };
    let Some(attr) = e.attrs.iter().find(|a| matches!(&a.kind, AttrKind::Plain { name, .. } if name == "key")) else { return (content, None) };

    let range = Span::new(attr.span.start - attr.ws_before.len() - span.start, attr.span.end - span.start);
    let key = Key { text: text[attr.span.start..attr.span.end].to_string(), range };

    (format!("{}{}", &content[..range.start], &content[range.end..]), Some(key))
}

/// The `return` statement of the new component: the markup with the indent of the function, in
/// a fragment unless it is one element. A line whose white space is content keeps its indent.
fn body(text: &str, selected: &Selected, root: &Node, content: &str, removed: Option<Span>, nl: &str) -> String {
    let Node::Fragment(fragment) = root else { return String::new() };

    // The kept ranges, with offsets in `content`: the `key` is no longer in it.
    let kept: Vec<Span> = kept_from(&fragment.children, selected.span.start)
        .into_iter()
        .map(|k| match removed {
            Some(r) if k.start >= r.end => Span::new(k.start - r.len(), k.end - r.len()),
            _ => k,
        })
        .collect();
    let lines = lines(content, &kept);

    // The lines after the first one lose the indent of the markup.
    let before = indent_at(text, selected.span.start);
    let at_line_start = text[..selected.span.start - before.len()].ends_with('\n') || selected.span.start == before.len();
    let base = lines[1..]
        .iter()
        .filter(|l| l.moves && !l.text.trim().is_empty())
        .map(|l| width(l.text))
        .chain(at_line_start.then_some(before.len()))
        .min()
        .unwrap_or(0);

    let mut markup: Vec<(String, bool)> = lines
        .iter()
        .enumerate()
        .map(|(i, l)| match (i, l.moves) {
            (0, _) | (_, false) => (l.text.to_string(), l.moves),
            _ if l.text.trim().is_empty() => (String::new(), true),
            _ => (l.text.get(base..).unwrap_or(l.text).to_string(), true),
        })
        .collect();

    let nodes: Vec<&Node> = fragment.children.iter().filter(|n| !n.is_blank()).collect();
    if !matches!(nodes.as_slice(), [Node::Element(_) | Node::Fragment(_)]) {
        let inner = markup.into_iter().map(|(l, moves)| (if moves { indented(&l, "    ") } else { l }, moves));
        markup = std::iter::once(("<>".to_string(), true)).chain(inner).chain(std::iter::once(("</>".to_string(), true))).collect();
    }

    if markup.len() == 1 {
        return format!("    return {};", markup[0].0);
    }

    let lines: Vec<String> = markup.into_iter().map(|(l, moves)| if moves { indented(&l, "        ") } else { l }).collect();

    format!("    return ({nl}{}{nl}    );", lines.join(nl))
}

fn indented(line: &str, indent: &str) -> String {
    if line.trim().is_empty() {
        String::new()
    } else {
        format!("{indent}{line}")
    }
}

/// The names of the component tags of the markup, as written (`Card`, `Common\Card`).
fn component_names(node: &Node, out: &mut Vec<String>) {
    if let Node::Element(e) = node {
        if e.is_component() {
            out.push(e.name.split('.').next().unwrap_or(&e.name).to_string());
        }
    }

    for list in lists(node) {
        for n in list {
            component_names(n, out);
        }
    }
}

/// The `use` statements of the new file.
struct Imports {
    namespace: String,
    /// Alias → FQCN.
    classes: BTreeMap<String, String>,
    /// Alias → FQN.
    functions: BTreeMap<String, String>,
    /// The short names of the classes of the namespace that the file uses with no import.
    local: BTreeMap<String, String>,
}

impl Imports {
    fn new(namespace: &str) -> Self {
        let classes = BTreeMap::from([("Component".to_string(), "Phem\\Attribute\\Component".to_string()), ("Node".to_string(), "Phem\\Node".to_string())]);

        Imports { namespace: namespace.to_string(), classes, functions: BTreeMap::new(), local: BTreeMap::new() }
    }

    /// The name of a class in the new file: its short name, with an import when it is in another
    /// namespace. A short name that another class has gives the fully qualified name.
    fn class(&mut self, fqn: &str) -> String {
        let fqn = fqn.trim_start_matches('\\');
        let (ns, short) = fqn.rsplit_once('\\').unwrap_or(("", fqn));
        let other = self.classes.get(short).or_else(|| self.local.get(short));
        if let Some(other) = other {
            return if other == fqn { short.to_string() } else { format!("\\{fqn}") };
        }

        if ns == self.namespace {
            self.local.insert(short.to_string(), fqn.to_string());
        } else {
            self.classes.insert(short.to_string(), fqn.to_string());
        }

        short.to_string()
    }

    /// The import of the file for the first segment of `name`, if it has one.
    fn keep(&mut self, info: &FileInfo, name: &str) {
        if name.starts_with('\\') {
            return;
        }

        let first = name.split('\\').next().unwrap_or(name);
        let lower = first.to_ascii_lowercase();
        if let Some(fqn) = info.class_uses.get(&lower) {
            self.classes.entry(first.to_string()).or_insert_with(|| fqn.clone());
        } else if let Some(fqn) = info.function_uses.get(&lower) {
            self.functions.entry(first.to_string()).or_insert_with(|| fqn.clone());
        }
    }

    /// The `use` lines: the classes, then the functions, each block in the order of the names.
    fn lines(&self, nl: &str) -> String {
        let line = |keyword: &str, alias: &str, fqn: &str| {
            let short = fqn.rsplit('\\').next().unwrap_or(fqn);
            let alias = if short.eq_ignore_ascii_case(alias) { String::new() } else { format!(" as {alias}") };

            format!("use {keyword}{fqn}{alias};{nl}")
        };

        let mut classes: Vec<_> = self.classes.iter().collect();
        classes.sort_by(|a, b| a.1.to_ascii_lowercase().cmp(&b.1.to_ascii_lowercase()));
        let mut functions: Vec<_> = self.functions.iter().collect();
        functions.sort_by(|a, b| a.1.to_ascii_lowercase().cmp(&b.1.to_ascii_lowercase()));

        let mut out: String = classes.iter().map(|(a, f)| line("", a, f)).collect();
        if !functions.is_empty() {
            out.push_str(nl);
            out.extend(functions.iter().map(|(a, f)| line("function ", a, f)));
        }

        out
    }
}
