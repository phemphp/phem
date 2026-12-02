//! The edits of a `.phem` file that moves to another directory: the namespace of the file, and
//! the names of its functions and classes in the `.phem` and the `.php` files of the project.
//!
//! The namespace comes from the PSR-4 directory of the new path. The server changes a file only
//! when its namespace is the PSR-4 namespace of its old path, so a file that does not follow
//! PSR-4 keeps its namespace. The edits change:
//!
//! - the `namespace` of the moved file;
//! - the `use` imports of the moved functions and classes (a name leaves its group when the group
//!   has another namespace, and the group keeps its layout);
//! - the qualified names (`\App\Ui\Card`, `<\App\Ui\Card />`), and the relative names of a
//!   moved file (`Common\Layout`);
//! - the names that the namespace resolved before the move: a file of the old namespace that uses
//!   a moved name, and a moved file that uses a name of its old namespace, get an import;
//! - the default route names of a moved page (`path('app_ui_teampage')`).
//!
//! A name in a string or a comment does not change (`#[Component(replaces: 'App\Ui\Card')]`).
//! A file with a constant of its old namespace keeps its namespace: the server does not find the
//! usages of a constant.

use crate::classes::Index;
use crate::decl::{namespace_of, short_name, Parsed, UseKind, UseStmt};
use crate::imports::{imports_of, use_edit, Insert};
use crate::project::SymbolKind;
use crate::references::{has_word, DeclKind, Declaration, Usages};
use crate::rename::{route_edits, Edit};
use crate::resolve::Location;
use std::collections::{BTreeMap, BTreeSet};
use std::path::{Path, PathBuf};

/// A file that gets a new path.
#[derive(Clone, Debug, PartialEq)]
pub struct Move {
    pub old: PathBuf,
    pub new: PathBuf,
}

/// A moved `.phem` file, with its namespace before and after the move.
struct MovedFile {
    file: PathBuf,
    new_namespace: String,
}

/// A function or a class that a name resolves to, with its name before and after the move.
struct Symbol {
    declaration: Declaration,
    old_fqn: String,
    new_fqn: String,
    kind: UseKind,
}

impl Symbol {
    fn moves(&self) -> bool {
        self.old_fqn != self.new_fqn
    }
}

/// The edits of the moved files, in the order of the files. An empty range is an insert.
pub fn edits(usages: &Usages, index: &Index, moves: &[Move]) -> Vec<Edit> {
    let moved: Vec<MovedFile> = moves.iter().filter_map(|m| moved_file(usages, index, m)).collect();
    if moved.is_empty() {
        return vec![];
    }

    let symbols: Vec<Symbol> = moved.iter().flat_map(|m| moved_symbols(usages, m)).collect();
    let mut builder = Builder { usages, index, moved: &moved, symbols: &symbols, edits: vec![], statements: BTreeMap::new(), imports: BTreeMap::new() };

    // The names of the moved functions and classes, in all the files.
    let targets: Vec<Declaration> = symbols.iter().map(|s| s.declaration.clone()).collect();
    for (symbol, list) in symbols.iter().zip(usages.occurrences(&targets)) {
        for r in list {
            builder.name(&r.file, r.range, symbol);
        }
    }

    // The names of the old namespace in a moved file, and its namespace.
    for m in &moved {
        for symbol in neighbors(usages, index, m, &symbols) {
            for r in usages.occurrences_in(&m.file, &symbol.declaration) {
                builder.name(&r.file, r.range, &symbol);
            }
        }

        builder.namespace(m);
    }

    // The default route names of a moved page.
    for symbol in symbols.iter().filter(|s| s.kind == UseKind::Class) {
        builder.edits.extend(route_edits(usages, &symbol.declaration, &symbol.old_fqn, &symbol.new_fqn));
    }

    builder.finish()
}

