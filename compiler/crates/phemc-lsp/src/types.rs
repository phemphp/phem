//! PHP types for the editor: native types, docblock types, and name resolution.

use crate::decl::{Parsed, UseKind};
use crate::imports::imports_of;

/// A resolved type. The value is not known when a field is `None`.
#[derive(Clone, Debug, Default, PartialEq)]
pub struct Type {
    /// An object of a class.
    pub fqn: Option<String>,
    /// The items of a list (`array`, `iterable`), or of an iterable class (`Collection<int, Foo>`).
    pub item: Option<Box<Type>>,
    /// An array shape: the keys of an array literal.
    pub keys: Option<Vec<Key>>,
    /// The type arguments of a generic class (`Box<Foo>`). They bind the `@template` names of
    /// the class.
    pub args: Vec<Option<Type>>,
    /// The `@template` name of a function or a method that gives this type. The other fields are
    /// the bound of the name, until the arguments of a call bind it (see [`Type::bind`]).
    pub template: Option<String>,
}

#[derive(Clone, Debug, PartialEq)]
pub struct Key {
    pub name: String,
    pub offset: Option<usize>,
    pub ty: Option<Type>,
    pub doc: Option<&'static str>,
}

impl Type {
    pub fn class(fqn: impl Into<String>) -> Self {
        Type { fqn: Some(fqn.into()), ..Default::default() }
    }

    pub fn list(item: Option<Type>) -> Self {
        Type { item: item.map(Box::new), ..Default::default() }
    }

    pub fn item(&self) -> Option<Type> {
        self.item.as_deref().cloned()
    }

    /// The type where the `@template` names of a call have their types: `EntityRepository<T>`
    /// with `T` = `Foo` gives `EntityRepository<Foo>`.
    pub fn bind(&self, types: &[(String, Type)]) -> Type {
        if let Some((_, t)) = self.template.as_ref().and_then(|n| types.iter().find(|(name, _)| name == n)) {
            return t.clone();
        }

        Type {
            item: self.item.as_ref().map(|i| Box::new(i.bind(types))),
            args: self.args.iter().map(|a| a.as_ref().map(|a| a.bind(types))).collect(),
            ..self.clone()
        }
    }
}

const BUILTIN: &[&str] = &[
    "int", "integer", "float", "double", "string", "bool", "boolean", "array", "mixed", "void", "null", "false", "true", "callable",
    "iterable", "object", "never", "resource", "scalar", "numeric", "list", "non-empty-list", "non-empty-array", "array-key",
    "class-string", "non-empty-string", "positive-int", "negative-int", "non-negative-int", "literal-string", "callable-string",
];
const ITERABLE: &[&str] = &["array", "list", "non-empty-list", "non-empty-array", "iterable"];

pub fn is_builtin(name: &str) -> bool {
    BUILTIN.contains(&name.to_ascii_lowercase().as_str())
}

/// The type of a `@template` name in a class: the type argument of the child class
/// (`@extends Base<Foo>`), else the bound (`@template T of Foo`). `None` when neither gives a
/// class.
#[derive(Clone, Debug, PartialEq)]
pub struct Binding {
    pub name: String,
    pub ty: Option<Type>,
}

/// The context of a type in a declaration: the file, the class for `self`, the class for
/// `static` and `$this` (the called class; `self` when it is not set), the parent class, and the
/// `@template` names of the class.
#[derive(Clone, Copy)]
pub struct TypeCtx<'a> {
    pub parsed: &'a Parsed,
    pub self_: Option<&'a str>,
    pub static_: Option<&'a str>,
    pub parent: Option<&'a str>,
    pub templates: &'a [Binding],
}

impl<'a> TypeCtx<'a> {
    pub fn file(parsed: &'a Parsed) -> Self {
        TypeCtx { parsed, self_: None, static_: None, parent: None, templates: &[] }
    }
}

