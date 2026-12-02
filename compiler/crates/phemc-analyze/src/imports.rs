//! The `use` imports that a file does not use. A name is used when the PHP code, a PHPDoc tag, a
//! component tag or the Twig code of a markup has it. The check counts too many usages, never
//! too few: a word that only looks like the name (a variable of Twig, a word of a PHPDoc tag)
//! keeps the import. A wrong "unused" hint is worse, because its quick fix breaks the file.

use crate::FileInfo;
use phemc_syntax::markup::{AttrKind, AttrValue, ExprPart, Node, StrPart, TwigExpr};
use phemc_syntax::php::{Lexed, TokKind};
use std::collections::HashSet;

/// The unused imports of the file, as (statement index, item index) in `FileInfo::imports`.
pub fn unused_imports(src: &str, lexed: &Lexed, info: &FileInfo) -> Vec<(usize, usize)> {
    let used = used_names(src, lexed, info);

    let mut out = Vec::new();
    for (d, decl) in info.imports.iter().enumerate() {
        for (i, item) in decl.items.iter().enumerate() {
            if !used.contains(&item.name().to_ascii_lowercase()) {
                out.push((d, i));
            }
        }
    }

    out
}

/// The lowercase first segments of the names that the file uses, outside its `use` statements.
fn used_names(src: &str, lexed: &Lexed, info: &FileInfo) -> HashSet<String> {
    let in_import = |offset: usize| info.imports.iter().any(|d| d.span.start <= offset && offset < d.span.end);

    let mut used = HashSet::new();
    let mut prev = "";
    for t in &lexed.tokens {
        if in_import(t.span.start) {
            continue;
        }

        match t.kind {
            TokKind::Ident => {
                let text = t.text(src);

                // A member (`$a->card`, `A::card`) or the name of the namespace is not an import.
                if !matches!(prev, "->" | "?->" | "::") && !prev.eq_ignore_ascii_case("namespace") {
                    add(&mut used, text);
                }
            }
            TokKind::Comment => {
                // The types of the PHPDoc tags: `@var list<Card> $cards`.
                for line in t.text(src).lines().filter(|l| l.contains('@')) {
                    words(line, &mut used);
                }
            }
            TokKind::Markup(m) => node(&lexed.markups[m].root, &mut used),
            _ => {}
        }

        if !t.is_trivia() {
            prev = t.text(src);
        }
    }

    used
}

/// Adds the first segment of a name. A fully qualified name (`\App\Card`) uses no import.
fn add(used: &mut HashSet<String>, name: &str) {
    if name.starts_with('\\') || name.is_empty() {
        return;
    }

    let first = name.split(['\\', '.']).next().unwrap_or(name);
    used.insert(first.to_ascii_lowercase());
}

/// Adds each name of a text: PHPDoc or Twig code.
fn words(text: &str, used: &mut HashSet<String>) {
    let is_word = |c: char| c.is_ascii_alphanumeric() || c == '_' || c == '\\' || !c.is_ascii();
    for w in text.split(|c: char| !is_word(c)) {
        if !w.starts_with(|c: char| c.is_ascii_digit()) {
            add(used, w);
        }
    }
}

fn node(n: &Node, used: &mut HashSet<String>) {
    match n {
        Node::Element(e) => {
            // `<Card>`, `<Ui\Card>` and the slot tag `<Card.footer>`.
            add(used, &e.name);

            for a in &e.attrs {
                match &a.kind {
                    AttrKind::Spread(x) | AttrKind::Plain { value: AttrValue::Expr(x), .. } => expr(x, used),
                    AttrKind::Plain { value: AttrValue::Quoted { parts, .. }, .. } => {
                        for p in parts {
                            if let StrPart::Expr(x) = p {
                                expr(x, used);
                            }
                        }
                    }
                    AttrKind::Plain { value: AttrValue::None, .. } => {}
                }
            }

            e.children.iter().for_each(|c| node(c, used));
        }
        Node::Fragment(f) => f.children.iter().for_each(|c| node(c, used)),
        Node::Output(o) => expr(&o.expr, used),
        Node::Tag(t) => words(&t.head, used),
        Node::Block(b) => {
            for br in &b.branches {
                words(&br.tag.head, used);
                br.children.iter().for_each(|c| node(c, used));
            }
        }
        Node::Text(_) | Node::HtmlComment(_) | Node::Verbatim(_) | Node::TwigComment(_) => {}
    }
}