/// The moved file, when it is a `.phem` file of the project with the PSR-4 namespace of its old
/// path, and the new path has another PSR-4 namespace. A file keeps its namespace when it
/// declares or names a constant of its old namespace (the server cannot find the usages of a
/// constant), and when the new namespace already has one of its names.
fn moved_file(usages: &Usages, index: &Index, m: &Move) -> Option<MovedFile> {
    let project = index.project;
    if m.old.extension().is_none_or(|e| e != "phem") || project.package_file(&m.old).is_some() {
        return None;
    }

    let source = usages.sources().iter().find(|s| s.file == m.old)?;
    let parsed = &source.parsed;
    let old_namespace = project.namespace_of(&m.old)?;
    let new_namespace = project.namespace_of(&m.new)?;
    if !parsed.namespace.eq_ignore_ascii_case(&old_namespace) || old_namespace.eq_ignore_ascii_case(&new_namespace) {
        return None;
    }

    // The constants.
    let constants = project.all_symbols(SymbolKind::Const, &m.old, parsed);
    let names_constant = constants.iter().any(|c| namespace_of(&c.fqn).eq_ignore_ascii_case(&old_namespace) && has_word(&source.text, short_name(&c.fqn)));
    if !parsed.constants.is_empty() || names_constant {
        return None;
    }

    // A name of the new namespace that another file declares.
    let names = parsed.functions.iter().map(|f| (SymbolKind::Function, &f.name)).chain(parsed.classes.iter().map(|c| (SymbolKind::Class, &c.name)));
    for (kind, name) in names {
        if index.find(kind, &format!("{new_namespace}\\{name}")).is_some_and(|found| found.source.file != m.old) {
            return None;
        }
    }

    Some(MovedFile { file: m.old.clone(), new_namespace })
}

/// The functions and the classes of a moved file.
fn moved_symbols(usages: &Usages, m: &MovedFile) -> Vec<Symbol> {
    let Some(source) = usages.sources().iter().find(|s| s.file == m.file) else { return vec![] };

    let parsed = &source.parsed;
    let symbol = |name: &str, fqn: &str, offset: usize, kind: UseKind| Symbol {
        declaration: Declaration { name: name.to_string(), kind: if kind == UseKind::Class { DeclKind::Class } else { DeclKind::Function }, location: Location { file: m.file.clone(), offset } },
        old_fqn: fqn.to_string(),
        new_fqn: format!("{}\\{name}", m.new_namespace),
        kind,
    };

    let functions = parsed.functions.iter().map(|f| symbol(&f.name, &f.fqn, f.offset, UseKind::Function));
    let classes = parsed.classes.iter().map(|c| symbol(&c.name, &c.fqn, c.offset, UseKind::Class));

    functions.chain(classes).collect()
}

/// The functions and the classes of the old namespace of a moved file and of its
/// sub-namespaces that the file names, and that do not move. A name of a sub-namespace is a
/// relative name (`Common\Layout`), which depends on the namespace of the file.
fn neighbors(usages: &Usages, index: &Index, m: &MovedFile, moving: &[Symbol]) -> Vec<Symbol> {
    let Some(source) = usages.sources().iter().find(|s| s.file == m.file) else { return vec![] };

    let namespace = source.parsed.namespace.to_lowercase();
    let inner = format!("{namespace}\\");
    let near = |fqn: &str| {
        let ns = namespace_of(fqn).to_lowercase();

        ns == namespace || ns.starts_with(&inner)
    };

    let mut list = Vec::new();
    for (kind, use_kind, decl_kind) in [(SymbolKind::Class, UseKind::Class, DeclKind::Class), (SymbolKind::Function, UseKind::Function, DeclKind::Function)] {
        for s in index.project.all_symbols(kind, &m.file, &source.parsed) {
            let name = short_name(&s.fqn);
            if !near(&s.fqn) || moving.iter().any(|x| x.old_fqn.eq_ignore_ascii_case(&s.fqn)) || !has_word(&source.text, name) {
                continue;
            }

            let Some(found) = index.find(kind, &s.fqn) else { continue };

            let offset = if kind == SymbolKind::Class { found.class().offset } else { found.function().offset };
            let declaration = Declaration { name: name.to_string(), kind: decl_kind, location: Location { file: found.source.file.clone(), offset } };

            list.push(Symbol { declaration, old_fqn: s.fqn.clone(), new_fqn: s.fqn.clone(), kind: use_kind });
        }
    }

    list
}

/// The order of the imports: the classes, the functions, then the constants.
fn order(kind: UseKind) -> u8 {
    match kind {
        UseKind::Class => 0,
        UseKind::Function => 1,
        UseKind::Const => 2,
    }
}

