//! The rename of a function (a function component too), a class, a method, a property (a prop of
//! a class component too), a constant, an enum case, a prop of a function component, or a global
//! constant (`const` or `define()`) that a `.phem` file of the project declares. The edits change
//! the declaration and each name that the references engine resolves to it
//! ([`Usages::occurrences`]): tags, closing tags, slot tags, attributes, imports, PHP names, Twig
//! names, Twig handlers, and the `constant('...')` strings of the Twig code. A method changes
//! with the same method of its parent and child classes, and a page changes its default route
//! names in the Twig code.
//!
//! The declaration must be in a `.phem` file of the project. The rename changes its names in the
//! `.phem` and the `.php` files of the project, not in the files of a package. It does not change
//! a name in a string or a comment, except the string of a `constant('...')` call.
//!
//! A function or a class in a file with its name (`Card` in `Card.phem`) also renames its file,
//! when the file declares nothing else ([`Rename::file`]).

use crate::classes::{Found, Index, MemberKind};
use crate::complete::rel;
use crate::decl::{join_name, namespace_of, short_name, UseKind};
use crate::imports::imports_of;
use crate::project::{route_name, routes_of, SymbolKind};
use crate::references::{called_by_name, has_word, in_constant_call, in_twig_string, is_built_in, target_at, DeclKind, Declaration, Usages};
use crate::resolve::{symbol_at, Location};
use crate::stubs;
use crate::twig::declared_names;
use crate::types::resolve_name;
use std::collections::BTreeSet;
use std::path::{Path, PathBuf};

/// The declaration to rename, and the byte range of its name at the cursor.
#[derive(Clone, Debug, PartialEq)]
pub struct Target {
    pub declaration: Declaration,
    pub range: (usize, usize),
}

/// The new text of a byte range of a file.
#[derive(Clone, Debug, PartialEq)]
pub struct Edit {
    pub file: PathBuf,
    pub range: (usize, usize),
    pub text: String,
}

/// The edits of a rename, and the file that gets the new name.
#[derive(Clone, Debug, Default, PartialEq)]
pub struct Rename {
    pub edits: Vec<Edit>,
    pub file: Option<FileRename>,
}

/// A file that gets a new path.
#[derive(Clone, Debug, PartialEq)]
pub struct FileRename {
    pub old: PathBuf,
    pub new: PathBuf,
}

/// What a declaration declares.
enum Kind {
    Function { fqn: String, component: bool },
    Class { fqn: String, component: bool },
    /// A method of the class `class`.
    Method { class: String },
    /// A property of the class `class`, and its component when it is a prop or a slot.
    Property { class: String, component: Option<String> },
    /// A constant or an enum case of the class `class`.
    Constant { class: String },
    /// A prop or a slot of the function component `function`.
    Prop { function: String },
    /// A global constant: `const` or `define()`.
    GlobalConstant { fqn: String },
}

impl Kind {
    /// The component that has the declaration as a prop or a slot.
    fn component(&self) -> Option<&str> {
        match self {
            Kind::Property { component, .. } => component.as_deref(),
            Kind::Prop { function } => Some(function),
            _ => None,
        }
    }
}

/// A method declaration and its class.
struct MethodDecl {
    class: String,
    declaration: Declaration,
}

