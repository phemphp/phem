//! A slot prop with markup is a slot tag: `<Card footer={{ <em>Saved</em> }} />` is
//! `<Card><Card.footer>{{ <em>Saved</em> }}</Card.footer></Card>`.
//!
//! The pass changes the markup trees once, before the checks and the lowering, so each walk of
//! the tree (the contexts, the variables, the feeds, `phem:error`, the slots) sees one form. Only
//! an `Html` slot of a known component becomes a tag. Markup in another prop stays in the
//! attribute, and the lowering reports E031 for it. The component of an open class can have props
//! that the compiler does not see, so its markup props also stay attributes.
//!
//! The check keeps the lexed files between two checks (see `crate::parse_cache`), so a file
//! that has no slot prop with markup stays shared: only a file with one is copied and changed.

use phemc_analyze::{is_inline, ComponentDef, FileInfo, Registry};
use phemc_syntax::markup::{AttrKind, AttrValue, Element, ExprPart, Node, Output};
use phemc_syntax::php::Lexed;
use phemc_syntax::Span;
use std::sync::Arc;

pub(crate) fn desugar(info: &FileInfo, reg: &Registry, lexed: &mut Arc<Lexed>) {
    if !lexed.markups.iter().any(|m| has_slot_props(info, reg, &m.root)) {
        return;
    }

    for m in &mut Arc::make_mut(lexed).markups {
        node(info, reg, &mut m.root);
    }
}

/// The tree has a tag that `node()` changes: the same walk, with no change.
fn has_slot_props(info: &FileInfo, reg: &Registry, n: &Node) -> bool {
    let markups = |parts: &[ExprPart]| parts.iter().any(|p| matches!(p, ExprPart::Markup(m) if has_slot_props(info, reg, m)));

    match n {
        Node::Element(e) => {
            let moved = e.is_component() && slot_def(info, reg, e).is_some_and(|def| e.attrs.iter().any(|a| is_slot_prop(def, &a.kind)));
            let in_attrs = e.attrs.iter().any(|a| matches!(&a.kind, AttrKind::Plain { value: AttrValue::Expr(x), .. } | AttrKind::Spread(x) if markups(&x.parts)));

            moved || in_attrs || e.children.iter().any(|c| has_slot_props(info, reg, c))
        }
        Node::Fragment(f) => f.children.iter().any(|c| has_slot_props(info, reg, c)),
        Node::Block(b) => b.branches.iter().flat_map(|br| &br.children).any(|c| has_slot_props(info, reg, c)),
        Node::Output(o) => markups(&o.expr.parts),
        _ => false,
    }
}

/// The component of a tag whose slot props can become tags: a known component, not open.
fn slot_def<'a>(info: &FileInfo, reg: &'a Registry, e: &Element) -> Option<&'a ComponentDef> {
    let fqcn = info.resolve_component(&e.name);

    reg.get(&fqcn).filter(|d| !d.open && !is_inline(&fqcn))
}

/// `name={{ <markup> }}` for an `Html` slot of the component.
fn is_slot_prop(def: &ComponentDef, kind: &AttrKind) -> bool {
    matches!(kind, AttrKind::Plain { name, value: AttrValue::Expr(x), .. } if x.has_markup() && def.slots.contains(name))
}

fn node(info: &FileInfo, reg: &Registry, n: &mut Node) {
    match n {
        Node::Element(e) => {
            if e.is_component() {
                move_slot_props(info, reg, e);
            }

            // Markup in the other attributes: its error comes from the lowering, but its tags
            // can have slot props too.
            for a in &mut e.attrs {
                if let AttrKind::Plain { value: AttrValue::Expr(x), .. } | AttrKind::Spread(x) = &mut a.kind {
                    markups(info, reg, &mut x.parts);
                }
            }

            for c in &mut e.children {
                node(info, reg, c);
            }
        }
        Node::Fragment(f) => {
            for c in &mut f.children {
                node(info, reg, c);
            }
        }
        Node::Block(b) => {
            for br in &mut b.branches {
                for c in &mut br.children {
                    node(info, reg, c);
                }
            }
        }
        Node::Output(o) => markups(info, reg, &mut o.expr.parts),
        _ => {}
    }
}

fn markups(info: &FileInfo, reg: &Registry, parts: &mut [ExprPart]) {
    for p in parts {
        if let ExprPart::Markup(m) = p {
            node(info, reg, m);
        }
    }
}

/// Moves each `name={{ <markup> }}` of an `Html` slot to a `<Tag.name>` child.
fn move_slot_props(info: &FileInfo, reg: &Registry, e: &mut Element) {
    let Some(def) = slot_def(info, reg, e) else { return };

    if !e.attrs.iter().any(|a| is_slot_prop(def, &a.kind)) {
        return;
    }

    // The newlines before a moved attribute go to the next attribute: the Twig tag keeps the line
    // count of the source tag.
    let mut kept = Vec::with_capacity(e.attrs.len());
    let mut carry = 0;
    for mut a in std::mem::take(&mut e.attrs) {
        if !is_slot_prop(def, &a.kind) {
            a.newlines_before += std::mem::take(&mut carry);
            kept.push(a);
            continue;
        }

        let AttrKind::Plain { name, name_span, value: AttrValue::Expr(x) } = a.kind else { unreachable!() };
        carry += a.newlines_before;

        // The `{{ ... }}` of the value.
        let span = Span::new(x.span.start.saturating_sub(2), x.span.end + 2);
        let output = Node::Output(Output { expr: x, span, raw: String::new() });
        e.children.push(Node::Element(Element {
            name: format!("{}.{name}", e.name),
            name_span,
            attrs: vec![],
            children: vec![output],
            self_closing: false,
            span: a.span,
            start_tag: a.span,
            from_prop: true,
            close_name_span: None,
        }));
    }

    e.attrs = kept;
}
