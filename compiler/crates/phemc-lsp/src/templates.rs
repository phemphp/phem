//! The `@template` names of a function or a method, bound from the arguments of a call.
//! `@param class-string<T> $class` binds `T` to the class of `Foo::class`, and `@param T $value`
//! binds `T` to the type of the value.

use crate::decl::Param;
use crate::types::{to_type, Binding, Type, TypeCtx};
use phemc_syntax::doc::{DocTags, DocTemplate};

/// A parameter that binds a `@template` name.
#[derive(Clone, Debug, PartialEq)]
pub struct TemplateParam {
    pub template: String,
    /// The position of the parameter.
    pub position: usize,
    pub name: String,
    /// `class-string<T>`: the argument is a class name (`Foo::class`), not a value.
    pub class_string: bool,
}

/// An argument of a call.
#[derive(Clone, Debug, Default)]
pub struct Arg {
    /// The name of a named argument (`className: Foo::class`).
    pub name: Option<String>,
    /// The type of the value.
    pub ty: Option<Type>,
    /// The class of a `Foo::class` argument.
    pub class: Option<Type>,
}

/// The types of the `@template` names of a function or a method, before a call binds them: each
/// type has the name, and its bound (`@template T of Model`) as its class.
pub fn placeholders(templates: &[DocTemplate], ctx: &TypeCtx) -> Vec<Binding> {
    templates
        .iter()
        .map(|t| Binding { name: t.name.clone(), ty: Some(Type { template: Some(t.name.clone()), ..to_type(&t.bound, ctx).unwrap_or_default() }) })
        .collect()
}

/// The parameters that bind a `@template` name of the docblock: `@param T $value`,
/// `@param class-string<T> $class`, also with `null` (`?T`, `T|null`).
pub fn params(tags: &DocTags, params: &[Param]) -> Vec<TemplateParam> {
    if tags.templates.is_empty() {
        return vec![];
    }

    let is_template = |name: &str| tags.templates.iter().any(|t| t.name == name);
    let mut list = Vec::new();
    for (position, p) in params.iter().enumerate().filter(|(_, p)| !p.variadic) {
        let text = tags.param(&p.name).unwrap_or(&p.ty);
        for part in text.trim_start_matches('?').split('|').map(str::trim) {
            let class = part.strip_prefix("class-string<").and_then(|r| r.strip_suffix('>')).map(str::trim);
            let (template, class_string) = match class {
                Some(c) => (c, true),
                None => (part, false),
            };

            if is_template(template) {
                list.push(TemplateParam { template: template.to_string(), position, name: p.name.clone(), class_string });
                break;
            }
        }
    }

    list
}

/// The types of the `@template` names, from the arguments of a call. A name with no argument
/// keeps its bound.
pub fn bind(params: &[TemplateParam], args: &[Arg]) -> Vec<(String, Type)> {
    let mut types: Vec<(String, Type)> = Vec::new();
    for p in params {
        if types.iter().any(|(name, _)| *name == p.template) {
            continue;
        }

        // A named argument, else the argument at the position (before the named arguments).
        let arg = args.iter().find(|a| a.name.as_deref() == Some(p.name.as_str())).or_else(|| args.get(p.position).filter(|a| a.name.is_none()));
        let ty = arg.and_then(|a| if p.class_string { a.class.clone() } else { a.ty.clone() });
        if let Some(ty) = ty {
            types.push((p.template.clone(), ty));
        }
    }

    types
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::decl::parse;
    use phemc_syntax::doc::doc_tags;

    #[test]
    fn binds_the_template_names_from_the_arguments() {
        let parsed = parse("<?php\nclass R { /**\n * @template T of object\n * @template U\n * @param class-string<T> $class\n * @param ?U $value\n */\n public function get(string $class, mixed $value = null, int ...$rest) {} }\n");
        let method = &parsed.classes[0].methods[0];
        let tags = doc_tags(&method.doc);

        let ps = params(&tags, &method.params);
        assert_eq!(ps.iter().map(|p| (p.template.as_str(), p.position, p.class_string)).collect::<Vec<_>>(), [("T", 0, true), ("U", 1, false)]);

        let foo = Type::class("Foo");
        let bar = Type::class("Bar");
        let args = [Arg { class: Some(foo.clone()), ..Default::default() }, Arg { ty: Some(bar.clone()), ..Default::default() }];
        assert_eq!(bind(&ps, &args), [("T".to_string(), foo.clone()), ("U".to_string(), bar.clone())]);

        let named = [Arg { name: Some("value".into()), ty: Some(bar.clone()), ..Default::default() }];
        assert_eq!(bind(&ps, &named), [("U".to_string(), bar)], "a named argument, and no class for T");
    }
}
