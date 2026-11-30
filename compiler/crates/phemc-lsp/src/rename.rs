//! The rename of a function (a function component too), a class, or a method that a `.phem` file
//! of the project declares. The edits change the declaration and each name that the references
//! engine resolves to it ([`Usages::occurrences`]): tags, closing tags, slot tags, imports, PHP
//! names and Twig handlers. A method changes with the same method of its parent and child
//! classes, and a page changes its default route names in the Twig code.
//!
//! The rename changes only `.phem` files. It does not change a name in a string or a comment, and
//! it does not rename a file.

use crate::classes::{Found, Index, MemberKind};
use crate::complete::rel;
use crate::decl::{join_name, namespace_of, short_name, UseKind};
use crate::imports::imports_of;
use crate::project::{route_name, routes_of, SymbolKind};
use crate::references::{called_by_name, has_word, in_twig_string, target_at, Declaration, Usages};
use crate::resolve::Location;
use crate::types::resolve_name;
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

/// What a declaration declares.
enum Kind {
    Function { fqn: String, component: bool },
    Class { fqn: String, component: bool },
    /// A method of the class `class`.
    Method { class: String },
}

/// A method declaration and its class.
struct MethodDecl {
    class: String,
    declaration: Declaration,
}

/// The declaration to rename at `offset` of the current source, or `None` when no declaration has
/// its name there (a prop, a slot, an HTML tag, a variable). An error is a refusal, with the
/// message for the user.
pub fn prepare(index: &Index, offset: usize) -> Result<Option<Target>, String> {
    let text = index.current.text.as_str();
    let mut offset = offset.min(text.len());
    while !text.is_char_boundary(offset) {
        offset -= 1;
    }

    let Some(declaration) = target_at(index, offset) else { return Ok(None) };
    let range = word_at(text, offset);
    let word = &text[range.0..range.1];

    // A route name goes to its page, but it is not the name of the page.
    if in_twig_string(text, range.0) {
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
        return Err(format!("`{}` is in `{}`: the rename changes only the `.phem` files of the project", declaration.name, rel(index.root(), file)));
    }

    if let Kind::Function { fqn, .. } | Kind::Class { fqn, .. } = &kind {
        if let Some(replacement) = components.iter().find(|c| c.replaces.as_deref() == Some(fqn.as_str()) && c.fqn != *fqn) {
            return replaced(&replacement.fqn, fqn);
        }
    }

    if let Kind::Method { class } = &kind {
        if called_by_name(&declaration.name) {
            return Err(format!("Phem and PHP call `{}()` by its name: it cannot have another name", declaration.name));
        }

        family(None, index, class, &declaration.name)?;
    }

    Ok(Some(Target { declaration, range }))
}