/// Splits `a|b<c|d>|e` at the top level.
pub fn split_top(ty: &str, seps: &[char]) -> Vec<String> {
    let mut parts = Vec::new();
    let mut depth = 0i32;
    let mut start = 0;
    for (i, c) in ty.char_indices() {
        match c {
            '<' | '(' | '{' => depth += 1,
            '>' | ')' | '}' => depth -= 1,
            _ if depth == 0 && seps.contains(&c) => {
                parts.push(ty[start..i].trim().to_string());
                start = i + c.len_utf8();
            }
            _ => {}
        }
    }

    parts.push(ty[start..].trim().to_string());
    parts.retain(|p| !p.is_empty());
    parts
}

/// The base name and the generic arguments of `Foo<A, B>`.
fn generic(part: &str) -> (&str, Vec<String>) {
    match part.find('<') {
        Some(lt) if part.ends_with('>') => (&part[..lt], split_top(&part[lt + 1..part.len() - 1], &[','])),
        _ => (part, vec![]),
    }
}

/// The fully qualified name of a class name in a file. `\Foo` is a fully qualified name.
pub fn resolve_name(parsed: &Parsed, name: &str) -> Option<String> {
    if name.is_empty() {
        return None;
    }

    if let Some(fqn) = name.strip_prefix('\\') {
        return Some(fqn.to_string());
    }

    if is_builtin(name) {
        return None;
    }

    let (first, rest) = match name.split_once('\\') {
        Some((f, r)) => (f, Some(r)),
        None => (name, None),
    };

    if let Some(imported) = imports_of(parsed, UseKind::Class).find(|i| i.alias.eq_ignore_ascii_case(first)) {
        return Some(match rest {
            Some(r) => format!("{}\\{r}", imported.fqn),
            None => imported.fqn.clone(),
        });
    }

    Some(crate::decl::join_name(&parsed.namespace, name))
}

fn word_is(s: &str, words: &[&str]) -> bool {
    words.iter().any(|w| s.eq_ignore_ascii_case(w))
}

/// Turns a type string into a resolved type.
pub fn to_type(ty: &str, ctx: &TypeCtx) -> Option<Type> {
    let ty = ty.trim();
    if ty.is_empty() {
        return None;
    }

    // A conditional type: ($a is Foo ? A : B). Use the last branch.
    if ty.starts_with('(') && ty.ends_with(')') && is_conditional(&ty[1..ty.len() - 1]) {
        let branches = split_top(&ty[1..ty.len() - 1], &[':']);
        return if branches.len() > 1 { to_type(branches.last().unwrap(), ctx) } else { None };
    }

    let parts = split_top(ty.strip_prefix('?').unwrap_or(ty), &['|', '&']);
    for part in &parts {
        let part = part.strip_prefix('(').unwrap_or(part);
        let part = part.strip_suffix(')').unwrap_or(part);
        let part = part.strip_prefix('?').unwrap_or(part);
        if word_is(part, &["null", "false", "true", "void", "never", "mixed"]) {
            continue;
        }

        if let Some(item) = part.strip_suffix("[]") {
            return Some(Type::list(to_type(item, ctx)));
        }

        let (base, args) = generic(part);
        if word_is(base, ITERABLE) {
            if let Some(last) = args.last() {
                return Some(Type::list(to_type(last, ctx)));
            }
            continue;
        }

        // A @template name is never a class.
        if let Some(b) = ctx.templates.iter().find(|b| args.is_empty() && b.name == base) {
            match &b.ty {
                Some(t) => return Some(t.clone()),
                None => continue,
            }
        }

        let fqn = if base.eq_ignore_ascii_case("self") {
            ctx.self_.map(str::to_string)
        } else if base.eq_ignore_ascii_case("static") || base.eq_ignore_ascii_case("$this") {
            ctx.static_.or(ctx.self_).map(str::to_string)
        } else if base.eq_ignore_ascii_case("parent") {
            ctx.parent.map(str::to_string)
        } else {
            let named = base.trim_start_matches('\\').chars().next().is_some_and(|c| c.is_ascii_alphabetic() || c == '_');
            if base.starts_with("array{") || is_builtin(base) || !named {
                continue;
            }

            resolve_name(ctx.parsed, base)
        };

        // `Collection<int, Foo>`: the items are the last argument.
        let args: Vec<Option<Type>> = args.iter().map(|a| to_type(a, ctx)).collect();

        return fqn.map(|fqn| Type { item: args.last().cloned().flatten().map(Box::new), args, ..Type::class(fqn) });
    }

    None
}

