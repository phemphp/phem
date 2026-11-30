//! The text edits of the quick fixes of a diagnostic. The compiler gives the edits of the spans,
//! and it names the symbols to import. The `use` statement of an import comes from the rules of
//! [`crate::imports`].

use crate::decl::{parse, short_name, UseKind};
use crate::imports::import_for;
use phemc_syntax::{Diagnostic, ImportKind};

/// A quick fix as text edits: the text that replaces each byte range.
#[derive(Clone, Debug, PartialEq)]
pub struct TextFix {
    pub title: String,
    pub edits: Vec<((usize, usize), String)>,
}

/// The quick fixes of a diagnostic on `text`. A fix that has no edit is not in the list: the
/// symbol is already imported, or another import has its short name. A fix with an import of a
/// name that the file declares is not in the list either: PHP refuses this import.
pub fn text_fixes(text: &str, diag: &Diagnostic) -> Vec<TextFix> {
    // The `use` statements and the declarations of the text, only for a fix with an import.
    let parsed = diag.fixes.iter().any(|f| !f.imports.is_empty()).then(|| parse(text));

    let mut list = Vec::new();
    for fix in &diag.fixes {
        let mut edits: Vec<((usize, usize), String)> = fix.edits.iter().map(|(span, new_text)| ((span.start, span.end), new_text.clone())).collect();
        let mut declared = false;
        for import in &fix.imports {
            let Some(parsed) = &parsed else { break };

            let short = short_name(&import.fqn);
            let kind = match import.kind {
                ImportKind::Class => UseKind::Class,
                ImportKind::Function => UseKind::Function,
            };

            declared |= match kind {
                UseKind::Function => parsed.functions.iter().any(|f| f.name.eq_ignore_ascii_case(short)),
                _ => parsed.classes.iter().any(|c| c.name.eq_ignore_ascii_case(short)),
            };

            let insert = import_for(text, parsed, kind, &import.fqn).edit;
            edits.extend(insert.map(|i| ((i.offset, i.offset), i.text)));
        }

        if !declared && !edits.is_empty() {
            edits.sort_by_key(|(range, _)| *range);
            list.push(TextFix { title: fix.title.clone(), edits });
        }
    }

    list
}

#[cfg(test)]
mod tests {
    use super::*;
    use phemc_syntax::{Fix, Import, Span};

    fn import(kind: ImportKind, fqn: &str) -> Diagnostic {
        let fix = Fix { title: format!("Import `{fqn}`"), edits: vec![], imports: vec![Import { kind, fqn: fqn.to_string() }] };

        Diagnostic::error("E010", "unknown component", Span::new(0, 0)).with_fix(fix)
    }

    /// The text after the first fix of the diagnostic.
    fn fixed(text: &str, diag: &Diagnostic) -> String {
        let fixes = text_fixes(text, diag);
        let mut out = text.to_string();
        for ((start, end), new_text) in fixes[0].edits.iter().rev() {
            out.replace_range(*start..*end, new_text);
        }

        out
    }

    #[test]
    fn an_import_follows_the_rules_of_the_use_statements() {
        // In alphabetical order.
        let text = "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Node;\n\nuse function App\\Ui\\Common\\Layout;\n\nfunction Home(): Node\n{\n    return <Card />;\n}\n";
        assert_eq!(fixed(text, &import(ImportKind::Function, "App\\Ui\\Common\\Card")), text.replace("use function App", "use function App\\Ui\\Common\\Card;\nuse function App"));
        assert_eq!(fixed(text, &import(ImportKind::Class, "App\\Ui\\Common\\Card")), text.replace("use Phem", "use App\\Ui\\Common\\Card;\nuse Phem"));

        // In a group on one line.
        let text = "<?phem\nnamespace App;\n\nuse function App\\Ui\\Common\\{Layout};\n";
        assert!(fixed(text, &import(ImportKind::Function, "App\\Ui\\Common\\Card")).contains("use function App\\Ui\\Common\\{Layout, Card};"));

        // The first import, after the namespace.
        let text = "<?phem\nnamespace App\\Ui;\n\n#[Component]\nfunction Card() {}\n";
        let diag = import(ImportKind::Class, "Phem\\Attribute\\Component");
        assert_eq!(text_fixes(text, &diag)[0].title, "Import `Phem\\Attribute\\Component`");
        assert_eq!(fixed(text, &diag), "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card() {}\n");

        // The first function import, after the class imports.
        let text = "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Node;\n\nfunction Home(): Node {}\n";
        assert_eq!(fixed(text, &import(ImportKind::Function, "App\\Ui\\Common\\Card")), text.replace("use Phem\\Node;\n", "use Phem\\Node;\n\nuse function App\\Ui\\Common\\Card;\n"));
    }

    #[test]
    fn a_fix_with_no_edit_is_not_a_fix() {
        // Another import has the short name.
        let text = "<?phem\nnamespace App\\Ui;\n\nuse Other\\Component;\n";
        assert!(text_fixes(text, &import(ImportKind::Class, "Phem\\Attribute\\Component")).is_empty());

        // The symbol is already imported, or it is in the namespace.
        let text = "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Common\\Card;\n";
        assert!(text_fixes(text, &import(ImportKind::Function, "App\\Ui\\Common\\Card")).is_empty());
        assert!(text_fixes(text, &import(ImportKind::Function, "App\\Ui\\Card")).is_empty());

        // A class import and a function import do not share their names.
        assert_eq!(text_fixes(text, &import(ImportKind::Class, "App\\Other\\Card")).len(), 1);

        // The file declares the short name: PHP refuses the import.
        let text = "<?phem\nnamespace App\\Ui;\n\n#[Component]\nfunction Card() {}\n\nfinal class Component {}\n";
        assert!(text_fixes(text, &import(ImportKind::Class, "Phem\\Attribute\\Component")).is_empty());
        assert!(text_fixes(text, &import(ImportKind::Function, "Acme\\Card")).is_empty());
        assert_eq!(text_fixes(text, &import(ImportKind::Class, "Acme\\Card")).len(), 1);
    }

    #[test]
    fn the_span_edits_stay_and_two_fixes_are_two_fixes() {
        let text = "<p>One<br>Two</p>";
        let fix = Fix { title: "Self-close `<br />`".into(), edits: vec![(Span::new(9, 10), " />".into())], imports: vec![] };
        let other = Fix { title: "Other".into(), edits: vec![(Span::new(0, 0), "x".into())], imports: vec![] };
        let diag = Diagnostic::error("E004", "void", Span::new(6, 10)).with_fix(fix).with_fix(other);

        let fixes = text_fixes(text, &diag);
        assert_eq!(fixes.iter().map(|f| f.title.as_str()).collect::<Vec<_>>(), ["Self-close `<br />`", "Other"]);
        assert_eq!(fixed(text, &diag), "<p>One<br />Two</p>");
    }
}