/// The declaration to rename at `offset` of the current source, or `None` when no declaration has
/// its name there (an HTML tag, a local variable, a Twig function). An error is a refusal, with
/// the message for the user.
pub fn prepare(index: &Index, offset: usize) -> Result<Option<Target>, String> {
    let text = index.current.text.as_str();
    let mut offset = offset.min(text.len());
    while !text.is_char_boundary(offset) {
        offset -= 1;
    }

    let range = word_at(text, offset);
    let word = &text[range.0..range.1];
    let Some(declaration) = target_at(index, offset).filter(|d| !is_built_in(d)) else {
        // A PHP built-in symbol has no declaration in the project.
        if symbol_at(index, offset).is_some_and(|s| s.built_in.is_some()) {
            return Err(format!("`{word}` is in PHP: the rename changes only the declarations of the `.phem` files of the project"));
        }

        return Ok(None);
    };

    // A route name goes to its page, but it is not the name of the page.
    if in_twig_string(text, range.0) && !in_constant_call(text, range.0) {
        return Ok(None);
    }

    // A tag of a replaced component goes to its replacement: the references engine does not
    // give it to the component.
    let components = index.project.components(&index.current.file, &index.current.parsed);
    let replaced = |replacement: &str, original: &str| Err(format!("`{replacement}` replaces `{original}` in the tags: the rename cannot change them"));
    if !word.eq_ignore_ascii_case(&declaration.name) {
        // The tag of a replaced component: the declaration is its replacement.
        let location = (Some(&declaration.location.file), Some(declaration.location.offset));
        let replacement = components.iter().find(|c| (c.file.as_ref(), c.offset) == location);
        if let Some((c, original)) = replacement.and_then(|c| Some((c, c.replaces.as_ref()?))).filter(|(_, o)| short_name(o).eq_ignore_ascii_case(word)) {
            return replaced(&c.fqn, original);
        }

        // Another name of the declaration: an alias. Else the name is not the cursor (`$this`,
        // a route name, a part of a namespace).
        let alias = index.current.parsed.uses.iter().flat_map(|u| &u.items).find(|i| i.alias.eq_ignore_ascii_case(word) && short_name(&i.fqn).eq_ignore_ascii_case(&declaration.name));

        return match alias {
            Some(item) => Err(format!("`{word}` is an alias of `{}`: change it in the `use` statement", item.fqn)),
            None => Ok(None),
        };
    }

    let Some(kind) = kind_of(index, &declaration) else { return Ok(None) };
    let file = &declaration.location.file;
    if is_outside(index, file) {
        return Err(format!("`{}` is {}: the rename changes only the declarations of the `.phem` files of the project", declaration.name, where_in(index, file)));
    }

    // A tag of a replaced component renders its replacement: also with its props.
    let owner = match &kind {
        Kind::Function { fqn, .. } | Kind::Class { fqn, .. } => Some(fqn.as_str()),
        _ => kind.component(),
    };

    if let Some(fqn) = owner {
        if let Some(replacement) = components.iter().find(|c| c.replaces.as_deref() == Some(fqn) && c.fqn != fqn) {
            return replaced(&replacement.fqn, fqn);
        }
    }

    // The content of a tag goes to the `children` slot by its name.
    if kind.component().is_some() && declaration.name == "children" {
        return Err("Phem gives the content of a tag to the `children` slot: it cannot have another name".into());
    }

    if let Kind::Method { class } = &kind {
        if called_by_name(&declaration.name) {
            return Err(format!("Phem and PHP call `{}()` by its name: it cannot have another name", declaration.name));
        }

        family(None, index, class, &declaration.name)?;
    }

    Ok(Some(Target { declaration, range }))
}

/// The rename of the declaration at `offset` of the current source to `new_name`: the edits, in
/// the order of the files, and the file that gets the new name. An error is a refusal, with the
/// message for the user.
pub fn rename(usages: &Usages, index: &Index, offset: usize, new_name: &str) -> Result<Rename, String> {
    let Some(Target { declaration, .. }) = prepare(index, offset)? else { return Err("no declaration has its name here".into()) };
    let Some(kind) = kind_of(index, &declaration) else { return Ok(Rename::default()) };
    check_name(new_name, &kind)?;
    if new_name == declaration.name {
        return Ok(Rename::default());
    }

    // The declarations that change: a method changes with its overrides.
    let methods = match &kind {
        Kind::Method { class } => family(Some(usages), index, class, &declaration.name)?,
        _ => vec![],
    };

    let targets: Vec<Declaration> = if methods.is_empty() { vec![declaration.clone()] } else { methods.iter().map(|m| m.declaration.clone()).collect() };
    let found = usages.occurrences(&targets);

    // The files with the new name after the rename: those of the usages and of the declarations.
    let files: Vec<&Path> = found.iter().flatten().map(|r| r.file.as_path()).chain(targets.iter().map(|t| t.location.file.as_path())).collect();
    if let Some(reason) = conflict(usages, index, &kind, &declaration, &methods, new_name, &files) {
        return Err(reason);
    }

    let mut edits = Vec::new();
    for (target, list) in targets.iter().zip(&found) {
        edits.push(Edit { file: target.location.file.clone(), range: target.range(), text: new_name.to_string() });
        edits.extend(list.iter().map(|r| Edit { file: r.file.clone(), range: r.range, text: new_name.to_string() }));
    }

    let mut file = None;
    if let Kind::Function { fqn, .. } | Kind::Class { fqn, .. } = &kind {
        edits.extend(route_edits(usages, &declaration, fqn, &join_name(namespace_of(fqn), new_name)));
        file = renamed_file(index, &declaration, new_name);
    }

    // A file of a package does not change. A `.php` file of the project changes.
    edits.retain(|e| index.project.package_file(&e.file).is_none());
    edits.sort_by(|a, b| (&a.file, a.range).cmp(&(&b.file, b.range)));
    edits.dedup();

    Ok(Rename { edits, file })
}

