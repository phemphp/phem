//! The references of a declaration: the tags of a component, the calls of a function, the calls
//! and the Twig handlers of a method, the PHP names, the Twig names and the attributes of a
//! property (a prop too), a constant and an enum case, and the PHP names and the `constant('...')`
//! strings of the Twig code of a global constant, in the `.phem` and the `.php` files of a
//! project. Each name with the name of the declaration is a candidate: it is a reference when the
//! resolver of the definition ([`symbol_at`]) resolves it to the declaration.
//!
//! A PHP built-in function, class, member or constant has its declaration in the PHP stubs: its
//! references are the names in the project that resolve to it.
//!
//! The rename uses the same search for each name in the code ([`Usages::occurrences`]): an import,
//! a closing tag and a slot tag also have the name.

use crate::classes::{Index, Source};
use crate::decl::{short_name, Parsed};
use crate::project::{routes_of, Project};
use crate::resolve::{is_constant_call, symbol_at, Location, Symbol};
use crate::scanner::{scan, Context};
use crate::stubs;
use std::collections::HashMap;
use std::path::{Path, PathBuf};
use std::rc::Rc;

/// What a declaration declares.
#[derive(Clone, Copy, Debug, PartialEq)]
pub enum DeclKind {
    /// A function, a function component too.
    Function,
    Class,
    Method,
    /// A property of a class: a prop, a slot and a state of a class component too.
    Property,
    /// A constant of a class.
    Constant,
    /// A case of an enum.
    Case,
    /// A parameter of a function component: a prop or a slot.
    Prop,
    /// A global constant: `const` or `define()`.
    GlobalConstant,
}

/// A declaration of a function, a class, a method, a property, a constant, an enum case, a prop
/// of a function component, or a global constant.
#[derive(Clone, Debug, PartialEq)]
pub struct Declaration {
    pub name: String,
    pub kind: DeclKind,
    /// The place of the declaration: the place that the resolver gives. For a property and a
    /// parameter, it is the `$` before the name.
    pub location: Location,
}

impl Declaration {
    /// The byte range of the name, without the `$` of a variable.
    pub fn range(&self) -> (usize, usize) {
        let start = self.location.offset + usize::from(matches!(self.kind, DeclKind::Property | DeclKind::Prop));

        (start, start + self.name.len())
    }
}

/// A name that resolves to a declaration.
#[derive(Clone, Debug, PartialEq)]
pub struct Reference {
    pub file: PathBuf,
    pub range: (usize, usize),
}

/// The declarations of a parsed file, in the order of the file.
pub fn declarations(parsed: &Parsed, file: &Path) -> Vec<Declaration> {
    let at = |name: &str, kind, offset| Declaration { name: name.to_string(), kind, location: Location { file: file.to_path_buf(), offset } };

    let mut list: Vec<Declaration> = Vec::new();
    for f in &parsed.functions {
        list.push(at(&f.name, DeclKind::Function, f.offset));

        // The props and the slots of a function component.
        let Some(comp) = parsed.components.iter().find(|c| c.fqn == f.fqn) else { continue };
        let props = f.params.iter().filter(|p| comp.props.iter().any(|prop| prop.name == p.name) || comp.slots.contains(&p.name) || (p.name == "children" && comp.children));
        list.extend(props.map(|p| at(&p.name, DeclKind::Prop, p.offset)));
    }

    for cls in &parsed.classes {
        list.push(at(&cls.name, DeclKind::Class, cls.offset));
        list.extend(cls.methods.iter().map(|m| at(&m.name, DeclKind::Method, m.offset)));
        list.extend(cls.properties.iter().map(|p| at(&p.name, DeclKind::Property, p.offset)));
        list.extend(cls.constants.iter().map(|c| at(&c.name, if c.is_case { DeclKind::Case } else { DeclKind::Constant }, c.offset)));
    }

    list.extend(parsed.constants.iter().map(|c| at(short_name(&c.fqn), DeclKind::GlobalConstant, c.offset)));

    list.sort_by_key(|d| d.location.offset);
    list
}