/// The class and the type arguments of a generic type: `Base<int, Foo>` → `Base`, `[None, Foo]`.
pub fn generic_ref(ty: &str, ctx: &TypeCtx) -> Option<(String, Vec<Option<Type>>)> {
    let (base, args) = generic(ty.trim());
    let fqn = resolve_name(ctx.parsed, base)?;

    Some((fqn, args.iter().map(|a| to_type(a, ctx)).collect()))
}

/// `$a is Foo ? A : B`
fn is_conditional(inner: &str) -> bool {
    let inner = inner.trim_start();
    let Some(rest) = inner.strip_prefix('$') else { return false };
    // A length in bytes: a name can have letters that are not ASCII (`$café`).
    let name_len: usize = rest.chars().take_while(|c| c.is_alphanumeric() || *c == '_').map(char::len_utf8).sum();
    let rest = &rest[name_len..];
    name_len > 0 && rest.starts_with(char::is_whitespace) && rest.trim_start().starts_with("is") && rest.trim_start()[2..].starts_with(char::is_whitespace)
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::decl::parse;

    #[test]
    fn resolves_types() {
        let parsed = parse("<?php\nnamespace App;\nuse Foo\\Bar;\n");
        let ctx = TypeCtx { parsed: &parsed, self_: Some("App\\Me"), static_: None, parent: None, templates: &[] };
        assert_eq!(to_type("?Bar", &ctx), Some(Type::class("Foo\\Bar")));
        assert_eq!(to_type("Baz|null", &ctx), Some(Type::class("App\\Baz")));
        assert_eq!(to_type("list<Bar>", &ctx), Some(Type::list(Some(Type::class("Foo\\Bar")))));
        assert_eq!(to_type("Bar[]", &ctx), Some(Type::list(Some(Type::class("Foo\\Bar")))));
        assert_eq!(to_type("static", &ctx), Some(Type::class("App\\Me")));
        assert_eq!(to_type("($id is int ? Bar : list<Bar>)", &ctx), Some(Type::list(Some(Type::class("Foo\\Bar")))));
        assert_eq!(to_type("int", &ctx), None);
        assert_eq!(to_type("array{a: int}", &ctx), None);
        // A name with letters that are not ASCII: the length of the name is in bytes.
        assert_eq!(to_type("($café is int ? Bar : list<Bar>)", &ctx), Some(Type::list(Some(Type::class("Foo\\Bar")))));
    }

    #[test]
    fn resolves_the_template_names() {
        let parsed = parse("<?php\nnamespace App;\nuse Foo\\Bar;\n");
        let templates = [Binding { name: "T".into(), ty: Some(Type::class("Foo\\Bar")) }, Binding { name: "U".into(), ty: None }];
        let ctx = TypeCtx { templates: &templates, ..TypeCtx::file(&parsed) };
        assert_eq!(to_type("?T", &ctx), Some(Type::class("Foo\\Bar")));
        assert_eq!(to_type("list<T>", &ctx), Some(Type::list(Some(Type::class("Foo\\Bar")))));
        assert_eq!(to_type("U", &ctx), None, "an unbound name is not the class App\\U");
        assert_eq!(to_type("U|Bar", &ctx), Some(Type::class("Foo\\Bar")));
        assert_eq!(generic_ref("Base<int, T>", &ctx), Some(("App\\Base".into(), vec![None, Some(Type::class("Foo\\Bar"))])));
    }

}