/// The new path of the file of a function or a class that gets the name `new_name`. The file must
/// have the name of the declaration (`Card.phem` for `Card`), as PSR-4 gives it, and declare no
/// other function, class or constant. `None` for another file, or when a file with the new name
/// exists already.
fn renamed_file(index: &Index, declaration: &Declaration, new_name: &str) -> Option<FileRename> {
    let old = &declaration.location.file;
    if old.file_stem()?.to_str()? != declaration.name {
        return None;
    }

    let parsed = &index.source(old)?.parsed;
    if parsed.functions.len() + parsed.classes.len() != 1 || !parsed.constants.is_empty() {
        return None;
    }

    // A change of the letter case only finds the same file on a file system that ignores the
    // case: only a directory entry with exactly the new name is another file.
    let name = format!("{new_name}.phem");
    let new = old.with_file_name(&name);
    let taken = if new_name.eq_ignore_ascii_case(&declaration.name) { has_entry(old.parent()?, &name) } else { new.exists() };
    if taken {
        return None;
    }

    Some(FileRename { old: old.clone(), new })
}

/// Whether a directory has an entry with exactly the name `name`, also on a file system that
/// ignores the case.
fn has_entry(dir: &Path, name: &str) -> bool {
    std::fs::read_dir(dir).is_ok_and(|entries| entries.flatten().any(|e| e.file_name() == name))
}

/// The byte range of the name (`[A-Za-z0-9_]+`) at `offset`.
fn word_at(text: &str, offset: usize) -> (usize, usize) {
    let t = text.as_bytes();
    let is_word = |c: &u8| c.is_ascii_alphanumeric() || *c == b'_';
    let before = t[..offset].iter().rev().take_while(|c| is_word(c)).count();
    let after = t[offset..].iter().take_while(|c| is_word(c)).count();

    (offset - before, offset + after)
}

/// Whether a file is not a `.phem` file of the project: a `.php` file, a file of a package, or a
/// PHP stub.
fn is_outside(index: &Index, file: &Path) -> bool {
    file.extension().is_none_or(|e| e != "phem") || index.project.package_file(file).is_some()
}

/// Where a declaration is, for an error: ``in `src/Foo.php` ``, or `in PHP` for a PHP built-in.
fn where_in(index: &Index, file: &Path) -> String {
    if stubs::is_stub(file) {
        return "in PHP".into();
    }

    format!("in `{}`", rel(index.root(), file))
}

