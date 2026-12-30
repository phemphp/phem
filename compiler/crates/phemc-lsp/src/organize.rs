//! "Organize Imports" (`source.organizeImports`): removes the unused imports and sorts the others.
//! The class imports come first, then the function imports, then the constant imports, with a
//! blank line between the blocks. A group use stays a group, with its names in order.

use phemc_analyze::{scan, unused_imports, UseItem, UseKind};
use phemc_syntax::php::lex;
use std::collections::HashSet;

/// The text that replaces a byte range of `text`, or `None` when the imports are already in
/// order. There is no edit when other code is between two `use` statements, or on the line of
/// the first or the last statement.
pub fn organize(text: &str) -> Option<((usize, usize), String)> {
    let lexed = lex(text).ok()?;
    let info = scan("", text, &lexed);
    let (first, last) = (info.imports.first()?, info.imports.last()?);
    if info.imports.windows(2).any(|w| !text[w[0].span.end..w[1].span.start].trim().is_empty()) {
        return None;
    }

    let unused: HashSet<(usize, usize)> = unused_imports(text, &lexed, &info).into_iter().collect();

    // Each statement of the result, with its kind and its sort key.
    let mut lines: Vec<(UseKind, String, String)> = Vec::new();
    for (d, decl) in info.imports.iter().enumerate() {
        let mut kept: Vec<&UseItem> = decl.items.iter().enumerate().filter(|(i, _)| !unused.contains(&(d, *i))).map(|(_, item)| item).collect();
        kept.sort_by_key(|item| item.fqn.to_lowercase());

        match &decl.group {
            Some(prefix) if !kept.is_empty() => {
                let names: Vec<String> = kept.iter().map(|item| {
                    let keyword = if item.kind == decl.kind { "" } else { item.kind.keyword() };
                    let name = item.fqn.get(prefix.len() + 1..).unwrap_or(&item.fqn);
                    format!("{keyword}{name}{}", alias(item))
                }).collect();
                lines.push((decl.kind, kept[0].fqn.to_lowercase(), format!("use {}{prefix}\\{{{}}};", decl.kind.keyword(), names.join(", "))));
            }
            Some(_) => {}
            None => {
                for item in kept {
                    lines.push((item.kind, item.fqn.to_lowercase(), format!("use {}{}{};", item.kind.keyword(), item.fqn, alias(item))));
                }
            }
        }
    }

    lines.sort();

    // A CRLF file keeps its line breaks.
    let eol = if text.contains("\r\n") { "\r\n" } else { "\n" };
    let mut blocks: Vec<String> = Vec::new();
    for kind in [UseKind::Class, UseKind::Function, UseKind::Const] {
        let block: Vec<&str> = lines.iter().filter(|(k, _, _)| *k == kind).map(|(_, _, line)| line.as_str()).collect();
        if !block.is_empty() {
            blocks.push(block.join(eol));
        }
    }

    // The edit replaces whole lines: other code or a comment on them stops it.
    let start = text[..first.span.start].rfind('\n').map_or(0, |i| i + 1);
    let mut end = text[last.span.end..].find('\n').map_or(text.len(), |i| last.span.end + i);
    if !text[start..first.span.start].trim().is_empty() || !text[last.span.end..end].trim().is_empty() {
        return None;
    }

    end -= usize::from(text[..end].ends_with('\r'));
    let new = blocks.join(&format!("{eol}{eol}"));

    // No import stays: the blank lines after the imports go too.
    if new.is_empty() {
        end += text[end..].len() - text[end..].trim_start_matches(['\r', '\n']).len();
    }

    (text[start..end] != new).then_some(((start, end), new))
}

fn alias(item: &UseItem) -> String {
    item.alias.as_ref().map(|a| format!(" as {a}")).unwrap_or_default()
}

#[cfg(test)]
mod tests {
    use super::*;

    fn organized(text: &str) -> Option<String> {
        let ((start, end), new) = organize(text)?;

        Some(format!("{}{new}{}", &text[..start], &text[end..]))
    }