/// The declarations that get a usage count: the functions, the classes and the methods. A page
/// has no count (the router renders it), and `render()` and the magic methods have no count
/// (Phem and PHP call them).
pub fn counted(parsed: &Parsed, file: &Path) -> Vec<Declaration> {
    let pages: Vec<String> = routes_of(parsed, file).into_iter().map(|r| r.fqn).collect();
    let page_offsets: Vec<usize> = parsed
        .functions
        .iter()
        .map(|f| (&f.fqn, f.offset))
        .chain(parsed.classes.iter().map(|c| (&c.fqn, c.offset)))
        .filter(|(fqn, _)| pages.contains(fqn))
        .map(|(_, offset)| offset)
        .collect();

    declarations(parsed, file)
        .into_iter()
        .filter(|d| matches!(d.kind, DeclKind::Function | DeclKind::Class | DeclKind::Method))
        .filter(|d| !page_offsets.contains(&d.location.offset) && !called_by_name(&d.name))
        .collect()
}

/// Whether Phem or PHP calls a method by its name: `render()` and the magic methods
/// (`__construct()`, `__toString()`).
pub fn called_by_name(name: &str) -> bool {
    name.eq_ignore_ascii_case("render") || name.starts_with("__")
}

/// The declaration with its name at `offset` of a parsed file.
pub fn declaration_at(parsed: &Parsed, file: &Path, offset: usize) -> Option<Declaration> {
    declarations(parsed, file).into_iter().find(|d| (d.range().0..=d.range().1).contains(&offset))
}

/// The declaration at `offset` of the current source: the declaration with its name there, or
/// the declaration of the symbol there. The declaration of a PHP built-in symbol is in its stub
/// file: see [`is_built_in`].
pub fn target_at(index: &Index, offset: usize) -> Option<Declaration> {
    let current = &index.current;
    if let Some(d) = declaration_at(&current.parsed, &current.file, offset) {
        return Some(d);
    }

    let location = declared_at(symbol_at(index, offset)?)?;
    let source = index.source(&location.file)?;

    declarations(&source.parsed, &location.file).into_iter().find(|d| d.location == location)
}

/// The declaration of a symbol: in the project, or in the PHP stubs for a built-in symbol.
fn declared_at(symbol: Symbol) -> Option<Location> {
    symbol.location.or(symbol.built_in)
}

/// Whether a declaration is a PHP built-in symbol. Its file is a stub, not a file on disk, so it
/// never goes to the editor.
pub fn is_built_in(declaration: &Declaration) -> bool {
    stubs::is_stub(&declaration.location.file)
}

/// The sources of a project, where the references are: the `.phem` files, and the `.php` files
/// that have the name of a declaration.
pub struct Usages<'p> {
    project: &'p Project,
    sources: Vec<Rc<Source>>,
    open: Rc<HashMap<PathBuf, Rc<Source>>>,
}

impl<'p> Usages<'p> {
    /// The `.phem` files of the project. The `open` texts replace the files on disk.
    pub fn load(project: &'p Project, open: &HashMap<PathBuf, String>) -> Self {
        let sources: Vec<Rc<Source>> = project
            .phem
            .keys()
            .filter_map(|file| {
                let text = match open.get(file) {
                    Some(t) => t.clone(),
                    None => std::fs::read_to_string(file).ok()?,
                };

                Some(Source::new(file.clone(), text))
            })
            .collect();

        Self::new(project, sources)
    }

    pub fn new(project: &'p Project, mut sources: Vec<Rc<Source>>) -> Self {
        sources.sort_by(|a, b| a.file.cmp(&b.file));
        let open = Rc::new(sources.iter().map(|s| (s.file.clone(), s.clone())).collect());

        Usages { project, sources, open }
    }

    /// The index of a request on one of the sources.
    pub fn index(&self, file: &Path) -> Option<Index<'p>> {
        let source = self.open.get(file)?;