fn kind_of(index: &Index, declaration: &Declaration) -> Option<Kind> {
    let source = index.source(&declaration.location.file)?;
    let parsed = &source.parsed;
    let offset = declaration.location.offset;
    let is_component = |fqn: &str| parsed.components.iter().any(|c| c.fqn == fqn);

    match declaration.kind {
        DeclKind::Function => parsed.functions.iter().find(|f| f.offset == offset).map(|f| Kind::Function { fqn: f.fqn.clone(), component: is_component(&f.fqn) }),
        DeclKind::Prop => parsed.functions.iter().find(|f| f.params.iter().any(|p| p.offset == offset)).map(|f| Kind::Prop { function: f.fqn.clone() }),
        DeclKind::Class => parsed.classes.iter().find(|c| c.offset == offset).map(|c| Kind::Class { fqn: c.fqn.clone(), component: is_component(&c.fqn) }),
        DeclKind::Method => parsed.classes.iter().find(|c| c.methods.iter().any(|m| m.offset == offset)).map(|c| Kind::Method { class: c.fqn.clone() }),
        DeclKind::Property => {
            let cls = parsed.classes.iter().find(|c| c.properties.iter().any(|p| p.offset == offset))?;
            let comp = parsed.components.iter().find(|c| c.fqn == cls.fqn);
            let name = &declaration.name;
            let prop = comp.filter(|c| c.props.iter().any(|p| p.name == *name) || c.slots.contains(name) || (name == "children" && c.children));

            Some(Kind::Property { class: cls.fqn.clone(), component: prop.map(|c| c.fqn.clone()) })
        }
        DeclKind::Constant | DeclKind::Case => {
            let cls = parsed.classes.iter().find(|c| c.constants.iter().any(|k| k.offset == offset))?;

            Some(Kind::Constant { class: cls.fqn.clone() })
        }
        DeclKind::GlobalConstant => parsed.constants.iter().find(|c| c.offset == offset).map(|c| Kind::GlobalConstant { fqn: c.fqn.clone() }),
    }
}

/// The new name is a PHP name. A component starts with an uppercase letter (a tag with a
/// lowercase letter is an HTML element), and a function or a class cannot have a reserved name
/// (E068 of the compiler).
fn check_name(new_name: &str, kind: &Kind) -> Result<(), String> {
    let is_name = new_name.starts_with(|c: char| c.is_ascii_alphabetic() || c == '_') && new_name.bytes().all(|c| c.is_ascii_alphanumeric() || c == b'_');
    if !is_name {
        return Err(format!("`{new_name}` is not a PHP name: use letters, digits and `_`, and no digit at the start"));
    }

    let (component, class) = match kind {
        Kind::Function { component, .. } => (*component, false),
        Kind::Class { component, .. } => (*component, true),
        Kind::Property { .. } | Kind::Prop { .. } if new_name == "this" => return Err("`$this` is a reserved variable of PHP".into()),
        Kind::Constant { .. } if new_name.eq_ignore_ascii_case("class") => return Err("`class` is a reserved name: `Name::class` is the name of the class".into()),
        Kind::GlobalConstant { .. } if ["true", "false", "null"].iter().any(|n| new_name.eq_ignore_ascii_case(n)) => return Err(format!("`{new_name}` is a reserved name of PHP")),
        _ => return Ok(()),
    };

    if component && !new_name.starts_with(|c: char| c.is_ascii_uppercase()) {
        return Err(format!("the name of a component starts with an uppercase letter: `<{new_name}>` is an HTML element"));
    }

    match phemc_analyze::reserved_name(new_name, class) {
        Some(reserved) => Err(format!("`{new_name}` is {reserved} of PHP")),
        None => Ok(()),
    }
}

/// The parent classes, the interfaces and the traits of a class, resolved.
fn parents(found: &Found) -> Vec<String> {
    let cls = found.class();

    cls.extends.iter().chain(&cls.implements).chain(&cls.traits).filter_map(|name| resolve_name(&found.source.parsed, name)).collect()
}

