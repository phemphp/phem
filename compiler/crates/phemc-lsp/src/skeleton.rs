//! The skeletons of a new `.phem` file: a function component, a class component and a page. The
//! namespace comes from the PSR-4 directory of the file, and the name from the name of the file.

use crate::complete::{esc, Item, ItemKind};
use crate::project::Project;
use std::path::Path;

/// The skeletons, when the file has no code: only white space, or one word at the start of the
/// file (`comp`) with the cursor in it or after it. `None` for a file with code.
pub fn skeletons(project: &Project, file: &Path, text: &str, offset: usize) -> Option<Vec<Item>> {
    let end = text.find(|c: char| !c.is_ascii_alphabetic()).unwrap_or(text.len());
    if offset > end || !text[end..].trim().is_empty() {
        return None;
    }

    let namespace = project.namespace_of(file).map(|ns| format!("namespace {};\n\n", esc(&ns))).unwrap_or_default();
    let name = component_name(file);
    let page = if name.ends_with("Page") { name.clone() } else { format!("{name}Page") };
    let path = page_path(&page);

    let items = [
        ("component", "Phem: a function component", function_component(&namespace, &name)),
        ("class component", "Phem: a class component", class_component(&namespace, &name)),
        ("page", "Phem: a page", page_class(&namespace, &page, &path)),
    ];

    // The file keeps its own line break at the end.
    let own_break = text[end..].contains('\n');

    Some(
        items
            .into_iter()
            .enumerate()
            .map(|(i, (label, detail, snippet))| {
                let snippet = if own_break { snippet.trim_end().to_string() } else { snippet };

                Item::new(label, ItemKind::Snippet, (0, end), format!("{i}")).detail(detail).snippet(snippet)
            })
            .collect(),
    )
}

fn function_component(namespace: &str, name: &str) -> String {
    format!(
        "<?phem\n\n{namespace}use Phem\\\\Attribute\\\\Component;\nuse Phem\\\\Node;\n\n#[Component]\nfunction ${{1:{name}}}(): Node\n{{\n    return (\n        <div>$0</div>\n    );\n}}\n"
    )
}

fn class_component(namespace: &str, name: &str) -> String {
    format!(
        "<?phem\n\n{namespace}use Phem\\\\Attribute\\\\Component;\nuse Phem\\\\Node;\n\n#[Component]\nfinal class ${{1:{name}}}\n{{\n    public function render(): Node\n    {{\n        return (\n            <div>$0</div>\n        );\n    }}\n}}\n"
    )
}

fn page_class(namespace: &str, name: &str, path: &str) -> String {
    format!(
        "<?phem\n\n{namespace}use Phem\\\\Attribute\\\\Page;\nuse Phem\\\\Node;\n\n#[Page('${{2:{path}}}')]\nfinal class ${{1:{name}}}\n{{\n    public function render(): Node\n    {{\n        return (\n            <div>$0</div>\n        );\n    }}\n}}\n"
    )
}

/// The name of the file as a component name: `Counter.phem` is `Counter`, `counter.phem` is
/// `Counter`. A name that is not a PHP name is `Name`.
fn component_name(file: &Path) -> String {
    let stem = file.file_stem().and_then(|s| s.to_str()).unwrap_or_default();
    let mut chars = stem.chars();
    let name = match chars.next() {
        Some(first) => first.to_ascii_uppercase().to_string() + chars.as_str(),
        None => String::new(),
    };

    let valid = name.starts_with(|c: char| c.is_ascii_alphabetic()) && name.chars().all(|c| c.is_ascii_alphanumeric() || c == '_');
    if valid {
        name
    } else {
        "Name".to_string()
    }
}

/// The path of a page from its name, in kebab case: `TeamPage` is `/team`, `TeamMembersPage` is
/// `/team-members`.
fn page_path(page: &str) -> String {
    let name = page.strip_suffix("Page").unwrap_or(page);
    let mut path = String::from("/");
    for (i, c) in name.char_indices() {
        if c.is_ascii_uppercase() && i > 0 {
            path.push('-');
        }

        path.push(c.to_ascii_lowercase());
    }

    path
}