fn expr(x: &TwigExpr, used: &mut HashSet<String>) {
    for p in &x.parts {
        match p {
            ExprPart::Code(c) => words(c, used),
            ExprPart::Markup(m) => node(m, used),
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use phemc_syntax::php::lex;

    /// The names of the unused imports of `src`.
    fn unused(src: &str) -> Vec<String> {
        let lexed = lex(src).unwrap();
        let info = crate::scan("a.phem", src, &lexed);

        unused_imports(src, &lexed, &info).into_iter().map(|(d, i)| info.imports[d].items[i].name().to_string()).collect()
    }

    #[test]
    fn finds_the_imports_that_the_file_does_not_use() {
        let src = "<?phem\nnamespace App\\Ui;\n\nuse App\\Ui\\Card;\nuse Phem\\Node;\nuse function App\\Ui\\Common\\{Layout, Avatar as Pic};\nuse const App\\LIMIT;\n\nfunction Home(): Node\n{\n    return <Layout />;\n}\n";
        assert_eq!(unused(src), ["Card", "Pic", "LIMIT"]);
    }

    #[test]
    fn a_name_in_the_php_code_is_a_usage() {
        let src = "<?phem\nnamespace App;\n\nuse A\\Attr;\nuse A\\Type;\nuse A\\Made;\nuse A\\Statics;\nuse A\\Checked;\nuse function A\\helper;\nuse const A\\LIMIT;\nuse A\\Sub;\n\n#[Attr]\nfunction f(?Type $t, $x)\n{\n    $m = new Made();\n    $s = Statics::create(LIMIT);\n    $ok = $x instanceof Checked;\n    helper();\n    $y = new Sub\\Thing();\n}\n";
        assert!(unused(src).is_empty(), "{:?}", unused(src));
    }

    #[test]
    fn a_member_a_namespace_and_a_qualified_name_are_not_usages() {
        let src = "<?phem\nnamespace App\\Card;\n\nuse A\\Card;\nuse A\\Title;\nuse A\\Other;\n\nfunction f($x)\n{\n    $x->title();\n    $x::Title;\n    new \\Other();\n}\n";
        assert_eq!(unused(src), ["Card", "Title", "Other"]);
    }

    #[test]
    fn a_phpdoc_tag_is_a_usage() {
        let src = "<?phem\nnamespace App;\n\nuse A\\Card;\nuse A\\Err;\nuse A\\Prose;\n\n/**\n * Prose words do not count.\n * @param list<Card> $cards\n * @throws Err\n */\nfunction f($cards) {}\n";
        assert_eq!(unused(src), ["Prose"]);
    }

    #[test]
    fn a_tag_and_the_twig_code_of_the_markup_are_usages() {
        let src = "<?phem\nnamespace App;\n\nuse A\\Card;\nuse A\\Ui;\nuse A\\TeamPage;\nuse A\\Status;\nuse A\\Inner;\nuse A\\Label;\nuse A\\Unused;\n\nfunction f()\n{\n    return (\n        <Card href={{ path(TeamPage) }}>\n            <Card.footer>{% for s in Status.cases %}{{ s }}{% endfor %}</Card.footer>\n            <Ui\\Panel title=\"{{ Label.text }}\">{{ ok ? <Inner /> : '' }}</Ui\\Panel>\n            Unused\n        </Card>\n    );\n}\n";
        assert_eq!(unused(src), ["Unused"]);
    }

    #[test]
    fn a_statement_without_its_semicolon_is_not_an_import() {
        let src = "<?phem\nnamespace App;\n\nuse App\\Ui\\Card\nfunction Home() {}\n";
        let lexed = lex(src).unwrap();
        let info = crate::scan("a.phem", src, &lexed);
        assert!(info.imports.is_empty());
        assert_eq!(info.class_uses["card"], "App\\Ui\\Card", "the name still resolves");
        assert_eq!(info.functions.len(), 1, "the next token stays");
    }

    #[test]
    fn the_trait_use_of_an_anonymous_class_is_not_an_import() {
        let src = "<?phem\nnamespace App;\n\nuse App\\Traits\\HasName;\n\n$x = new class(1) extends Base { use HasName; };\n";
        let lexed = lex(src).unwrap();
        let info = crate::scan("a.phem", src, &lexed);
        assert_eq!(info.imports.len(), 1);
        assert!(unused(src).is_empty());
    }

    #[test]
    fn the_use_of_a_closure_is_not_an_import() {
        let src = "<?phem\nnamespace App;\n\nuse A\\Card;\n\n$f = function () use ($x) { return new Card(); };\n";
        let lexed = lex(src).unwrap();
        let info = crate::scan("a.phem", src, &lexed);
        assert_eq!(info.imports.len(), 1);
        assert!(unused(src).is_empty());
    }
}