/// The declarations of the method `name` of `class` in its parent classes (also its interfaces
/// and its traits) and, with `usages`, in its child classes: an override stays an override. The
/// method goes from a class to its children, so a class without the method ends the search. An
/// error when a class outside the `.phem` files of the project declares the method.
fn family(usages: Option<&Usages>, index: &Index, class: &str, name: &str) -> Result<Vec<MethodDecl>, String> {
    let mut list: Vec<MethodDecl> = Vec::new();
    let mut seen: Vec<String> = Vec::new();
    let mut queue = vec![class.to_string()];
    while let Some(fqn) = queue.pop() {
        if seen.contains(&fqn.to_lowercase()) || index.member(&fqn, name, Some(MemberKind::Method)).is_none() {
            continue;
        }

        seen.push(fqn.to_lowercase());
        let Some(found) = index.find(SymbolKind::Class, &fqn) else { continue };
        let cls = found.class();
        if let Some(m) = cls.methods.iter().find(|m| m.name.eq_ignore_ascii_case(name)) {
            if is_outside(index, &found.source.file) {
                return Err(format!("`{}` declares `{}()` {}: the rename changes only the declarations of the `.phem` files of the project", cls.fqn, m.name, where_in(index, &found.source.file)));
            }

            let location = Location { file: found.source.file.clone(), offset: m.offset };
            list.push(MethodDecl { class: cls.fqn.clone(), declaration: Declaration { name: m.name.clone(), kind: DeclKind::Method, location } });
        }

        queue.extend(parents(&found));
        queue.extend(usages.into_iter().flat_map(|u| children(u, &cls.fqn)));
    }

    list.sort_by(|a, b| (&a.declaration.location.file, a.declaration.location.offset).cmp(&(&b.declaration.location.file, b.declaration.location.offset)));

    Ok(list)
}

/// The classes of the `.phem` and the `.php` files that extend, implement or use `fqn`. A class of
/// a `.php` file then refuses the rename (see [`family`]).
fn children(usages: &Usages, fqn: &str) -> Vec<String> {
    let mut list = Vec::new();
    for source in usages.sources_with(short_name(fqn)) {
        for cls in &source.parsed.classes {
            let mut names = cls.extends.iter().chain(&cls.implements).chain(&cls.traits);
            if names.any(|n| resolve_name(&source.parsed, n).is_some_and(|p| p.eq_ignore_ascii_case(fqn))) {
                list.push(cls.fqn.clone());
            }
        }
    }

    list
}

/// Why the new name is not free, or `None`. `methods` is the family of a method, and `files` are
/// the files of the usages and of the declarations.
fn conflict(usages: &Usages, index: &Index, kind: &Kind, declaration: &Declaration, methods: &[MethodDecl], new_name: &str, files: &[&Path]) -> Option<String> {
    let (fqn, use_kind, component) = match kind {
        Kind::Function { fqn, component } => (fqn, UseKind::Function, *component),
        Kind::Class { fqn, component } => (fqn, UseKind::Class, *component),
        Kind::Method { .. } => return method_conflict(usages, index, declaration, methods, new_name),
        Kind::Property { class, .. } => {
            if let Some(m) = index.member(class, new_name, Some(MemberKind::Property)) {
                return Some(format!("`{}` already has a property `${}`", m.owner, m.name));
            }

            // The markup of the class reads the property by its name.
            let source = index.source(&declaration.location.file)?;
            let cls = source.parsed.classes.iter().find(|c| c.fqn == *class)?;
            let body = &source.text[cls.body_start.unwrap_or(cls.offset)..cls.end.min(source.text.len())];

            return twig_conflict(body, class, new_name);
        }
        Kind::Constant { class } => {
            // The same constant with other letter cases.
            let other = index.member(class, new_name, Some(MemberKind::Constant)).filter(|m| (Location { file: m.file.clone(), offset: m.offset }) != declaration.location)?;

            return Some(format!("`{}` already has a {} `{}`", other.owner, if other.enum_case { "case" } else { "constant" }, other.name));
        }
        Kind::Prop { function } => return prop_conflict(index, declaration, function, new_name),
        Kind::GlobalConstant { fqn } => return constant_conflict(index, declaration, fqn, new_name, files),
    };

    // The namespace has a function or a class with the new name.
    let namespace = namespace_of(fqn);
    let new_fqn = join_name(namespace, new_name);
    for (symbol, what) in [(SymbolKind::Function, "function"), (SymbolKind::Class, "class")] {
        let Some(found) = index.find(symbol, &new_fqn) else { continue };
        let offset = if symbol == SymbolKind::Function { found.function().offset } else { found.class().offset };
        if (Location { file: found.source.file.clone(), offset }) != declaration.location {
            return Some(format!("`{new_fqn}` is already a {what}"));
        }
    }

    // A tag takes a function import, then a class import, then the namespace: for a component,
    // a symbol of the other kind with the new name also changes the tags.
    let kinds: &[(UseKind, SymbolKind)] = match (component, use_kind) {
        (true, _) => &[(UseKind::Function, SymbolKind::Function), (UseKind::Class, SymbolKind::Class)],
        (false, UseKind::Function) => &[(UseKind::Function, SymbolKind::Function)],
        (false, _) => &[(UseKind::Class, SymbolKind::Class)],
    };

    // A file with the new name has another symbol with this name: an import, or a symbol of its
    // namespace that it uses.
    let files: BTreeSet<&Path> = files.iter().copied().collect();
    for source in files.into_iter().filter_map(|f| index.source(f)) {
        let parsed = &source.parsed;
        let file = rel(index.root(), &source.file);
        let imported = kinds.iter().flat_map(|(kind, _)| imports_of(parsed, *kind)).find(|i| i.alias.eq_ignore_ascii_case(new_name) && !i.fqn.eq_ignore_ascii_case(fqn));
        if let Some(other) = imported {
            return Some(format!("`{file}` imports another `{}`: `{}`", other.alias, other.fqn));
        }

        if parsed.namespace.eq_ignore_ascii_case(namespace) || !has_word(&source.text, new_name) {
            continue;
        }

        let other = join_name(&parsed.namespace, new_name);
        if kinds.iter().any(|(_, symbol)| index.find(*symbol, &other).is_some()) {
            return Some(format!("`{file}` uses another `{new_name}`: `{other}`"));
        }
    }

    None
}