/// The edits, as the names of the files give them.
struct Builder<'a, 'p> {
    usages: &'a Usages<'p>,
    index: &'a Index<'p>,
    moved: &'a [MovedFile],
    symbols: &'a [Symbol],
    edits: Vec<Edit>,
    /// The `use` statements with a moved name: the file and the offset of the statement, and the
    /// ranges of the moved names in it.
    statements: BTreeMap<(PathBuf, usize), Vec<(usize, usize)>>,
    /// The imports to add: the file, the order of the kind and the name, and the kind and the
    /// fully qualified name.
    imports: BTreeMap<(PathBuf, u8, String), (UseKind, String)>,
}

impl Builder<'_, '_> {
    /// The namespace of a file after the move.
    fn namespace_after(&self, file: &Path, parsed: &Parsed) -> String {
        match self.moved.iter().find(|m| m.file == file) {
            Some(m) => m.new_namespace.clone(),
            None => parsed.namespace.clone(),
        }
    }

    /// The edit of a name of `symbol` at `range` of a file.
    fn name(&mut self, file: &Path, range: (usize, usize), symbol: &Symbol) {
        let Some(source) = self.index.source(file) else { return };

        let (text, parsed) = (source.text.as_str(), &source.parsed);
        if file == symbol.declaration.location.file && range == symbol.declaration.range() {
            return;
        }

        // An import: the statement changes.
        if let Some(stmt) = parsed.uses.iter().find(|u| u.start <= range.0 && range.0 < u.end) {
            if symbol.moves() {
                self.statements.entry((file.to_path_buf(), stmt.start)).or_default().push(range);
            }

            return;
        }

        // The name as the file writes it: `Card`, `Ui\Card` or `\App\Ui\Card`.
        let start = name_start(text, range.0, 0);
        let written = &text[start..range.1];
        let file_moves = self.moved.iter().any(|m| m.file == file);
        let qualified = format!("\\{}", symbol.new_fqn);
        if written.starts_with('\\') {
            if symbol.moves() {
                self.edits.push(Edit { file: file.to_path_buf(), range: (start, range.1), text: qualified });
            }

            return;
        }

        // A relative name (`Common\Card`) depends on the namespace of the file, unless its first
        // part is an import (`use App\Ui; Ui\Card`).
        if written.contains('\\') {
            let first = written.split('\\').next().unwrap_or_default();
            let by_import = imports_of(parsed, UseKind::Class).any(|i| i.alias.eq_ignore_ascii_case(first));
            if symbol.moves() || (file_moves && !by_import) {
                self.edits.push(Edit { file: file.to_path_buf(), range: (start, range.1), text: qualified });
            }

            return;
        }

        // An import of the symbol resolves the name: the import changes, not the name. A tag of
        // a function component also takes a class import.
        let kinds: &[UseKind] = if symbol.kind == UseKind::Function { &[UseKind::Function, UseKind::Class] } else { &[UseKind::Class] };
        let imported = kinds.iter().any(|kind| imports_of(parsed, *kind).any(|i| i.alias.eq_ignore_ascii_case(written) && i.fqn.eq_ignore_ascii_case(&symbol.old_fqn)));
        if imported || namespace_of(&symbol.new_fqn).eq_ignore_ascii_case(&self.namespace_after(file, parsed)) {
            return;
        }

        // The namespace resolved the name, so no import has its short name: the file imports it.
        self.imports.insert((file.to_path_buf(), order(symbol.kind), symbol.new_fqn.to_lowercase()), (symbol.kind, symbol.new_fqn.clone()));
    }

    /// The edit of the `namespace` of a moved file.
    fn namespace(&mut self, m: &MovedFile) {
        let Some(source) = self.usages.sources().iter().find(|s| s.file == m.file) else { return };

        let parsed = &source.parsed;
        let Some(start) = parsed.namespace_start else { return };

        let end = start + parsed.namespace.len();
        if source.text.get(start..end) != Some(parsed.namespace.as_str()) {
            return;
        }

        self.edits.push(Edit { file: m.file.clone(), range: (start, end), text: m.new_namespace.clone() });
    }

