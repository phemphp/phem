//! Hint H002: a `use` import that the file does not use. The editor fades it, and its quick fix
//! removes it (see `phemc_analyze::unused_imports` for the usages).

use phemc_analyze::{unused_imports, FileInfo, UseDecl};
use phemc_syntax::diag::codes;
use phemc_syntax::php::Lexed;
use phemc_syntax::{Diagnostic, Fix, Span};

pub(crate) fn check(info: &FileInfo, src: &str, lexed: &Lexed) -> Vec<Diagnostic> {
    let unused = unused_imports(src, lexed, info);

    let mut diags = Vec::new();
    for (d, decl) in info.imports.iter().enumerate() {
        let items: Vec<usize> = unused.iter().filter(|(ud, _)| *ud == d).map(|(_, i)| *i).collect();
        if items.is_empty() {
            continue;
        }

        let names: Vec<String> = items.iter().map(|&i| format!("`{}`", decl.items[i].name())).collect();

        // No name of the statement is used: one hint on the statement, and the fix removes it.
        if items.len() == decl.items.len() {
            let message = match names.as_slice() {
                [one] => format!("{one} is not used"),
                _ => format!("{} are not used", names.join(", ")),
            };

            let title = if names.len() == 1 { "Remove the unused import" } else { "Remove the unused imports" };
            let fix = Fix { title: title.into(), edits: vec![(statement_line(src, decl.span), String::new())], imports: vec![] };
            diags.push(hint(message, decl.span).with_fix(fix));
            continue;
        }

        for (&i, name) in items.iter().zip(&names) {
            let fix = Fix { title: "Remove the unused import".into(), edits: vec![(item_with_comma(decl, &items, i), String::new())], imports: vec![] };
            diags.push(hint(format!("{name} is not used"), decl.items[i].span).with_fix(fix));
        }
    }

    diags
}

fn hint(message: String, span: Span) -> Diagnostic {
    Diagnostic::hint(codes::UNUSED_IMPORT, message, span).unnecessary()
}

/// The lines of a statement with their line break. When a blank line is before and after them,
/// one blank line goes too: the blocks of imports keep one blank line between them.
fn statement_line(src: &str, span: Span) -> Span {
    let start = src[..span.start].rfind('\n').map_or(0, |i| i + 1);
    let mut end = src[span.end..].find('\n').map_or(src.len(), |i| span.end + i + 1);

    // Only the statement is on its lines: else remove only the statement.
    if !src[start..span.start].trim().is_empty() || !src[span.end..end].trim().is_empty() {
        return span;
    }

    // A CRLF file has `\r\n` line breaks.
    let blank_before = start == 0 || src[..start].ends_with("\n\n") || src[..start].ends_with("\n\r\n");
    if blank_before {
        end += ["\n", "\r\n"].iter().find(|eol| src[end..].starts_with(**eol)).map_or(0, |eol| eol.len());
    }

    Span::new(start, end)
}

/// An item of a statement with more than one name, with the comma and the spaces after it:
/// `Avatar, ` in `use function App\Ui\{Avatar, Layout};`. After the last used item, the comma
/// and the spaces before it: `, Card` in `{Layout, Card}`. So the fixes of the unused items of a
/// statement never overlap, and an editor can apply them together.
fn item_with_comma(decl: &UseDecl, unused: &[usize], i: usize) -> Span {
    let item = decl.items[i].span;
    let used_after = (i + 1..decl.items.len()).any(|k| !unused.contains(&k));
    if used_after {
        return Span::new(item.start, decl.items[i + 1].span.start);
    }

    Span::new(decl.items[i - 1].span.end, item.end)
}