/// Why a global constant cannot get the new name. The names of the constants have case, so
/// `LIMIT` and `limit` are two constants. The new name is not free when:
///
/// - the namespace, `vendor/` or PHP has a constant with the new name at another place;
/// - a file with a usage imports another constant with the new name as its alias;
/// - a file with a usage in another namespace has the new name, and its namespace has a constant
///   with the new name: an unqualified name goes to it.
fn constant_conflict(index: &Index, declaration: &Declaration, fqn: &str, new_name: &str, files: &[&Path]) -> Option<String> {
    let namespace = namespace_of(fqn);
    let new_fqn = join_name(namespace, new_name);
    let declared = |fqn: &str| index.project.file_of(SymbolKind::Const, fqn).or_else(|| stubs::file_of(SymbolKind::Const, fqn));

    if let Some(file) = declared(&new_fqn) {
        let offset = index.source(&file).and_then(|s| s.parsed.constants.iter().find(|c| c.fqn == new_fqn).map(|c| c.offset));
        if (file.as_path(), offset) != (declaration.location.file.as_path(), Some(declaration.location.offset)) {
            return Some(format!("`{new_fqn}` is already a constant"));
        }
    }

    // A name without a namespace falls back to the global constant: after the rename, the
    // `{new_name}` of the namespace and of each import takes its place (`PHP_EOL`).
    if !namespace.is_empty() && declared(new_name).is_some() {
        return Some(format!("`{new_name}` is a global constant: its names would get `{new_fqn}`"));
    }

    let files: BTreeSet<&Path> = files.iter().copied().collect();
    for source in files.into_iter().filter_map(|f| index.source(f)) {
        let parsed = &source.parsed;
        let file = rel(index.root(), &source.file);

        if let Some(other) = imports_of(parsed, UseKind::Const).find(|i| i.alias == new_name && i.fqn != fqn) {
            return Some(format!("`{file}` imports another `{}`: `{}`", other.alias, other.fqn));
        }

        if parsed.namespace.eq_ignore_ascii_case(namespace) || !has_word(&source.text, new_name) {
            continue;
        }

        let other = join_name(&parsed.namespace, new_name);
        if declared(&other).is_some() {
            return Some(format!("`{file}` uses another `{new_name}`: `{other}`"));
        }
    }

    None
}