    /// The edits with the `use` statements and the imports.
    fn finish(mut self) -> Vec<Edit> {
        let renamed: BTreeMap<String, &Symbol> = self.symbols.iter().map(|s| (s.old_fqn.to_lowercase(), s)).collect();

        // The statements after a changed `use` statement: the names that leave a group, and the
        // new imports that go there.
        let mut after: BTreeMap<(PathBuf, usize), Vec<String>> = BTreeMap::new();
        let mut changed: BTreeMap<PathBuf, Vec<(usize, usize)>> = BTreeMap::new();
        for ((file, offset), ranges) in &self.statements {
            let Some(source) = self.index.source(file) else { continue };
            let Some(stmt) = source.parsed.uses.iter().find(|u| u.start == *offset) else { continue };

            match group_edits(&source.text, stmt, ranges, &renamed) {
                Some((removed, alone)) => {
                    self.edits.extend(removed.into_iter().map(|(range, text)| Edit { file: file.clone(), range, text }));
                    after.entry((file.clone(), stmt.end)).or_default().extend(alone);
                }
                None => self.edits.push(Edit { file: file.clone(), range: (stmt.start, stmt.end), text: statement(stmt, &renamed) }),
            }

            changed.entry(file.clone()).or_default().push((stmt.start, stmt.end));
        }

        // The new imports, one block for each place.
        let mut blocks: BTreeMap<(PathBuf, usize, u8), String> = BTreeMap::new();
        for ((file, rank, _), (kind, fqn)) in &self.imports {
            let Some(source) = self.index.source(file) else { continue };

            let statement = format!("{} {fqn};", kind.keyword());
            let insert: Insert = use_edit(&source.text, &source.parsed, *kind, fqn);
            if let Some(&(_, end)) = changed.get(file).into_iter().flatten().find(|(start, end)| *start <= insert.offset && insert.offset <= *end) {
                after.entry((file.clone(), end)).or_default().push(statement);
                continue;
            }

            match blocks.get_mut(&(file.clone(), insert.offset, *rank)) {
                // A name in a group: `{Layout, Avatar` and `, Button`.
                Some(block) if !block.contains(';') => block.push_str(&format!(", {}", short_name(fqn))),
                // A statement after the last statement of the block.
                Some(block) => {
                    let end = block.rfind(';').map_or(block.len(), |i| i + 1);
                    block.insert_str(end, &format!("\n{statement}"));
                }
                None => {
                    blocks.insert((file.clone(), insert.offset, *rank), insert.text);
                }
            }
        }

        for ((file, offset), list) in after {
            let text: String = list.iter().map(|s| format!("\n{s}")).collect();
            self.edits.push(Edit { file, range: (offset, offset), text });
        }

        for ((file, offset, _), text) in blocks {
            self.edits.push(Edit { file, range: (offset, offset), text });
        }

        // A file of a package does not change. The sort keeps the order of two inserts at the
        // same offset.
        let project = self.index.project;
        self.edits.retain(|e| project.package_file(&e.file).is_none());
        self.edits.sort_by(|a, b| (&a.file, a.range).cmp(&(&b.file, b.range)));
        self.edits.dedup();

        self.edits
    }
}

/// The start of the name that ends at `end`: back over the letters, the digits, `_` and `\`, and
/// not before `min`.
fn name_start(text: &str, end: usize, min: usize) -> usize {
    let bytes = text.as_bytes();
    let mut start = end;
    while start > min && (bytes[start - 1].is_ascii_alphanumeric() || bytes[start - 1] == b'_' || bytes[start - 1] == b'\\') {
        start -= 1;
    }

    start
}

/// The alias of an import, when it is not the short name: ` as Tile`.
fn alias_of(fqn: &str, alias: &str) -> String {
    if alias.eq_ignore_ascii_case(short_name(fqn)) {
        String::new()
    } else {
        format!(" as {alias}")
    }
}