    #[test]
    fn removes_the_unused_imports_and_sorts_the_others() {
        let text = "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Common\\Layout;\nuse Phem\\Node;\nuse App\\Unused;\nuse Phem\\Attribute\\Component;\nuse const App\\LIMIT;\n\n#[Component]\nfunction Home(): Node\n{\n    return <Layout>{{ LIMIT }}</Layout>;\n}\n";
        assert_eq!(
            organized(text).unwrap(),
            "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\nuse Phem\\Node;\n\nuse function App\\Ui\\Common\\Layout;\n\nuse const App\\LIMIT;\n\n#[Component]\nfunction Home(): Node\n{\n    return <Layout>{{ LIMIT }}</Layout>;\n}\n"
        );
    }

    #[test]
    fn a_group_stays_a_group_with_its_names_in_order() {
        let text = "<?phem\nnamespace App;\n\nuse function App\\Ui\\{Profile, Avatar as Pic, Unused};\n\nfunction Home()\n{\n    return <Pic><Profile /></Pic>;\n}\n";
        assert_eq!(organized(text).unwrap(), text.replace("{Profile, Avatar as Pic, Unused}", "{Avatar as Pic, Profile}"));

        // No name of the group is used: the group goes.
        let text = "<?phem\nnamespace App;\n\nuse Phem\\Node;\nuse function App\\Ui\\{Avatar, Unused};\n\nfunction Home(): Node {}\n";
        assert_eq!(organized(text).unwrap(), text.replace("use function App\\Ui\\{Avatar, Unused};\n", ""));
    }

    #[test]
    fn no_edit_when_the_imports_are_in_order() {
        let text = "<?phem\nnamespace App;\n\nuse Phem\\Attribute\\Component;\nuse Phem\\Node;\n\n#[Component]\nfunction Home(): Node {}\n";
        assert!(organize(text).is_none());
        assert!(organize("<?phem\nnamespace App;\n\nfunction Home() {}\n").is_none(), "no import");

        // Other code between two statements.
        let text = "<?phem\nnamespace App;\n\nuse Phem\\Node;\nconst A = 1;\nuse Phem\\Html;\n\nfunction Home(): Node { return new Html(); }\n";
        assert!(organize(text).is_none());
    }

    #[test]
    fn no_edit_when_other_text_is_on_the_lines_of_the_imports() {
        assert!(organize("<?phem\nnamespace App;\n\nuse Phem\\Node;\nuse App\\Unused; // keep it\n\nfunction Home(): Node {}\n").is_none());
        assert!(organize("<?phem\nnamespace App; use App\\Unused;\nuse Phem\\Node;\n\nfunction Home(): Node {}\n").is_none());
    }

    #[test]
    fn a_crlf_file_keeps_its_line_breaks() {
        let text = "<?phem\r\nnamespace App;\r\n\r\nuse function App\\Ui\\Card;\r\nuse Phem\\Node;\r\nuse App\\Unused;\r\n\r\nfunction Home(): Node { return <Card />; }\r\n";
        assert_eq!(organized(text).unwrap(), "<?phem\r\nnamespace App;\r\n\r\nuse Phem\\Node;\r\n\r\nuse function App\\Ui\\Card;\r\n\r\nfunction Home(): Node { return <Card />; }\r\n");

        let text = "<?phem\r\nnamespace App;\r\n\r\nuse App\\Unused;\r\n\r\nfunction Home() {}\r\n";
        assert_eq!(organized(text).unwrap(), "<?phem\r\nnamespace App;\r\n\r\nfunction Home() {}\r\n");
    }

    #[test]
    fn no_import_stays() {
        let text = "<?phem\nnamespace App;\n\nuse App\\Unused;\nuse function App\\other;\n\nfunction Home() {}\n";
        assert_eq!(organized(text).unwrap(), "<?phem\nnamespace App;\n\nfunction Home() {}\n");
    }
}