/// The edits that rename the declaration at `offset` of the current source to `new_name`, in the
/// order of the files. An error is a refusal, with the message for the user.
pub fn edits(usages: &Usages, index: &Index, offset: usize, new_name: &str) -> Result<Vec<Edit>, String> {
    let Some(Target { declaration, .. }) = prepare(index, offset)? else { return Err("no function, class or method has its name here".into()) };
    let Some(kind) = kind_of(index, &declaration) else { return Ok(vec![]) };
    check_name(new_name, &kind)?;
    if new_name == declaration.name {
        return Ok(vec![]);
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

    if let Kind::Function { fqn, .. } | Kind::Class { fqn, .. } = &kind {
        edits.extend(route_edits(usages, &declaration, fqn, new_name));
    }

    // A file of a package does not change.
    edits.retain(|e| !is_outside(index, &e.file));
    edits.sort_by(|a, b| (&a.file, a.range).cmp(&(&b.file, b.range)));
    edits.dedup();

    Ok(edits)
}

/// The byte range of the name (`[A-Za-z0-9_]+`) at `offset`.
fn word_at(text: &str, offset: usize) -> (usize, usize) {
    let t = text.as_bytes();
    let is_word = |c: &u8| c.is_ascii_alphanumeric() || *c == b'_';
    let before = t[..offset].iter().rev().take_while(|c| is_word(c)).count();
    let after = t[offset..].iter().take_while(|c| is_word(c)).count();

    (offset - before, offset + after)
}

/// Whether a file is not a `.phem` file of the project: a `.php` file, or a file of a package.
fn is_outside(index: &Index, file: &Path) -> bool {
    file.extension().is_none_or(|e| e != "phem") || index.project.package_file(file).is_some()
}

fn kind_of(index: &Index, declaration: &Declaration) -> Option<Kind> {
    let source = index.source(&declaration.location.file)?;
    let parsed = &source.parsed;
    let offset = declaration.location.offset;
    let is_component = |fqn: &str| parsed.components.iter().any(|c| c.fqn == fqn);

    if let Some(f) = parsed.functions.iter().find(|f| f.offset == offset) {
        return Some(Kind::Function { fqn: f.fqn.clone(), component: is_component(&f.fqn) });
    }

    for cls in &parsed.classes {
        if cls.offset == offset {
            return Some(Kind::Class { fqn: cls.fqn.clone(), component: is_component(&cls.fqn) });
        }

        if cls.methods.iter().any(|m| m.offset == offset) {
            return Some(Kind::Method { class: cls.fqn.clone() });
        }
    }

    None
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
        Kind::Method { .. } => return Ok(()),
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
                return Err(format!("`{}` declares `{}()` in `{}`: the rename changes only the `.phem` files of the project", cls.fqn, m.name, rel(index.root(), &found.source.file)));
            }

            let location = Location { file: found.source.file.clone(), offset: m.offset };
            list.push(MethodDecl { class: cls.fqn.clone(), declaration: Declaration { name: m.name.clone(), location } });
        }

        queue.extend(parents(&found));
        queue.extend(usages.into_iter().flat_map(|u| children(u, &cls.fqn)));
    }

    list.sort_by(|a, b| (&a.declaration.location.file, a.declaration.location.offset).cmp(&(&b.declaration.location.file, b.declaration.location.offset)));

    Ok(list)
}

/// The classes of the `.phem` sources that extend, implement or use `fqn`.
fn children(usages: &Usages, fqn: &str) -> Vec<String> {
    let mut list = Vec::new();
    for source in usages.sources() {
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
    for source in usages.sources().iter().filter(|s| files.contains(&s.file.as_path())) {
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
    for source in usages.sources() {
        for cls in source.parsed.classes.iter().filter(|c| c.methods.iter().any(|m| m.name.eq_ignore_ascii_case(new_name))) {
            let inherited = index.member(&cls.fqn, &declaration.name, Some(MemberKind::Method));
            if inherited.is_some_and(|m| methods.iter().any(|f| f.declaration.location == Location { file: m.file.clone(), offset: m.offset })) {
                return Some(format!("`{}` already has a method `{new_name}()`", cls.fqn));
            }
        }
    }

    None
}

/// The edits of the default route names of a page in the Twig code: `path('app_ui_teampage')`.
/// A route with a `name:` argument keeps its name.
fn route_edits(usages: &Usages, declaration: &Declaration, fqn: &str, new_name: &str) -> Vec<Edit> {
    let file = &declaration.location.file;
    let Some(source) = usages.sources().iter().find(|s| s.file == *file) else { return vec![] };
    let old_base = route_name(fqn);
    let new_base = route_name(&join_name(namespace_of(fqn), new_name));

    let mut edits = Vec::new();
    for route in routes_of(&source.parsed, file).iter().filter(|r| r.default_name && r.fqn == fqn) {
        // The second route of a page has a number: `app_ui_teampage_1`.
        let Some(suffix) = route.name.strip_prefix(&old_base) else { continue };
        let text = format!("{new_base}{suffix}");
        edits.extend(usages.route_names(declaration, &route.name).into_iter().map(|r| Edit { file: r.file, range: r.range, text: text.clone() }));
    }

    edits
}