/// The edits of a group import that keeps a name, with its layout: a moved name that stays in the
/// namespace of the group changes in place, and a name that leaves it goes out of the group, with
/// its comma. The second list has the statements of the names that leave. `None` for a statement
/// without a group, and for a group that all its names leave.
fn group_edits(text: &str, stmt: &UseStmt, ranges: &[(usize, usize)], renamed: &BTreeMap<String, &Symbol>) -> Option<(Vec<((usize, usize), String)>, Vec<String>)> {
    let group = stmt.group.as_ref()?;
    let prefix = group.prefix.trim_end_matches('\\');
    let inner = format!("{prefix}\\").to_lowercase();
    let new_fqn = |fqn: &str| renamed.get(&fqn.to_lowercase()).map_or(fqn.to_string(), |s| s.new_fqn.clone());
    let stays = |fqn: &str| fqn.len() > inner.len() && fqn.to_lowercase().starts_with(&inner);
    if !stmt.items.iter().any(|i| stays(&new_fqn(&i.fqn))) {
        return None;
    }

    let mut edits: Vec<((usize, usize), String)> = Vec::new();
    let mut removed: Vec<(usize, usize)> = Vec::new();
    let mut alone = Vec::new();
    let mut seen = BTreeSet::new();
    for &(word_start, end) in ranges {
        let start = name_start(text, word_start, group.open + 1);
        let relative = &text[start..end];
        let Some(item) = stmt.items.iter().find(|i| i.fqn.eq_ignore_ascii_case(&format!("{prefix}\\{relative}"))) else { continue };
        let Some(symbol) = renamed.get(&item.fqn.to_lowercase()) else { continue };
        if !seen.insert(item.fqn.to_lowercase()) {
            continue;
        }

        if stays(&symbol.new_fqn) {
            edits.push(((start, end), symbol.new_fqn[inner.len()..].to_string()));
            continue;
        }

        alone.push(format!("{} {}{};", item.kind.keyword(), symbol.new_fqn, alias_of(&item.fqn, &item.alias)));
        removed.push(item_range(text, start, end));
    }

    // Two names that leave side by side can share a comma.
    removed.sort();
    let mut merged: Vec<(usize, usize)> = Vec::new();
    for (start, end) in removed {
        match merged.last_mut() {
            Some(last) if start <= last.1 => last.1 = last.1.max(end),
            _ => merged.push((start, end)),
        }
    }

    edits.extend(merged.into_iter().map(|range| (range, String::new())));

    Some((edits, alone))
}

/// The range of a name of a group import, to remove it: with its keyword (`function Card`), its
/// alias (`Card as Tile`) and its comma. A name alone on its line goes with its line.
fn item_range(text: &str, start: usize, end: usize) -> (usize, usize) {
    let bytes = text.as_bytes();
    let mut start = start;
    let mut end = end;

    // The keyword of a mixed group.
    let before = text[..start].trim_end_matches([' ', '\t']);
    for keyword in ["function", "const"] {
        if before.len() < start && before.ends_with(keyword) && !before[..before.len() - keyword.len()].ends_with(|c: char| c.is_ascii_alphanumeric() || c == '_') {
            start = before.len() - keyword.len();
        }
    }

    // The alias.
    let rest = text[end..].trim_start();
    if let Some(alias) = rest.strip_prefix("as").filter(|a| a.starts_with(char::is_whitespace)) {
        let name = alias.trim_start();
        let len = name.find(|c: char| !(c.is_ascii_alphanumeric() || c == '_')).unwrap_or(name.len());
        end = text.len() - name.len() + len;
    }

    // The comma after the name, else the comma before it (the last name of the group).
    let after = text[end..].trim_start();
    if after.starts_with(',') {
        end = text.len() - after.len() + 1;
        let line_start = text[..start].rfind('\n').map_or(0, |i| i + 1);
        let line_end = text[end..].find('\n').map(|i| end + i);
        let alone = text[line_start..start].trim().is_empty() && line_end.is_some_and(|e| text[end..e].trim().is_empty());
        match line_end {
            Some(e) if alone => return (line_start, e + 1),
            _ => {
                while end < bytes.len() && (bytes[end] == b' ' || bytes[end] == b'\t') {
                    end += 1;
                }
            }
        }
    } else {
        let before = text[..start].trim_end();
        if before.ends_with(',') {
            start = before.len() - 1;
        }
    }

    (start, end)
}

/// The text of a `use` statement with the new names: a statement without a group, or a group
/// that all its names leave (each name gets its own statement).
fn statement(stmt: &UseStmt, renamed: &BTreeMap<String, &Symbol>) -> String {
    let new_fqn = |fqn: &str| renamed.get(&fqn.to_lowercase()).map_or(fqn.to_string(), |s| s.new_fqn.clone());
    if stmt.group.is_none() {
        let items: Vec<String> = stmt.items.iter().map(|i| format!("{}{}", new_fqn(&i.fqn), alias_of(&i.fqn, &i.alias))).collect();

        return format!("{} {};", stmt.kind.keyword(), items.join(", "));
    }

    let lines: Vec<String> = stmt.items.iter().map(|i| format!("{} {}{};", i.kind.keyword(), new_fqn(&i.fqn), alias_of(&i.fqn, &i.alias))).collect();

    lines.join("\n")
}