/// Why a class of the family of a method cannot get a method with the new name: the class, a
/// parent class or a child class has one already.
fn method_conflict(usages: &Usages, index: &Index, declaration: &Declaration, methods: &[MethodDecl], new_name: &str) -> Option<String> {
    // The same name with other letter cases is the same method for PHP.
    if new_name.eq_ignore_ascii_case(&declaration.name) {
        return None;
    }

    for method in methods {
        if let Some(other) = index.member(&method.class, new_name, Some(MemberKind::Method)) {
            return Some(format!("`{}` already has a method `{}()`", other.owner, other.name));
        }
    }

    // A child class that gets the method of the family, with its own method with the new name.
    for source in usages.sources_with(new_name) {
        for cls in source.parsed.classes.iter().filter(|c| c.methods.iter().any(|m| m.name.eq_ignore_ascii_case(new_name))) {
            let inherited = index.member(&cls.fqn, &declaration.name, Some(MemberKind::Method));
            if inherited.is_some_and(|m| methods.iter().any(|f| f.declaration.location == Location { file: m.file.clone(), offset: m.offset })) {
                return Some(format!("`{}` already has a method `{new_name}()`", cls.fqn));
            }
        }
    }

    None
}

/// Why a function component cannot get a parameter with the new name: it has a parameter or a
/// variable with this name already.
fn prop_conflict(index: &Index, declaration: &Declaration, function: &str, new_name: &str) -> Option<String> {
    let source = index.source(&declaration.location.file)?;
    let f = source.parsed.functions.iter().find(|f| f.fqn == function)?;
    let short = short_name(function);
    if f.params.iter().any(|p| p.name == new_name) {
        return Some(format!("`{short}()` already has a parameter `${new_name}`"));
    }

    // A variable of the body: `$new_name`, not `$new_names`.
    let (start, end) = f.body?;
    let body = &source.text[start..end];
    let variable = format!("${new_name}");
    let used = body.match_indices(&variable).any(|(i, _)| !body[i + variable.len()..].starts_with(|c: char| c.is_ascii_alphanumeric() || c == '_'));

    if used {
        return Some(format!("`{short}()` already has a variable `${new_name}`"));
    }

    twig_conflict(body, &format!("{short}()"), new_name)
}

/// Why the markup of `owner` cannot read a prop or a property with the new name: its Twig code
/// declares a variable with this name, which hides the prop in its block.
fn twig_conflict(body: &str, owner: &str, new_name: &str) -> Option<String> {
    declared_names(body).contains(new_name).then(|| format!("`{owner}` already has a Twig variable `{new_name}`: it hides the new name in the markup"))
}

/// The edits of the default route names of a page in the Twig code: `path('app_ui_teampage')`,
/// when the page `fqn` gets the name `new_fqn`. A route with a `name:` argument keeps its name.
pub(crate) fn route_edits(usages: &Usages, declaration: &Declaration, fqn: &str, new_fqn: &str) -> Vec<Edit> {
    let file = &declaration.location.file;
    let Some(source) = usages.sources().iter().find(|s| s.file == *file) else { return vec![] };
    let old_base = route_name(fqn);
    let new_base = route_name(new_fqn);

    let mut edits = Vec::new();
    for route in routes_of(&source.parsed, file).iter().filter(|r| r.default_name && r.fqn == fqn) {
        // The second route of a page has a number: `app_ui_teampage_1`.
        let Some(suffix) = route.name.strip_prefix(&old_base) else { continue };
        let text = format!("{new_base}{suffix}");
        edits.extend(usages.route_names(declaration, &route.name).into_iter().map(|r| Edit { file: r.file, range: r.range, text: text.clone() }));
    }

    edits
}

#[cfg(test)]
mod tests {
    use super::has_entry;

    #[test]
    fn an_entry_has_exactly_the_name() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("Card.phem"), "").unwrap();

        assert!(has_entry(&dir, "Card.phem"));
        assert!(!has_entry(&dir, "CARD.phem"), "the same file on a file system that ignores the case");

        // On a file system with the case, `CARD.phem` is another file.
        std::fs::write(dir.join("CARD.phem"), "").unwrap();
        let entries = std::fs::read_dir(&dir).unwrap().count();
        assert_eq!(has_entry(&dir, "CARD.phem"), entries == 2);

        std::fs::remove_dir_all(dir).unwrap();
    }
}