        Some(Index::new(self.project, source.clone()).with_open(self.open.clone()))
    }

    /// The `.phem` sources, in the order of the files.
    pub fn sources(&self) -> &[Rc<Source>] {
        &self.sources
    }

    /// The `.phem` sources, then the `.php` files that have the word `name` (in any letter case).
    pub fn sources_with(&self, name: &str) -> Vec<Rc<Source>> {
        let names = HashMap::from([(name.to_ascii_lowercase(), vec![])]);

        self.sources.iter().cloned().chain(self.php_sources(&names)).collect()
    }

    /// The references of each declaration: in the `.phem` files, then in the `.php` files, each
    /// in the order of the files.
    pub fn find(&self, targets: &[Declaration]) -> Vec<Vec<Reference>> {
        let words: Vec<(&str, &Location)> = targets.iter().map(|t| (t.name.as_str(), &t.location)).collect();

        self.search(&words, is_usage).into_iter().map(|list| list.into_iter().map(|m| Reference { file: m.file, range: m.symbol }).collect()).collect()
    }

    /// Each name that resolves to each declaration, in the order of [`Usages::find`]: also in an import,
    /// a closing tag and a slot tag. The range is the word with the name of the declaration, so a
    /// qualified name (`\App\Ui\Common\Layout`) has only its last part. A route name
    /// (`path('login')`) is not a name of its page: see [`in_twig_string`]. The string of a
    /// `constant('...')` call is the name of a global constant: see [`in_constant_call`].
    pub fn occurrences(&self, targets: &[Declaration]) -> Vec<Vec<Reference>> {
        let words: Vec<(&str, &Location)> = targets.iter().map(|t| (t.name.as_str(), &t.location)).collect();

        self.search(&words, |source, start, _| is_name_occurrence(&source.text, start)).into_iter().map(|list| list.into_iter().map(|m| Reference { file: m.file, range: m.word }).collect()).collect()
    }

    /// Each name in the source of `file` that resolves to the declaration, as in
    /// [`Usages::occurrences`]. The search reads only this source.
    pub fn occurrences_in(&self, file: &Path, target: &Declaration) -> Vec<Reference> {
        let Some(source) = self.open.get(file) else { return Vec::new() };
        let words = [(target.name.as_str(), &target.location)];

        self.search_in(std::iter::once(source.clone()), &words, |source, start, _| is_name_occurrence(&source.text, start))
            .remove(0)
            .into_iter()
            .map(|m| Reference { file: m.file, range: m.word })
            .collect()
    }

    /// The route names in the Twig code (`path('app_ui_teampage')`) that are the route `name` of
    /// the page `target`.
    pub fn route_names(&self, target: &Declaration, name: &str) -> Vec<Reference> {
        let exact = |source: &Source, start: usize, end: usize| &source.text[start..end] == name;

        self.search(&[(name, &target.location)], exact).remove(0).into_iter().map(|m| Reference { file: m.file, range: m.word }).collect()
    }

    /// The words of the sources that resolve to a location, for each pair of a word and a
    /// location: in the `.phem` files, then in the `.php` files. `candidate` filters the words
    /// before the resolver runs: it gets the source and the byte range of the word.
    fn search(&self, words: &[(&str, &Location)], candidate: impl Fn(&Source, usize, usize) -> bool) -> Vec<Vec<Match>> {
        let names = names_of(words);

        self.search_in(self.sources.iter().cloned().chain(self.php_sources(&names)), words, candidate)
    }

    /// The words of `sources` that resolve to a location, as in [`Usages::search`].
    fn search_in(&self, sources: impl Iterator<Item = Rc<Source>>, words: &[(&str, &Location)], candidate: impl Fn(&Source, usize, usize) -> bool) -> Vec<Vec<Match>> {
        let mut found = vec![Vec::new(); words.len()];
        let names = names_of(words);

        for source in sources {
            let index = Index::new(self.project, source.clone()).with_open(self.open.clone());
            for (start, end) in words_of(&source.text) {
                let Some(list) = names.get(&source.text[start..end].to_ascii_lowercase()) else { continue };
                if !candidate(&source, start, end) {
                    continue;
                }

                let Some(symbol) = symbol_at(&index, start) else { continue };
                let range = symbol.range;
                let Some(location) = declared_at(symbol) else { continue };
                for &i in list.iter().filter(|&&i| *words[i].1 == location) {
                    found[i].push(Match { file: source.file.clone(), word: (start, end), symbol: range });
                }
            }
        }

        found
    }

    /// The `.php` files of the project with one of the `names` (in lower case), in the order of
    /// the files. The search parses only these files: most `.php` files do not have the name.
    fn php_sources<'a>(&'a self, names: &'a HashMap<String, Vec<usize>>) -> impl Iterator<Item = Rc<Source>> + 'a {
        self.project.php.iter().filter_map(move |file| {
            let text = std::fs::read_to_string(file).ok()?.to_ascii_lowercase();
            if !names.keys().any(|name| text.contains(name.as_str())) {
                return None;
            }

            self.project.classes.source(file)
        })
    }
}

/// The indexes of the words, by the word in lower case.
fn names_of(words: &[(&str, &Location)]) -> HashMap<String, Vec<usize>> {
    let mut names: HashMap<String, Vec<usize>> = HashMap::new();
    for (i, (word, _)) in words.iter().enumerate() {
        names.entry(word.to_ascii_lowercase()).or_default().push(i);
    }

    names
}

/// Whether `offset` of a text is in a string of the Twig code. The resolver gives the page of a
/// route name there, and the route name is not the name of the page.
pub fn in_twig_string(text: &str, offset: usize) -> bool {
    matches!(scan(&text[..offset]).context, Some(Context::Twig(ctx)) if ctx.quote.is_some())
}

/// Whether `offset` of a text is in the string of a `constant('...')` call of the Twig code: the
/// fully qualified name of a global constant.
pub fn in_constant_call(text: &str, offset: usize) -> bool {
    matches!(scan(&text[..offset]).context, Some(Context::Twig(ctx)) if ctx.quote.is_some_and(|q| is_constant_call(&text[ctx.start..q])))
}

/// Whether a word at `offset` of a text can be a name of a declaration: not in a string of the
/// Twig code, except in the string of a `constant('...')` call.
fn is_name_occurrence(text: &str, offset: usize) -> bool {
    !in_twig_string(text, offset) || in_constant_call(text, offset)
}

/// Whether a text has the word `name`, in any letter case.
pub fn has_word(text: &str, name: &str) -> bool {
    words_of(text).into_iter().any(|(start, end)| text[start..end].eq_ignore_ascii_case(name))
}

/// A word that resolves to a location: its byte range, and the range of the symbol that the
/// resolver gives (the whole of a qualified name).
#[derive(Clone)]
struct Match {
    file: PathBuf,
    word: (usize, usize),
    symbol: (usize, usize),
}

/// The byte ranges of the names (`[A-Za-z_][A-Za-z0-9_]*`) of a text.
pub fn words_of(text: &str) -> Vec<(usize, usize)> {
    let t = text.as_bytes();
    let is_word = |c: u8| c.is_ascii_alphanumeric() || c == b'_';

    let mut list = Vec::new();
    let mut i = 0;
    while i < t.len() {
        if !is_word(t[i]) {
            i += 1;
            continue;
        }

        let start = i;
        while i < t.len() && is_word(t[i]) {
            i += 1;
        }

        if !t[start].is_ascii_digit() {
            list.push((start, i));
        }
    }

    list
}

/// Whether a name is a usage. An import, a closing tag (`</Name>`, `</Name.slot>`), and the
/// component part of a slot tag (`<Name.slot>`) are not usages: they go with a usage, or they
/// only make a usage possible. The slot part of an opening slot tag is a usage of the slot.
fn is_usage(source: &Source, start: usize, end: usize) -> bool {
    let t = source.text.as_bytes();
    if source.parsed.uses.iter().any(|u| u.start <= start && end <= u.end) {
        return false;
    }

    // The start of a qualified name: `\App\Ui\Common\Card`.
    let name_start = start - t[..start].iter().rev().take_while(|&&c| c.is_ascii_alphanumeric() || c == b'_' || c == b'\\').count();
    let before = &t[..name_start];
    if before.ends_with(b"</") {
        return false;
    }

    // The slot part of a closing slot tag: `</Layout.footer>`.
    if before.ends_with(b".") {
        let tag = name_start - 1 - before[..name_start - 1].iter().rev().take_while(|&&c| c.is_ascii_alphanumeric() || c == b'_' || c == b'\\').count();
        if t[..tag].ends_with(b"</") {
            return false;
        }
    }

    let slot = t.get(end) == Some(&b'.');

    !(before.ends_with(b"<") && slot)
}
