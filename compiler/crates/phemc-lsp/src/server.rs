//! The Language Server Protocol loop, over stdin and stdout. It runs on one thread, so it also
//! runs in WebAssembly (WASI). The server checks the projects after the changes, when no other
//! message waits in the input.

use crate::asset_call::{unknown_assets, UnknownAsset};
use crate::assets::Assets;
use crate::check;
use crate::classes::{Index, Source};
use crate::compiled::compiled;
use crate::complete::{complete, ItemKind};
use crate::decl::parse;
use crate::extract;
use crate::fixes;
use crate::folding::{folding_ranges, FoldKind};
use crate::highlight::highlights;
use crate::moves::{self, Move};
use crate::organize;
use crate::project::{find_root, installer_root, Project};
use crate::references::{counted, declaration_at, is_built_in, target_at, Reference, Usages};
use crate::rename;
use crate::selection;
use crate::twig::TwigEnv;
use crate::wrap;
use crate::resolve::symbol_at;
use crate::scanner::scan;
use crate::semantic_tokens::{semantic_tokens, TokenType, MODIFIERS};
use crate::signature::{signature_at, Overload};
use crate::sources::Sources;
use crate::symbols::{document_symbols, Outline, OutlineKind};
use crate::tags::{closing_tag, linked_names, TAG_NAME_PATTERN};
use crate::workspace_symbols::{workspace_symbols, WorkspaceKind};
use lsp_types as lsp;
use phemc_fmt::{Indent, Options};
use phemc_syntax::Severity;
use serde_json::{json, Value};
use std::collections::{BTreeMap, BTreeSet, HashMap};
use std::io::{BufRead, BufReader, Write};
use std::path::{Path, PathBuf};
use std::rc::Rc;

/// The custom request that returns the ranges of the Twig delimiters of a document.
pub const TWIG_DELIMITERS: &str = "phem/twigDelimiters";

/// The custom request that returns the closing tag to add at a position, after the user types the
/// `>` of an open tag, or `null`.
pub const CLOSING_TAG: &str = "phem/closingTag";

/// The custom request that returns the compiled files of a document at a position: its PHP file,
/// and its Twig templates with the template of the markup at the position.
pub const COMPILED_FILES: &str = "phem/compiledFiles";

/// The build directory of `phemc build`, relative to the project root: the default of the
/// `buildDir` initialization option.
const BUILD_DIR: &str = "var/phem";

/// The command of a usage count (a code lens). The client shows the references. The arguments
/// are the URI of the document, the position of the declaration, and the locations of the
/// references.
pub const SHOW_REFERENCES: &str = "phem.showReferences";

/// The error code of a request that the server refuses (`RequestFailed`): the editor shows the
/// message.
const REQUEST_FAILED: i64 = -32803;

const TRIGGER_CHARACTERS: &[&str] = &["<", "\\", ":", "/", ".", ">", "|", "$", "%", "'", "\"", "-"];

/// Runs the server on stdin and stdout until the client sends `exit`.
pub fn run() -> std::io::Result<()> {
    let stdin = std::io::stdin();
    let mut reader = BufReader::new(stdin.lock());
    let mut server = Server::new(std::io::stdout());

    while let Some(message) = read_message(&mut reader)? {
        if !server.handle(message) {
            break;
        }

        if reader.buffer().is_empty() {
            server.check_dirty();
        }
    }
    Ok(())
}

fn read_message(reader: &mut impl BufRead) -> std::io::Result<Option<Value>> {
    let mut length = None;
    loop {
        let mut line = String::new();
        if reader.read_line(&mut line)? == 0 {
            return Ok(None);
        }

        let line = line.trim_end();
        if line.is_empty() {
            break;
        }

        if let Some((name, value)) = line.split_once(':') {
            if name.eq_ignore_ascii_case("content-length") {
                length = value.trim().parse::<usize>().ok();
            }
        }
    }

    let Some(length) = length else { return Ok(Some(Value::Null)) };

    let mut body = vec![0; length];
    reader.read_exact(&mut body)?;
    Ok(Some(serde_json::from_slice(&body).unwrap_or(Value::Null)))
}

struct Document {
    uri: lsp::Url,
    text: String,
}

/// The quick fix of a published diagnostic.
struct QuickFix {
    title: String,
    diagnostic: lsp::Diagnostic,
    edits: Vec<lsp::TextEdit>,
    /// The only fix of its diagnostic: the editor applies it with its shortcut.
    preferred: bool,
}

struct Server<W: Write> {
    out: W,
    /// The source roots of the projects.
    sources: Sources,
    /// The build directory of `phemc build`, relative to the project root or absolute.
    build_dir: String,
    /// The root of the first workspace folder: the fallback for a file outside a project.
    workspace: Option<PathBuf>,
    docs: HashMap<PathBuf, Document>,
    projects: HashMap<PathBuf, Project>,
    roots: HashMap<PathBuf, PathBuf>,
    /// The projects to check again.
    dirty: BTreeSet<PathBuf>,
    /// The files with diagnostics, for each project.
    published: HashMap<PathBuf, BTreeSet<PathBuf>>,
    /// The quick fixes of the published diagnostics, for each file.
    fixes: HashMap<PathBuf, Vec<QuickFix>>,
    /// The last error of the source roots that the user saw, for each project.
    root_errors: HashMap<PathBuf, String>,
    link_support: bool,
    /// The client asks `textDocument/prepareRename` before a rename.
    prepare_support: bool,
    /// The client applies a `RenameFile` operation of a workspace edit.
    rename_file_support: bool,
    /// The client applies a `CreateFile` operation of a workspace edit.
    create_file_support: bool,
    watch_registration: bool,
    next_id: i64,
    shutdown: bool,
}

impl<W: Write> Server<W> {
    fn new(out: W) -> Self {
        Server {
            out,
            sources: Sources::new(None),
            build_dir: BUILD_DIR.to_string(),
            workspace: None,
            docs: HashMap::new(),
            projects: HashMap::new(),
            roots: HashMap::new(),
            dirty: BTreeSet::new(),
            published: HashMap::new(),
            fixes: HashMap::new(),
            root_errors: HashMap::new(),
            link_support: false,
            prepare_support: false,
            rename_file_support: false,
            create_file_support: false,
            watch_registration: false,
            next_id: 0,
            shutdown: false,
        }
    }

    fn send(&mut self, message: Value) {
        let body = message.to_string();
        let _ = write!(self.out, "Content-Length: {}\r\n\r\n{body}", body.len());
        let _ = self.out.flush();
    }

    fn notify(&mut self, method: &str, params: impl serde::Serialize) {
        self.send(json!({ "jsonrpc": "2.0", "method": method, "params": params }));
    }

    /// Handles one message. Returns false after `exit`.
    fn handle(&mut self, message: Value) -> bool {
        let Some(method) = message.get("method").and_then(Value::as_str).map(str::to_string) else {
            // A response to a request of the server, or an invalid message.
            return true;
        };

        let params = message.get("params").cloned().unwrap_or(Value::Null);
        match message.get("id").cloned() {
            Some(id) => {
                let result = if self.shutdown && method != "shutdown" {
                    Err((-32600, "the server shuts down".to_string()))
                } else {
                    self.request(&method, params)
                };

                let response = match result {
                    Ok(result) => json!({ "jsonrpc": "2.0", "id": id, "result": result }),
                    Err((code, message)) => json!({ "jsonrpc": "2.0", "id": id, "error": { "code": code, "message": message } }),
                };

                self.send(response);
                true
            }
            None => self.notification(&method, params),
        }
    }

    fn request(&mut self, method: &str, params: Value) -> Result<Value, (i64, String)> {
        fn parse<T: serde::de::DeserializeOwned>(params: Value) -> Result<T, (i64, String)> {
            serde_json::from_value(params).map_err(|e| (-32602, e.to_string()))
        }

        let result = match method {
            "initialize" => self.initialize(parse(params)?),
            "shutdown" => {
                self.shutdown = true;
                Value::Null
            }
            "textDocument/completion" => self.completion(parse(params)?),
            "textDocument/hover" => self.hover(parse(params)?),
            "textDocument/signatureHelp" => self.signature_help(parse(params)?),
            "textDocument/definition" => self.definition(parse(params)?),
            "textDocument/references" => self.references(parse(params)?),
            "textDocument/documentHighlight" => self.document_highlight(parse(params)?),
            "textDocument/codeLens" => self.code_lens(parse(params)?),
            "textDocument/documentSymbol" => self.document_symbol(parse(params)?),
            "workspace/symbol" => self.workspace_symbol(parse(params)?),
            "textDocument/codeAction" => self.code_action(parse(params)?),
            "textDocument/prepareRename" => return self.prepare_rename(parse(params)?),
            "textDocument/rename" => return self.rename(parse(params)?),
            "workspace/willRenameFiles" => return Ok(self.will_rename_files(parse(params)?)),
            "textDocument/linkedEditingRange" => self.linked_editing_range(parse(params)?),
            "textDocument/foldingRange" => self.folding_range(parse(params)?),
            "textDocument/semanticTokens/full" => self.semantic_tokens(parse(params)?),
            "textDocument/formatting" => self.formatting(parse(params)?),
            TWIG_DELIMITERS => self.twig_delimiters(parse(params)?),
            CLOSING_TAG => self.closing_tag(parse(params)?),
            COMPILED_FILES => return self.compiled_files(parse(params)?),
            _ => return Err((-32601, format!("unknown method `{method}`"))),
        };

        Ok(result)
    }

    fn notification(&mut self, method: &str, params: Value) -> bool {
        match method {
            "exit" => return false,
            "initialized" => self.register_watchers(),
            "textDocument/didOpen" => {
                if let Ok(p) = serde_json::from_value::<lsp::DidOpenTextDocumentParams>(params) {
                    self.set_text(p.text_document.uri, p.text_document.text);
                }
            }
            "textDocument/didChange" => {
                if let Ok(p) = serde_json::from_value::<lsp::DidChangeTextDocumentParams>(params) {
                    if let Some(change) = p.content_changes.into_iter().last() {
                        self.set_text(p.text_document.uri, change.text);
                    }
                }
            }
            "textDocument/didClose" => {
                if let Ok(p) = serde_json::from_value::<lsp::DidCloseTextDocumentParams>(params) {
                    if let Some(file) = file_of(&p.text_document.uri) {
                        self.docs.remove(&file);
                        self.phem_changed(&file, true);
                    }
                }
            }
            "workspace/didRenameFiles" => {
                // A rename in the editor, also the `RenameFile` of a rename: the same as a delete
                // and a create, for a client without a file watcher.
                if let Ok(p) = serde_json::from_value::<lsp::RenameFilesParams>(params) {
                    for m in self.moves_of(&p.files) {
                        self.file_changed(&m.old, lsp::FileChangeType::DELETED);
                        self.file_changed(&m.new, lsp::FileChangeType::CREATED);
                    }
                }
            }
            "workspace/didChangeWatchedFiles" => {
                if let Ok(p) = serde_json::from_value::<lsp::DidChangeWatchedFilesParams>(params) {
                    for change in p.changes {
                        if let Some(file) = file_of(&change.uri) {
                            self.file_changed(&file, change.typ);
                        }
                    }
                }
            }
            _ => {}
        }

        true
    }

    fn initialize(&mut self, params: lsp::InitializeParams) -> Value {
        // An empty `sourceDir` is the dirs of `autoload.psr-4` too.
        if let Some(dir) = params.initialization_options.as_ref().and_then(|o| o.get("sourceDir")).and_then(Value::as_str).filter(|d| !d.trim().is_empty()) {
            self.sources = Sources::new(Some(dir.trim().to_string()));
        }

        if let Some(dir) = params.initialization_options.as_ref().and_then(|o| o.get("buildDir")).and_then(Value::as_str).filter(|d| !d.trim().is_empty()) {
            self.build_dir = dir.trim().to_string();
        }

        #[allow(deprecated)]
        let folder = params.workspace_folders.as_ref().and_then(|f| f.first()).map(|f| f.uri.clone()).or(params.root_uri.clone());
        self.workspace = folder.as_ref().and_then(file_of);
        let caps = &params.capabilities;
        self.link_support = caps.text_document.as_ref().and_then(|t| t.definition.as_ref()).and_then(|d| d.link_support).unwrap_or(false);
        self.prepare_support = caps.text_document.as_ref().and_then(|t| t.rename.as_ref()).and_then(|r| r.prepare_support).unwrap_or(false);
        let workspace_edit = caps.workspace.as_ref().and_then(|w| w.workspace_edit.as_ref());
        let operation = |kind: lsp::ResourceOperationKind| workspace_edit.is_some_and(|e| e.document_changes == Some(true) && e.resource_operations.as_ref().is_some_and(|r| r.contains(&kind)));
        self.rename_file_support = operation(lsp::ResourceOperationKind::Rename);
        self.create_file_support = operation(lsp::ResourceOperationKind::Create);
        self.watch_registration = caps.workspace.as_ref().and_then(|w| w.did_change_watched_files.as_ref()).and_then(|d| d.dynamic_registration).unwrap_or(false);

        let rename_provider = if self.prepare_support {
            lsp::OneOf::Right(lsp::RenameOptions { prepare_provider: Some(true), work_done_progress_options: Default::default() })
        } else {
            lsp::OneOf::Left(true)
        };

        let capabilities = lsp::ServerCapabilities {
            text_document_sync: Some(lsp::TextDocumentSyncCapability::Kind(lsp::TextDocumentSyncKind::FULL)),
            completion_provider: Some(lsp::CompletionOptions {
                trigger_characters: Some(TRIGGER_CHARACTERS.iter().map(|c| c.to_string()).collect()),
                ..Default::default()
            }),
            hover_provider: Some(lsp::HoverProviderCapability::Simple(true)),
            signature_help_provider: Some(lsp::SignatureHelpOptions {
                trigger_characters: Some(vec!["(".into(), ",".into()]),
                ..Default::default()
            }),
            definition_provider: Some(lsp::OneOf::Left(true)),
            references_provider: Some(lsp::OneOf::Left(true)),
            document_highlight_provider: Some(lsp::OneOf::Left(true)),
            code_lens_provider: Some(lsp::CodeLensOptions { resolve_provider: Some(false) }),
            document_symbol_provider: Some(lsp::OneOf::Left(true)),
            workspace_symbol_provider: Some(lsp::OneOf::Left(true)),
            workspace: Some(lsp::WorkspaceServerCapabilities {
                workspace_folders: None,
                file_operations: Some(lsp::WorkspaceFileOperationsServerCapabilities {
                    will_rename: Some(lsp::FileOperationRegistrationOptions { filters: phem_files_and_folders() }),
                    did_rename: Some(lsp::FileOperationRegistrationOptions { filters: phem_files_and_folders() }),
                    ..Default::default()
                }),
            }),
            code_action_provider: Some(lsp::CodeActionProviderCapability::Options(lsp::CodeActionOptions {
                code_action_kinds: Some(vec![
                    lsp::CodeActionKind::QUICKFIX,
                    lsp::CodeActionKind::REFACTOR_EXTRACT,
                    lsp::CodeActionKind::REFACTOR_REWRITE,
                    lsp::CodeActionKind::SOURCE_ORGANIZE_IMPORTS,
                ]),
                ..Default::default()
            })),
            rename_provider: Some(rename_provider),
            linked_editing_range_provider: Some(lsp::LinkedEditingRangeServerCapabilities::Simple(true)),
            folding_range_provider: Some(lsp::FoldingRangeProviderCapability::Simple(true)),
            document_formatting_provider: Some(lsp::OneOf::Left(true)),
            semantic_tokens_provider: Some(lsp::SemanticTokensServerCapabilities::SemanticTokensOptions(lsp::SemanticTokensOptions {
                legend: lsp::SemanticTokensLegend {
                    token_types: TokenType::LEGEND.iter().map(|t| lsp::SemanticTokenType::new(t)).collect(),
                    token_modifiers: MODIFIERS.iter().map(|m| lsp::SemanticTokenModifier::new(m)).collect(),
                },
                full: Some(lsp::SemanticTokensFullOptions::Bool(true)),
                range: None,
                work_done_progress_options: Default::default(),
            })),
            ..Default::default()
        };

        json!({
            "capabilities": capabilities,
            "serverInfo": { "name": "phemc", "version": env!("CARGO_PKG_VERSION") },
        })
    }

    /// Asks the client to send the changes of the files that the index reads.
    fn register_watchers(&mut self) {
        if !self.watch_registration {
            return;
        }

        let watchers: Vec<_> = ["**/*.phem", "**/*.php", "**/composer.json", "**/composer/installed.json", "**/assets/**"]
            .iter()
            .map(|g| lsp::FileSystemWatcher { glob_pattern: lsp::GlobPattern::String(g.to_string()), kind: None })
            .collect();
        let registration = lsp::Registration {
            id: "phem-watch".into(),
            method: "workspace/didChangeWatchedFiles".into(),
            register_options: Some(json!({ "watchers": watchers })),
        };

        self.next_id += 1;
        let id = format!("phem-{}", self.next_id);
        self.send(json!({
            "jsonrpc": "2.0",
            "id": id,
            "method": "client/registerCapability",
            "params": lsp::RegistrationParams { registrations: vec![registration] },
        }));
    }

    fn root_of(&mut self, file: &Path) -> PathBuf {
        let dir = file.parent().unwrap_or(file).to_path_buf();
        if let Some(root) = self.roots.get(&dir) {
            return root.clone();
        }

        let root = find_root(file, self.workspace.as_deref());
        self.roots.insert(dir, root.clone());
        root
    }

    /// The project of a file, loaded on demand.
    fn project(&mut self, file: &Path) -> (PathBuf, &mut Project) {
        let root = self.root_of(file);
        if !self.projects.contains_key(&root) {
            let mut project = Project::load(&root);

            // The open documents replace the files on disk, also the files of the packages.
            for (path, doc) in self.docs.iter().filter(|(p, _)| p.extension().is_some_and(|e| e == "phem")) {
                if path.starts_with(&root) {
                    project.update_phem(path, Some(&doc.text));
                } else {
                    project.package_changed(path, Some(&doc.text));
                }
            }

            self.projects.insert(root.clone(), project);
        }

        let project = self.projects.get_mut(&root).unwrap();
        (root, project)
    }

    fn set_text(&mut self, uri: lsp::Url, text: String) {
        let Some(file) = file_of(&uri) else { return };

        self.docs.insert(file.clone(), Document { uri, text });
        self.phem_changed(&file, false);
    }

    /// A `.phem` file changed: in an open document, or on disk (`on_disk`: also a closed
    /// document, whose text is the one on disk again). The projects that install the package of
    /// the file index it again too.
    fn phem_changed(&mut self, file: &Path, on_disk: bool) {
        // The quick fixes have the offsets of the old text, until the next check.
        self.fixes.remove(file);

        if file.extension().is_none_or(|e| e != "phem") {
            return;
        }

        let root = self.root_of(file);
        let text = self.docs.get(file).map(|d| d.text.clone());
        if let Some(project) = self.projects.get_mut(&root) {
            project.update_phem(file, text.as_deref());
        }

        for project in self.projects.values_mut() {
            project.package_changed(file, text.as_deref());
        }

        self.check_again(file, root, on_disk);
    }

    /// Marks the projects that compile a `.phem` file as dirty (see `Sources::compiling()`): the
    /// projects that install its package (in `vendor/`, or through a link), else the project of
    /// the file. The workspace and the project that installs the file in `vendor/` are known
    /// projects, also before the first check. A change on disk can change the roots (a new source
    /// dir, a new package root): see `Sources::changed()`.
    fn check_again(&mut self, file: &Path, root: PathBuf, on_disk: bool) {
        let known: Vec<PathBuf> = self.workspace.clone().into_iter().chain(installer_root(file, self.workspace.as_deref())).collect();
        if on_disk {
            let candidates: Vec<PathBuf> = known.iter().cloned().chain([root.clone()]).collect();
            self.sources.changed(file, &candidates);
        }

        for project in &known {
            self.sources.of(project);
        }

        // A new file in a source dir with no `.phem` file on disk.
        self.sources.reach(&root, file);

        let compiling = self.sources.compiling(file);
        if compiling.is_empty() {
            self.dirty.insert(root);
        } else {
            self.dirty.extend(compiling);
        }
    }

    fn file_changed(&mut self, file: &Path, typ: lsp::FileChangeType) {
        let name = file.file_name().map(|n| n.to_string_lossy().into_owned()).unwrap_or_default();
        if name == "composer.json" || name == "installed.json" {
            // A Composer update: index the projects again, read their source roots again, and check
            // them again (a package can add or remove components). An error of the roots shows
            // again if it is still there.
            self.dirty.extend(self.projects.keys().chain(self.published.keys()).cloned());
            self.projects.clear();
            self.roots.clear();
            self.sources.clear();
            self.root_errors.clear();
            return;
        }

        // A new or a deleted asset of the app: the check of the `asset()` paths runs again. The
        // packages, `node_modules/` and the compiled assets in `public/` do not count.
        if typ != lsp::FileChangeType::CHANGED {
            let roots: Vec<PathBuf> = self.projects.keys().chain(self.published.keys()).filter(|r| is_app_asset(r, file)).cloned().collect();
            self.dirty.extend(roots);
        }

        // A Stimulus controller of the app, or the controllers of the packages: the completion
        // reads them again.
        let mut stimulus = false;
        for project in self.projects.values().filter(|p| p.stimulus.watches(file)) {
            project.stimulus.changed();
            stimulus = true;
        }

        if stimulus {
            return;
        }

        if name.ends_with(".phem") {
            if typ == lsp::FileChangeType::DELETED {
                let root = self.root_of(file);
                if let Some(project) = self.projects.get_mut(&root) {
                    project.delete_phem(file);
                }

                for project in self.projects.values_mut() {
                    project.package_changed(file, None);
                }

                self.check_again(file, root, true);
            } else if !self.docs.contains_key(file) {
                self.phem_changed(file, true);
            }

            return;
        }

        // A changed class file: the app index reads it again (the class index checks the
        // modification time).
        if name.ends_with(".php") && typ == lsp::FileChangeType::CHANGED {
            for project in self.projects.values() {
                project.app.changed(file);
            }
        }

        // A new or a deleted class file: index the project again. The files in the Composer vendor
        // dir, `var/` (caches), and `node_modules/` do not count.
        if name.ends_with(".php") && typ != lsp::FileChangeType::CHANGED {
            let root = self.root_of(file);
            let inside = file.strip_prefix(&root).ok().and_then(|r| r.components().next()).map(|c| c.as_os_str().to_string_lossy().into_owned());
            if !matches!(inside.as_deref(), Some("var" | "node_modules")) && !file.starts_with(phemc_sources::vendor_dir(&root)) {
                self.projects.remove(&root);
            }

            // A project that indexes the file through a link in `vendor/` (a Composer path
            // repository) also indexes it again. A deleted file has no real path: its directory
            // has one.
            if let Some(real) = file.parent().and_then(|d| std::fs::canonicalize(d).ok()) {
                self.projects.retain(|_, p| !p.indexes(&real));
            }
        }
    }

    /// Checks the dirty projects and publishes their diagnostics.
    fn check_dirty(&mut self) {
        let open: HashMap<PathBuf, String> = self.docs.iter().map(|(p, d)| (p.clone(), d.text.clone())).collect();

        // All the known projects first: a package that another project installs does not check
        // itself.
        let dirty = std::mem::take(&mut self.dirty);
        for project in dirty.iter().chain(&self.workspace.clone()) {
            self.sources.of(project);
        }

        for root in dirty {
            if self.sources.installed_elsewhere(&root) {
                // Its diagnostics go away, except on the files that another project publishes.
                let before = self.published.remove(&root).unwrap_or_default();
                let others: BTreeSet<PathBuf> = self.published.values().flatten().cloned().collect();
                for file in before.difference(&others) {
                    self.publish(file, vec![]);
                }

                continue;
            }

            let checked = check::check(&root, self.sources.of(&root), &open);
            self.root_error(&root, checked.error);

            // The asset paths of the files of the app (not of the installed packages).
            let assets = self.projects.get(&root).map_or_else(|| Assets::new(&root).mapping(), |p| p.assets.mapping());
            let vendor = phemc_sources::vendor_dir(&root);

            let mut now = BTreeSet::new();
            for f in &checked.files {
                let unknown = if f.file.starts_with(&root) && !f.file.starts_with(&vendor) { unknown_assets(&f.text, &assets) } else { vec![] };
                if f.diags.is_empty() && unknown.is_empty() {
                    continue;
                }

                now.insert(f.file.clone());
                let mut fixes = Vec::new();
                let mut diagnostics: Vec<lsp::Diagnostic> = unknown.into_iter().map(|u| asset_diagnostic(&f.text, &u)).collect();
                for d in &f.diags {
                    let diagnostic = lsp::Diagnostic {
                        range: range(&f.text, d.span.start, check::end_of(&f.text, d.span.start, d.span.end)),
                        severity: Some(severity(d.severity)),
                        code: Some(lsp::NumberOrString::String(d.code.to_string())),
                        source: Some("phemc".into()),
                        message: check::message(d),
                        tags: d.unnecessary.then(|| vec![lsp::DiagnosticTag::UNNECESSARY]),
                        ..Default::default()
                    };

                    let text_fixes = fixes::text_fixes(&f.text, d);
                    let preferred = text_fixes.len() == 1;
                    for fix in text_fixes {
                        let edits = fix.edits.into_iter().map(|((start, end), new_text)| lsp::TextEdit { range: range(&f.text, start, end), new_text }).collect();
                        fixes.push(QuickFix { title: fix.title, diagnostic: diagnostic.clone(), edits, preferred });
                    }

                    diagnostics.push(diagnostic);
                }

                self.publish(&f.file, diagnostics);
                if !fixes.is_empty() {
                    self.fixes.insert(f.file.clone(), fixes);
                }
            }

            let before = self.published.insert(root.clone(), now.clone()).unwrap_or_default();
            for file in before.difference(&now) {
                self.publish(file, vec![]);
            }
        }
    }

    /// Shows an error of the source roots of a project (a wrong package root) one time: the check
    /// runs on each change.
    fn root_error(&mut self, root: &Path, error: Option<String>) {
        let Some(error) = error else {
            self.root_errors.remove(root);
            return;
        };

        if self.root_errors.get(root) == Some(&error) {
            return;
        }

        self.notify("window/showMessage", lsp::ShowMessageParams { typ: lsp::MessageType::ERROR, message: format!("phemc: {error}") });
        self.root_errors.insert(root.to_path_buf(), error);
    }

    fn publish(&mut self, file: &Path, diagnostics: Vec<lsp::Diagnostic>) {
        self.fixes.remove(file);

        let uri = match self.docs.get(file) {
            Some(d) => d.uri.clone(),
            None => match lsp::Url::from_file_path(file) {
                Ok(u) => u,
                Err(()) => return,
            },
        };

        self.notify("textDocument/publishDiagnostics", lsp::PublishDiagnosticsParams { uri, diagnostics, version: None });
    }

    /// The quick fixes of the diagnostics in the range of the request, the refactors of the
    /// selected markup, and Organize Imports.
    fn code_action(&mut self, p: lsp::CodeActionParams) -> Value {
        let Some(file) = file_of(&p.text_document.uri) else { return Value::Null };

        let mut actions: Vec<lsp::CodeActionOrCommand> = self
            .fixes
            .get(&file)
            .into_iter()
            .flatten()
            .filter(|f| f.diagnostic.range.start <= p.range.end && p.range.start <= f.diagnostic.range.end)
            .map(|f| {
                lsp::CodeActionOrCommand::CodeAction(lsp::CodeAction {
                    title: f.title.clone(),
                    kind: Some(lsp::CodeActionKind::QUICKFIX),
                    diagnostics: Some(vec![f.diagnostic.clone()]),
                    edit: Some(lsp::WorkspaceEdit { changes: Some(HashMap::from([(p.text_document.uri.clone(), f.edits.clone())])), ..Default::default() }),
                    is_preferred: Some(f.preferred),
                    ..Default::default()
                })
            })
            .collect();

        actions.extend(self.refactors(&file, &p));
        if let Some(action) = self.organize_imports(&file, &p) {
            actions.push(action);
        }

        json!(actions)
    }

    /// Wrap with Element and Extract Component, on the selected markup of a `.phem` file.
    fn refactors(&mut self, file: &Path, p: &lsp::CodeActionParams) -> Vec<lsp::CodeActionOrCommand> {
        if file.extension().is_none_or(|e| e != "phem") {
            return Vec::new();
        }

        let text = match self.docs.get(file) {
            Some(d) => d.text.clone(),
            None => std::fs::read_to_string(file).unwrap_or_default(),
        };

        let Ok(lexed) = phemc_syntax::php::lex(&text) else { return Vec::new() };
        let (start, end) = (offset_of(&text, p.range.start), offset_of(&text, p.range.end));
        let Some(selected) = selection::selected(&text, &lexed.markups, start, end) else { return Vec::new() };

        let uri = &p.text_document.uri;
        let replace = |new_text: String| lsp::TextEdit { range: range(&text, selected.span.start, selected.span.end), new_text };
        let mut actions = Vec::new();

        let kind = lsp::CodeActionKind::REFACTOR_REWRITE;
        if asks(p, &kind) {
            actions.push(lsp::CodeActionOrCommand::CodeAction(lsp::CodeAction {
                title: "Wrap with Element".into(),
                kind: Some(kind),
                edit: Some(lsp::WorkspaceEdit { changes: Some(HashMap::from([(uri.clone(), vec![replace(wrap::wrap(&text, selected.span, &selected.nodes))])])), ..Default::default() }),
                ..Default::default()
            }));
        }

        // The new component needs a new file. Its work is too slow for the automatic requests of
        // each cursor move: the user asks for it (the refactor menu, `Ctrl+.`).
        let kind = lsp::CodeActionKind::REFACTOR_EXTRACT;
        let automatic = p.context.trigger_kind == Some(lsp::CodeActionTriggerKind::AUTOMATIC);
        if !self.create_file_support || automatic || !asks(p, &kind) {
            return actions;
        }

        let info = phemc_analyze::scan(&file.to_string_lossy(), &text, &lexed);
        let extraction = self
            .with_index(uri, |index, _| {
                let env = TwigEnv::new(index, Some(selected.literal), selected.span.start);

                extract::extract(file, &text, &info, &env, &selected)
            })
            .flatten();
        let Some(extraction) = extraction else { return actions };
        let Ok(new_uri) = lsp::Url::from_file_path(&extraction.file) else { return actions };

        let edit = |uri: lsp::Url, edit: lsp::TextEdit| {
            let text_document = lsp::OptionalVersionedTextDocumentIdentifier { uri, version: None };

            lsp::DocumentChangeOperation::Edit(lsp::TextDocumentEdit { text_document, edits: vec![lsp::OneOf::Left(edit)] })
        };

        let create = lsp::CreateFile { uri: new_uri.clone(), options: Some(lsp::CreateFileOptions { overwrite: Some(false), ignore_if_exists: Some(false) }), annotation_id: None };
        let start = lsp::Position::new(0, 0);
        let operations = vec![
            lsp::DocumentChangeOperation::Op(lsp::ResourceOp::Create(create)),
            edit(new_uri, lsp::TextEdit { range: lsp::Range::new(start, start), new_text: extraction.text }),
            edit(uri.clone(), replace(extraction.tag)),
        ];

        actions.push(lsp::CodeActionOrCommand::CodeAction(lsp::CodeAction {
            title: format!("Extract Component `{}`", extraction.name),
            kind: Some(kind),
            edit: Some(lsp::WorkspaceEdit { document_changes: Some(lsp::DocumentChanges::Operations(operations)), ..Default::default() }),
            ..Default::default()
        }));

        actions
    }

    /// Organize Imports on a `.phem` file, when the request asks for this kind of action and the
    /// imports change.
    fn organize_imports(&self, file: &Path, p: &lsp::CodeActionParams) -> Option<lsp::CodeActionOrCommand> {
        let kind = lsp::CodeActionKind::SOURCE_ORGANIZE_IMPORTS;
        if !asks(p, &kind) || file.extension().is_none_or(|e| e != "phem") {
            return None;
        }

        let text = match self.docs.get(file) {
            Some(d) => d.text.clone(),
            None => std::fs::read_to_string(file).ok()?,
        };

        let ((start, end), new_text) = organize::organize(&text)?;
        let edit = lsp::TextEdit { range: range(&text, start, end), new_text };

        Some(lsp::CodeActionOrCommand::CodeAction(lsp::CodeAction {
            title: "Organize Imports".into(),
            kind: Some(kind),
            edit: Some(lsp::WorkspaceEdit { changes: Some(HashMap::from([(p.text_document.uri.clone(), vec![edit])])), ..Default::default() }),
            ..Default::default()
        }))
    }

    /// The index of a request on a document, and the document text.
    fn with_index<T>(&mut self, uri: &lsp::Url, f: impl FnOnce(&Index, &str) -> T) -> Option<T> {
        let file = file_of(uri)?;
        let text = match self.docs.get(&file) {
            Some(d) => d.text.clone(),
            None => std::fs::read_to_string(&file).ok()?,
        };

        let (_, project) = self.project(&file);
        let index = Index::new(project, Source::new(file, text.clone()));
        Some(f(&index, &text))
    }

    /// The `.phem` sources of the project of a document, for a request on the document.
    fn with_usages<T>(&mut self, uri: &lsp::Url, f: impl FnOnce(&Usages, &Index) -> T) -> Option<T> {
        let file = file_of(uri)?;
        let open: HashMap<PathBuf, String> = self.docs.iter().map(|(p, d)| (p.clone(), d.text.clone())).collect();

        let (_, project) = self.project(&file);
        let usages = Usages::load(project, &open);
        let index = usages.index(&file)?;

        Some(f(&usages, &index))
    }

    fn completion(&mut self, params: lsp::CompletionParams) -> Value {
        let pos = params.text_document_position;
        let trigger = params.context.and_then(|c| c.trigger_character).and_then(|c| c.chars().next());
        let items = self.with_index(&pos.text_document.uri, |index, text| {
            let offset = offset_of(text, pos.position);
            complete(index, offset, trigger).into_iter().map(|item| completion_item(text, item)).collect::<Vec<_>>()
        });
        json!(items.unwrap_or_default())
    }

    fn hover(&mut self, params: lsp::HoverParams) -> Value {
        let pos = params.text_document_position_params;
        let hover = self.with_index(&pos.text_document.uri, |index, text| {
            let symbol = symbol_at(index, offset_of(text, pos.position))?;
            Some(lsp::Hover {
                contents: lsp::HoverContents::Markup(lsp::MarkupContent { kind: lsp::MarkupKind::Markdown, value: symbol.hover? }),
                range: Some(range(text, symbol.range.0, symbol.range.1)),
            })
        });
        json!(hover.flatten())
    }

    /// The signature of the call at the cursor, with its active parameter.
    fn signature_help(&mut self, params: lsp::SignatureHelpParams) -> Value {
        let pos = params.text_document_position_params;
        let help = self.with_index(&pos.text_document.uri, |index, text| {
            let signature = signature_at(index, offset_of(text, pos.position))?;
            let signatures = signature.overloads.iter().map(signature_information).collect();

            Some(lsp::SignatureHelp {
                signatures,
                active_signature: Some(signature.active as u32),
                active_parameter: active_parameter(signature.current()),
            })
        });
        json!(help.flatten())
    }

    fn definition(&mut self, params: lsp::GotoDefinitionParams) -> Value {
        let pos = params.text_document_position_params;
        let link_support = self.link_support;
        let current = file_of(&pos.text_document.uri);

        // The other open documents: the offset of a declaration in one of them must come from
        // its text in the editor, not from the file on disk.
        let open: HashMap<PathBuf, Rc<Source>> = self
            .docs
            .iter()
            .filter(|(p, _)| Some(*p) != current.as_ref())
            .map(|(p, d)| (p.clone(), Source::new(p.clone(), d.text.clone())))
            .collect();

        let result = self.with_index(&pos.text_document.uri, |index, text| {
            let index = Index::new(index.project, index.current.clone()).with_open(Rc::new(open));
            let offset = offset_of(text, pos.position);
            let (origin, location) = match symbol_at(&index, offset).and_then(|s| Some((s.range, s.location?))) {
                Some(found) => found,
                // A declaration goes to itself: the editor then shows its references.
                None => {
                    let d = declaration_at(&index.current.parsed, &index.current.file, offset)?;
                    (d.range(), d.location)
                }
            };

            // The start of a file needs no text: an asset can be an image.
            let at = if location.offset == 0 {
                lsp::Range::default()
            } else {
                range(&index.source(&location.file)?.text, location.offset, location.offset)
            };
            let uri = lsp::Url::from_file_path(&location.file).ok()?;

            Some(if link_support {
                lsp::GotoDefinitionResponse::Link(vec![lsp::LocationLink {
                    origin_selection_range: Some(range(text, origin.0, origin.1)),
                    target_uri: uri,
                    target_range: at,
                    target_selection_range: at,
                }])
            } else {
                lsp::GotoDefinitionResponse::Scalar(lsp::Location { uri, range: at })
            })
        });
        json!(result.flatten())
    }

    fn references(&mut self, params: lsp::ReferenceParams) -> Value {
        let pos = params.text_document_position;
        let include_declaration = params.context.include_declaration;
        let result = self.with_usages(&pos.text_document.uri, |usages, index| {
            let target = target_at(index, offset_of(&index.current.text, pos.position))?;
            let mut list = usages.find(std::slice::from_ref(&target)).pop().unwrap_or_default();
            // A PHP built-in symbol has no declaration in the project.
            if include_declaration && !is_built_in(&target) {
                list.insert(0, Reference { file: target.location.file.clone(), range: target.range() });
            }

            Some(list.iter().filter_map(|r| location_of(index, r)).collect::<Vec<_>>())
        });
        json!(result.flatten())
    }

    /// The names in the document of the declaration at a position. The editor asks on each move
    /// of the cursor, so the search reads only the open documents, not the files of the project.
    fn document_highlight(&mut self, params: lsp::DocumentHighlightParams) -> Value {
        let pos = params.text_document_position_params;
        let Some(file) = file_of(&pos.text_document.uri) else { return Value::Null };

        let open: Vec<(PathBuf, String)> = self.docs.iter().map(|(p, d)| (p.clone(), d.text.clone())).collect();

        let (_, project) = self.project(&file);
        let sources = open.into_iter().filter(|(p, _)| project.phem.contains_key(p)).map(|(p, text)| Source::new(p, text)).collect();
        let usages = Usages::new(project, sources);
        let Some(index) = usages.index(&file) else { return Value::Null };

        let text = index.current.text.as_str();
        let list = highlights(&usages, &index, offset_of(text, pos.position));
        if list.is_empty() {
            return Value::Null;
        }

        let kind = |write: bool| if write { lsp::DocumentHighlightKind::WRITE } else { lsp::DocumentHighlightKind::READ };

        json!(list.iter().map(|h| lsp::DocumentHighlight { range: range(text, h.range.0, h.range.1), kind: Some(kind(h.write)) }).collect::<Vec<_>>())
    }

    /// The name to rename at a position: its range and its text. `null` when no declaration has
    /// its name there, and an error when the server refuses the rename.
    fn prepare_rename(&mut self, params: lsp::TextDocumentPositionParams) -> Result<Value, (i64, String)> {
        // The open documents, as for the rename: a declaration in a document with changes has
        // the offsets of its text.
        let target = self.with_usages(&params.text_document.uri, |_, index| {
            let text = index.current.text.as_str();
            let target = rename::prepare(index, offset_of(text, params.position))?;

            Ok(target.map(|t| json!({ "range": range(text, t.range.0, t.range.1), "placeholder": text[t.range.0..t.range.1] })))
        });

        match target {
            Some(Ok(target)) => Ok(json!(target)),
            Some(Err(message)) => Err((REQUEST_FAILED, message)),
            None => Ok(Value::Null),
        }
    }

    /// The edits of a rename, in all the `.phem` files of the project, and the new name of the
    /// file of the declaration when the client can rename a file. An error when the server
    /// refuses the rename.
    fn rename(&mut self, params: lsp::RenameParams) -> Result<Value, (i64, String)> {
        let pos = params.text_document_position;
        let result = self.with_usages(&pos.text_document.uri, |usages, index| {
            let rename = rename::rename(usages, index, offset_of(&index.current.text, pos.position), &params.new_name)?;

            // The ranges come from the text of each source.
            let list = rename.edits.into_iter().filter_map(|e| {
                let source = index.source(&e.file)?;

                Some((e.file, lsp::TextEdit { range: range(&source.text, e.range.0, e.range.1), new_text: e.text }))
            });

            Ok((list.collect::<Vec<_>>(), rename.file))
        });

        let (edits, file): (Vec<(PathBuf, lsp::TextEdit)>, Option<rename::FileRename>) = match result {
            Some(Ok(result)) => result,
            Some(Err(message)) => return Err((REQUEST_FAILED, message)),
            None => return Ok(Value::Null),
        };

        let changes = self.changes_of(edits);

        let file = file.filter(|_| self.rename_file_support).and_then(|f| Some((self.uri_of(&f.old)?, lsp::Url::from_file_path(&f.new).ok()?)));
        let Some((old_uri, new_uri)) = file else {
            return Ok(json!(lsp::WorkspaceEdit { changes: Some(changes.into_iter().collect()), ..Default::default() }));
        };

        // The text edits use the old URI, so the file gets its new name after them.
        let mut operations: Vec<lsp::DocumentChangeOperation> = changes
            .into_iter()
            .map(|(uri, list)| {
                let text_document = lsp::OptionalVersionedTextDocumentIdentifier { uri, version: None };

                lsp::DocumentChangeOperation::Edit(lsp::TextDocumentEdit { text_document, edits: list.into_iter().map(lsp::OneOf::Left).collect() })
            })
            .collect();

        operations.push(lsp::DocumentChangeOperation::Op(lsp::ResourceOp::Rename(lsp::RenameFile { old_uri, new_uri, options: None, annotation_id: None })));

        Ok(json!(lsp::WorkspaceEdit { document_changes: Some(lsp::DocumentChanges::Operations(operations)), ..Default::default() }))
    }

    /// The edits of each URI, in the order of the files. Two paths can have the same URI.
    fn changes_of(&self, edits: Vec<(PathBuf, lsp::TextEdit)>) -> Vec<(lsp::Url, Vec<lsp::TextEdit>)> {
        let mut changes: Vec<(lsp::Url, Vec<lsp::TextEdit>)> = Vec::new();
        for (file, edit) in edits {
            let Some(uri) = self.uri_of(&file) else { continue };
            match changes.iter_mut().find(|(u, _)| *u == uri) {
                Some((_, list)) => list.push(edit),
                None => changes.push((uri, vec![edit])),
            }
        }

        changes
    }

    /// The edits before the client moves `.phem` files or folders: the namespaces and the names
    /// of the moved files (see [`moves`]). `null` when nothing changes.
    fn will_rename_files(&mut self, params: lsp::RenameFilesParams) -> Value {
        // The moves of each project.
        let mut projects: BTreeMap<PathBuf, Vec<Move>> = BTreeMap::new();
        for m in self.moves_of(&params.files) {
            projects.entry(self.root_of(&m.old)).or_default().push(m);
        }

        let mut edits = Vec::new();
        for moves in projects.values() {
            let Some(first) = lsp::Url::from_file_path(&moves[0].old).ok() else { continue };

            let list = self.with_usages(&first, |usages, index| {
                // The ranges come from the text of each source.
                let list = moves::edits(usages, index, moves).into_iter().filter_map(|e| {
                    let source = index.source(&e.file)?;

                    Some((e.file, lsp::TextEdit { range: range(&source.text, e.range.0, e.range.1), new_text: e.text }))
                });

                list.collect::<Vec<_>>()
            });

            edits.extend(list.unwrap_or_default());
        }

        let changes = self.changes_of(edits);
        if changes.is_empty() {
            return Value::Null;
        }

        json!(lsp::WorkspaceEdit { changes: Some(changes.into_iter().collect()), ..Default::default() })
    }

    /// The `.phem` files of the renamed files and folders: a folder moves each `.phem` file of
    /// its project in it. The project loads first, also before its first request.
    fn moves_of(&mut self, files: &[lsp::FileRename]) -> Vec<Move> {
        let mut list = Vec::new();
        for f in files {
            let (Ok(old), Ok(new)) = (lsp::Url::parse(&f.old_uri), lsp::Url::parse(&f.new_uri)) else { continue };
            let (Some(old), Some(new)) = (file_of(&old), file_of(&new)) else { continue };

            if old.extension().is_some_and(|e| e == "phem") {
                list.push(Move { old, new });
                continue;
            }

            self.project(&old.join("composer.json"));

            let inner = self.projects.values().flat_map(|p| p.phem.keys()).filter_map(|file| Some((file, file.strip_prefix(&old).ok()?)));
            list.extend(inner.map(|(file, rel)| Move { old: file.clone(), new: new.join(rel) }));
        }

        list.sort_by(|a, b| a.old.cmp(&b.old));
        list.dedup();

        list
    }

    /// The URI of a file: the URI of the client for an open document.
    fn uri_of(&self, file: &Path) -> Option<lsp::Url> {
        match self.docs.get(file) {
            Some(d) => Some(d.uri.clone()),
            None => lsp::Url::from_file_path(file).ok(),
        }
    }

    /// A usage count above each function, class, and method of a document.
    fn code_lens(&mut self, params: lsp::CodeLensParams) -> Value {
        let uri = params.text_document.uri;
        let lenses = self.with_usages(&uri, |usages, index| {
            let source = &index.current;
            let targets = counted(&source.parsed, &source.file);
            let found = usages.find(&targets);

            targets
                .iter()
                .zip(found)
                .map(|(target, list)| {
                    let at = range(&source.text, target.range().0, target.range().1);
                    let locations: Vec<_> = list.iter().filter_map(|r| location_of(index, r)).collect();
                    let title = if list.len() == 1 { "1 usage".to_string() } else { format!("{} usages", list.len()) };
                    lsp::CodeLens {
                        range: at,
                        command: Some(lsp::Command { title, command: SHOW_REFERENCES.into(), arguments: Some(vec![json!(uri), json!(at.start), json!(locations)]) }),
                        data: None,
                    }
                })
                .collect::<Vec<_>>()
        });
        json!(lenses.unwrap_or_default())
    }

    fn document_symbol(&mut self, params: lsp::DocumentSymbolParams) -> Value {
        let Some(file) = file_of(&params.text_document.uri) else { return Value::Null };

        let text = match self.docs.get(&file) {
            Some(d) => d.text.clone(),
            None => return Value::Null,
        };

        let source = Source::new(file, text);
        let list: Vec<_> = document_symbols(&source.parsed, &source.text).into_iter().map(|s| outline(&source.text, s)).collect();
        json!(list)
    }

    /// The components and the pages of the loaded projects, and of the project of the workspace.
    fn workspace_symbol(&mut self, params: lsp::WorkspaceSymbolParams) -> Value {
        if let Some(workspace) = self.workspace.clone() {
            self.project(&workspace.join("composer.json"));
        }

        // A package that two projects install has its files in the two projects.
        let mut seen = BTreeSet::new();
        let mut texts: HashMap<PathBuf, Option<String>> = HashMap::new();
        let mut list = Vec::new();
        for project in self.projects.values() {
            let files = project.phem.iter().map(|(f, p)| (f.as_path(), p.as_ref()));
            for found in workspace_symbols(files, &params.query) {
                if !seen.insert((found.file.clone(), found.name.clone(), found.kind)) {
                    continue;
                }

                let text = texts.entry(found.file.clone()).or_insert_with(|| match self.docs.get(&found.file) {
                    Some(d) => Some(d.text.clone()),
                    None => std::fs::read_to_string(&found.file).ok(),
                });
                let (Some(text), Ok(uri)) = (text.as_deref(), lsp::Url::from_file_path(&found.file)) else { continue };

                list.push(workspace_symbol_info(text, uri, found));
            }
        }

        json!(list)
    }

    fn twig_delimiters(&mut self, params: lsp::TextDocumentIdentifier) -> Value {
        let Some(doc) = file_of(&params.uri).and_then(|f| self.docs.get(&f)) else { return json!([]) };
        let ranges: Vec<_> = scan(&doc.text).delimiters.into_iter().map(|(s, e)| range(&doc.text, s, e)).collect();
        json!(ranges)
    }

    /// The folding ranges of a document. They need only its text, not the project.
    fn folding_range(&mut self, params: lsp::FoldingRangeParams) -> Value {
        let Some(doc) = file_of(&params.text_document.uri).and_then(|f| self.docs.get(&f)) else { return json!([]) };

        let kind = |kind: FoldKind| match kind {
            FoldKind::Region => None,
            FoldKind::Imports => Some(lsp::FoldingRangeKind::Imports),
            FoldKind::Comment => Some(lsp::FoldingRangeKind::Comment),
            FoldKind::Marker => Some(lsp::FoldingRangeKind::Region),
        };
        let folds = folding_ranges(&doc.text, &parse(&doc.text), &scan(&doc.text));

        json!(folds.iter().map(|f| lsp::FoldingRange { start_line: f.start, end_line: f.end, kind: kind(f.kind), ..Default::default() }).collect::<Vec<_>>())
    }

    /// The edits that format the markup of a document. They need only its text. A document that
    /// does not parse gets no edits.
    fn formatting(&mut self, params: lsp::DocumentFormattingParams) -> Value {
        let Some(doc) = file_of(&params.text_document.uri).and_then(|f| self.docs.get(&f)) else { return json!([]) };

        // The same limits as `phemc fmt --indent`: from 1 to 16 spaces.
        let indent = if params.options.insert_spaces { Indent::Spaces((params.options.tab_size as usize).clamp(1, 16)) } else { Indent::Tab };
        let Ok(edits) = phemc_fmt::edits(&doc.text, &Options { indent }) else { return json!([]) };

        json!(edits.iter().map(|e| lsp::TextEdit { range: range(&doc.text, e.span.start, e.span.end), new_text: e.text.clone() }).collect::<Vec<_>>())
    }

    /// The semantic tokens of a document, encoded as the protocol wants: each token is relative
    /// to the token before it.
    fn semantic_tokens(&mut self, params: lsp::SemanticTokensParams) -> Value {
        let tokens = self.with_index(&params.text_document.uri, |index, text| {
            let mut data = Vec::new();
            let mut last = lsp::Position { line: 0, character: 0 };
            for token in semantic_tokens(index) {
                let start = position(text, token.range.0);
                let length = text[token.range.0..token.range.1].encode_utf16().count() as u32;
                let delta_start = if start.line == last.line { start.character - last.character } else { start.character };

                data.push(lsp::SemanticToken { delta_line: start.line - last.line, delta_start, length, token_type: token.ty as u32, token_modifiers_bitset: token.modifiers });
                last = start;
            }

            data
        });

        json!(lsp::SemanticTokens { result_id: None, data: tokens.unwrap_or_default() })
    }

    /// The names of the tag pair at the cursor: a change of one name also changes the other.
    fn linked_editing_range(&mut self, params: lsp::LinkedEditingRangeParams) -> Value {
        let p = params.text_document_position_params;
        let Some(doc) = file_of(&p.text_document.uri).and_then(|f| self.docs.get(&f)) else { return Value::Null };
        let Some(names) = linked_names(&doc.text, offset_of(&doc.text, p.position)) else { return Value::Null };

        json!(lsp::LinkedEditingRanges {
            ranges: names.iter().map(|&(s, e)| range(&doc.text, s, e)).collect(),
            word_pattern: Some(TAG_NAME_PATTERN.into()),
        })
    }

    fn closing_tag(&mut self, params: lsp::TextDocumentPositionParams) -> Value {
        let Some(doc) = file_of(&params.text_document.uri).and_then(|f| self.docs.get(&f)) else { return Value::Null };

        json!(closing_tag(&doc.text, offset_of(&doc.text, params.position)))
    }

    /// The compiled files of a document. The project that compiles the file has them: the project
    /// that installs its package, else the project of the file. The PHP file keeps the line
    /// numbers of the `.phem` file, so its line is the line of the position.
    fn compiled_files(&mut self, params: lsp::TextDocumentPositionParams) -> Result<Value, (i64, String)> {
        let failed = |message: &str| (REQUEST_FAILED, message.to_string());
        let Some(file) = file_of(&params.text_document.uri).filter(|f| f.extension().is_some_and(|e| e == "phem")) else {
            return Err(failed("Not a .phem file."));
        };

        let text = match self.docs.get(&file) {
            Some(doc) => doc.text.clone(),
            None => std::fs::read_to_string(&file).unwrap_or_default(),
        };

        let root = self.root_of(&file);
        self.sources.of(&root);
        let mut compiling = self.sources.compiling(&file);
        compiling.sort();
        let project = if compiling.is_empty() || compiling.contains(&root) { root } else { compiling.remove(0) };
        let Some((key, source)) = self.sources.key(&project, &file) else {
            return Err(failed("This file is not in a source directory of the project."));
        };

        let build = project.join(&self.build_dir);
        let output = compiled(&build, &self.build_dir, &key, &source, &text, offset_of(&text, params.position)).map_err(|m| failed(&m))?;
        let uri = |path: &Path| lsp::Url::from_file_path(path).ok();
        let templates: Vec<Value> = output
            .templates
            .iter()
            .map(|t| json!({ "uri": uri(&t.path), "name": t.name, "line": t.line, "current": t.current }))
            .collect();

        Ok(json!({
            "php": output.php.as_deref().map(|p| json!({ "uri": uri(p), "line": params.position.line })),
            "templates": templates,
        }))
    }
}

/// The LSP location of a reference.
fn location_of(index: &Index, reference: &Reference) -> Option<lsp::Location> {
    let source = index.source(&reference.file)?;
    let uri = lsp::Url::from_file_path(&reference.file).ok()?;

    Some(lsp::Location { uri, range: range(&source.text, reference.range.0, reference.range.1) })
}

fn file_of(uri: &lsp::Url) -> Option<PathBuf> {
    if uri.scheme() != "file" {
        return None;
    }

    uri.to_file_path().ok()
}

/// The byte offset of an LSP position. The character counts UTF-16 code units.
/// The request asks for actions of this kind: it has no `only`, or a kind in `only` is this kind
/// or one of its parents (`refactor` for `refactor.extract`).
fn asks(p: &lsp::CodeActionParams, kind: &lsp::CodeActionKind) -> bool {
    p.context.only.as_ref().is_none_or(|only| only.iter().any(|k| kind.as_str() == k.as_str() || kind.as_str().starts_with(&format!("{}.", k.as_str()))))
}

pub fn offset_of(text: &str, pos: lsp::Position) -> usize {
    let mut line_start = 0;
    for _ in 0..pos.line {
        match text[line_start..].find('\n') {
            Some(i) => line_start += i + 1,
            None => return text.len(),
        }
    }

    let line_end = text[line_start..].find('\n').map_or(text.len(), |i| line_start + i);
    let mut units = 0;
    for (i, c) in text[line_start..line_end].char_indices() {
        if units >= pos.character as usize {
            return line_start + i;
        }

        units += c.len_utf16();
    }

    line_end
}

/// The LSP position of a byte offset.
pub fn position(text: &str, offset: usize) -> lsp::Position {
    let mut offset = offset.min(text.len());
    while !text.is_char_boundary(offset) {
        offset -= 1;
    }

    let before = &text[..offset];
    let line_start = before.rfind('\n').map_or(0, |i| i + 1);
    lsp::Position { line: before.matches('\n').count() as u32, character: before[line_start..].encode_utf16().count() as u32 }
}

/// Whether a file is in an `assets/` directory of the app at `root`.
fn is_app_asset(root: &Path, file: &Path) -> bool {
    let Ok(inner) = file.strip_prefix(root) else { return false };
    let parts: Vec<String> = inner.components().map(|c| c.as_os_str().to_string_lossy().into_owned()).collect();
    if parts.first().is_some_and(|p| matches!(p.as_str(), "vendor" | "node_modules" | "public" | "var")) || file.starts_with(phemc_sources::vendor_dir(root)) {
        return false;
    }

    parts.iter().any(|p| p == "assets")
}

/// The warning of an `asset()` path with no file.
fn asset_diagnostic(text: &str, unknown: &UnknownAsset) -> lsp::Diagnostic {
    lsp::Diagnostic {
        range: range(text, unknown.range.0, unknown.range.1),
        severity: Some(lsp::DiagnosticSeverity::WARNING),
        code: Some(lsp::NumberOrString::String("unknown-asset".into())),
        source: Some("phem".into()),
        message: format!("No asset has the path `{}`\nhelp: AssetMapper and public/ have no file with this path", unknown.path),
        ..Default::default()
    }
}

fn severity(severity: Severity) -> lsp::DiagnosticSeverity {
    match severity {
        Severity::Error => lsp::DiagnosticSeverity::ERROR,
        Severity::Warning => lsp::DiagnosticSeverity::WARNING,
        Severity::Hint => lsp::DiagnosticSeverity::HINT,
    }
}

pub fn range(text: &str, start: usize, end: usize) -> lsp::Range {
    lsp::Range { start: position(text, start), end: position(text, end) }
}

fn completion_kind(kind: ItemKind) -> lsp::CompletionItemKind {
    match kind {
        ItemKind::Class => lsp::CompletionItemKind::CLASS,
        ItemKind::Function => lsp::CompletionItemKind::FUNCTION,
        ItemKind::Constant => lsp::CompletionItemKind::CONSTANT,
        ItemKind::Module => lsp::CompletionItemKind::MODULE,
        ItemKind::Property | ItemKind::Element => lsp::CompletionItemKind::PROPERTY,
        ItemKind::Method => lsp::CompletionItemKind::METHOD,
        ItemKind::Field => lsp::CompletionItemKind::FIELD,
        ItemKind::Variable => lsp::CompletionItemKind::VARIABLE,
        ItemKind::Keyword => lsp::CompletionItemKind::KEYWORD,
        ItemKind::Value => lsp::CompletionItemKind::VALUE,
        ItemKind::EnumMember => lsp::CompletionItemKind::ENUM_MEMBER,
        ItemKind::Snippet => lsp::CompletionItemKind::SNIPPET,
        ItemKind::File => lsp::CompletionItemKind::FILE,
        ItemKind::Folder => lsp::CompletionItemKind::FOLDER,
    }
}

fn completion_item(text: &str, item: crate::complete::Item) -> lsp::CompletionItem {
    let (new_text, format) = match (item.snippet, item.insert) {
        (Some(s), _) => (s, lsp::InsertTextFormat::SNIPPET),
        (None, Some(i)) => (i, lsp::InsertTextFormat::PLAIN_TEXT),
        (None, None) => (item.label.clone(), lsp::InsertTextFormat::PLAIN_TEXT),
    };

    let edits: Vec<lsp::TextEdit> = item.edits.iter().map(|e| lsp::TextEdit { range: range(text, e.offset, e.offset), new_text: e.text.clone() }).collect();

    lsp::CompletionItem {
        label: item.label,
        kind: Some(completion_kind(item.kind)),
        detail: (!item.detail.is_empty()).then_some(item.detail),
        documentation: item.documentation.map(|d| lsp::Documentation::MarkupContent(lsp::MarkupContent { kind: lsp::MarkupKind::Markdown, value: d })),
        sort_text: Some(item.sort_text),
        filter_text: item.filter_text,
        insert_text_format: Some(format),
        text_edit: Some(lsp::CompletionTextEdit::Edit(lsp::TextEdit { range: range(text, item.range.0, item.range.1), new_text })),
        additional_text_edits: (!edits.is_empty()).then_some(edits),
        command: item.retrigger.then(|| lsp::Command { title: "Suggest".into(), command: "editor.action.triggerSuggest".into(), arguments: None }),
        ..Default::default()
    }
}

fn outline_kind(kind: OutlineKind) -> lsp::SymbolKind {
    match kind {
        OutlineKind::Namespace => lsp::SymbolKind::NAMESPACE,
        OutlineKind::Class | OutlineKind::Trait => lsp::SymbolKind::CLASS,
        OutlineKind::Interface => lsp::SymbolKind::INTERFACE,
        OutlineKind::Enum => lsp::SymbolKind::ENUM,
        OutlineKind::Function => lsp::SymbolKind::FUNCTION,
        OutlineKind::Method => lsp::SymbolKind::METHOD,
        OutlineKind::Constructor => lsp::SymbolKind::CONSTRUCTOR,
        OutlineKind::Property => lsp::SymbolKind::PROPERTY,
        OutlineKind::Constant => lsp::SymbolKind::CONSTANT,
        OutlineKind::EnumMember => lsp::SymbolKind::ENUM_MEMBER,
    }
}

/// The file operations of the `.phem` files and of the folders, which can have `.phem` files.
fn phem_files_and_folders() -> Vec<lsp::FileOperationFilter> {
    let filter = |glob: &str, matches| lsp::FileOperationFilter { scheme: Some("file".into()), pattern: lsp::FileOperationPattern { glob: glob.into(), matches: Some(matches), options: None } };

    vec![filter("**/*.phem", lsp::FileOperationPatternKind::File), filter("**", lsp::FileOperationPatternKind::Folder)]
}

#[allow(deprecated)]
fn workspace_symbol_info(text: &str, uri: lsp::Url, s: crate::workspace_symbols::WorkspaceSymbol) -> lsp::SymbolInformation {
    let kind = match s.kind {
        WorkspaceKind::Class => lsp::SymbolKind::CLASS,
        WorkspaceKind::Function => lsp::SymbolKind::FUNCTION,
        WorkspaceKind::Route => lsp::SymbolKind::KEY,
    };

    lsp::SymbolInformation {
        name: s.name,
        kind,
        tags: None,
        deprecated: None,
        location: lsp::Location { uri, range: range(text, s.range.0.min(text.len()), s.range.1.min(text.len())) },
        container_name: (!s.container.is_empty()).then_some(s.container),
    }
}

#[allow(deprecated)]
/// One signature of the signature help, with its active parameter.
fn signature_information(overload: &Overload) -> lsp::SignatureInformation {
    let callable = &overload.callable;

    // The client counts the offsets of a label in UTF-16 code units.
    let utf16 = |at: usize| callable.label[..at].encode_utf16().count() as u32;
    let parameters = callable.params.iter().map(|p| lsp::ParameterInformation { label: lsp::ParameterLabel::LabelOffsets([utf16(p.range.0), utf16(p.range.1)]), documentation: None }).collect();
    let documentation = (!callable.doc.is_empty()).then(|| lsp::Documentation::MarkupContent(lsp::MarkupContent { kind: lsp::MarkupKind::Markdown, value: callable.doc.clone() }));

    lsp::SignatureInformation { label: callable.label.clone(), documentation, parameters: Some(parameters), active_parameter: active_parameter(overload) }
}

/// The active parameter of an overload. An argument too many gets an index after the last
/// parameter, so the editor marks no parameter.
fn active_parameter(overload: &Overload) -> Option<u32> {
    Some(overload.active.unwrap_or(overload.callable.params.len()) as u32)
}

// The struct has no Default, so the literal must set its deprecated field too.
#[allow(deprecated)]
fn outline(text: &str, s: Outline) -> lsp::DocumentSymbol {
    lsp::DocumentSymbol {
        name: s.name,
        detail: (!s.detail.is_empty()).then_some(s.detail),
        kind: outline_kind(s.kind),
        tags: None,
        deprecated: None,
        range: range(text, s.range.0, s.range.1),
        selection_range: range(text, s.selection.0, s.selection.1),
        children: Some(s.children.into_iter().map(|c| outline(text, c)).collect()),
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::project::SymbolKind;
    use std::time::Instant;

    #[test]
    fn converts_utf16_positions() {
        // `♥` is 3 bytes and 1 UTF-16 unit; `😀` is 4 bytes and 2 UTF-16 units.
        let text = "a\n♥ 😀x\n";
        let x = text.find('x').unwrap();
        assert_eq!(position(text, x), lsp::Position { line: 1, character: 4 });
        assert_eq!(offset_of(text, lsp::Position { line: 1, character: 4 }), x);
        assert_eq!(offset_of(text, lsp::Position { line: 1, character: 99 }), text.len() - 1);
        assert_eq!(offset_of(text, lsp::Position { line: 9, character: 0 }), text.len());
    }

    fn frame(message: Value) -> String {
        let body = message.to_string();
        format!("Content-Length: {}\r\n\r\n{body}", body.len())
    }

    fn responses(out: &[u8]) -> Vec<Value> {
        let mut reader = BufReader::new(out);
        let mut list = Vec::new();
        while let Some(m) = read_message(&mut reader).unwrap() {
            list.push(m);
        }

        list
    }

    #[test]
    fn answers_a_signature_help_request() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        let file = dir.join("src/index.phem");
        let text = "<?phem\nnamespace App;\n\n/** Say it. */\nfunction say(string $mark = '♥', int $times = 1): string\n{\n    return say('x', 2, 3);\n}\n";
        std::fs::write(&file, text).unwrap();
        let uri = lsp::Url::from_file_path(&file).unwrap();

        let mut server = Server::new(Vec::new());
        let at = |id: i64, character: u32| json!({"jsonrpc": "2.0", "id": id, "method": "textDocument/signatureHelp", "params": {"textDocument": {"uri": uri}, "position": {"line": 6, "character": character}}});
        for m in [json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}), at(2, 20), at(3, 23), at(4, 8)] {
            server.handle(m);
        }

        let out = responses(&server.out);
        assert_eq!(out[0]["result"]["capabilities"]["signatureHelpProvider"]["triggerCharacters"], json!(["(", ","]));

        // The offsets of the label are in UTF-16 units: `♥` is 3 bytes and 1 unit.
        let help = &out[1]["result"];
        assert_eq!(help["signatures"][0]["label"], "say(string $mark = '♥', int $times = 1): string");
        assert_eq!(help["signatures"][0]["parameters"], json!([{"label": [4, 22]}, {"label": [24, 38]}]));
        assert_eq!(help["signatures"][0]["documentation"], json!({"kind": "markdown", "value": "Say it."}));
        assert_eq!(help["activeParameter"], 1);

        // An argument too many marks no parameter, and no call gives no signature.
        assert_eq!(out[2]["result"]["activeParameter"], 2);
        assert_eq!(out[3]["result"], Value::Null);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn answers_a_signature_help_request_with_each_overload() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        let file = dir.join("src/index.phem");
        std::fs::write(&file, "<?phem\nfunction f(string $s)\n{\n    return strtr($s, []);\n}\n").unwrap();
        let uri = lsp::Url::from_file_path(&file).unwrap();

        let mut server = Server::new(Vec::new());
        let help = json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/signatureHelp", "params": {"textDocument": {"uri": uri}, "position": {"line": 3, "character": 21}}});
        for m in [json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}), help] {
            server.handle(m);
        }

        // The overload with 2 parameters takes the second argument.
        let help = &responses(&server.out)[1]["result"];
        assert_eq!(help["signatures"][0]["label"], "strtr(string $string, string $from, string $to): string");
        assert_eq!(help["signatures"][1]["label"], "strtr(string $str, array $replace_pairs): string");
        assert_eq!(help["activeSignature"], 1);
        assert_eq!(help["activeParameter"], 1);
        assert_eq!(help["signatures"][0]["activeParameter"], 1);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn answers_the_tag_editing_requests() {
        let uri = lsp::Url::from_file_path(std::env::temp_dir().join("phem-tags/src/Card.phem")).unwrap();
        let text = "<?phem\nreturn <Card><Card.footer>♥</Card.footer><p>";
        let at = |id: i64, method: &str, line: u32, character: u32| {
            json!({"jsonrpc": "2.0", "id": id, "method": method, "params": {"textDocument": {"uri": uri}, "position": {"line": line, "character": character}}})
        };

        let mut server = Server::new(Vec::new());
        for m in [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
            at(2, "textDocument/linkedEditingRange", 1, 16),
            at(3, "textDocument/linkedEditingRange", 1, 10),
            at(4, CLOSING_TAG, 1, 44),
            at(5, CLOSING_TAG, 1, 27),
        ] {
            server.handle(m);
        }

        let out = responses(&server.out);
        let answer = |id: i64| out.iter().find(|m| m["id"] == id).unwrap()["result"].clone();
        assert_eq!(out[0]["result"]["capabilities"]["linkedEditingRangeProvider"], true);

        // The positions are in UTF-16 units: `♥` is 3 bytes and 1 unit.
        let name = |start: u32| json!({"start": {"line": 1, "character": start}, "end": {"line": 1, "character": start + 11}});
        assert_eq!(answer(2), json!({"ranges": [name(14), name(29)], "wordPattern": TAG_NAME_PATTERN}));
        assert_eq!(answer(3), Value::Null, "`<Card>` has no closing tag");

        assert_eq!(answer(4), "</p>");
        assert_eq!(answer(5), Value::Null, "after `♥`: no open tag ends there");
    }

    #[test]
    fn answers_the_semantic_tokens_in_utf16_units() {
        let uri = lsp::Url::from_file_path(std::env::temp_dir().join("phem-tokens/src/Deck.phem")).unwrap();
        let text = "<?phem\nuse Phem\\Attribute\\Component;\n#[Component]\nfunction Card(string $title) { return <p>♥ {{ title }}</p>; }\n#[Component]\nfunction Deck(string $name) { return <Card title={{ name }} />; }\n";

        let mut server = Server::new(Vec::new());
        for m in [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
            json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/semanticTokens/full", "params": {"textDocument": {"uri": uri}}}),
        ] {
            server.handle(m);
        }

        let out = responses(&server.out);
        let provider = &out[0]["result"]["capabilities"]["semanticTokensProvider"];
        assert_eq!(provider["legend"]["tokenTypes"], json!(TokenType::LEGEND));
        assert_eq!(provider["legend"]["tokenModifiers"], json!(MODIFIERS));
        assert_eq!(provider["full"], true);

        // Each token: the line and the start relative to the token before it, the length, the
        // type and the modifiers. `♥` is 3 bytes and 1 unit.
        let data = out.iter().find(|m| m["id"] == 2).unwrap()["result"]["data"].clone();
        assert_eq!(data, json!([3, 46, 5, 6, 0, 2, 38, 4, 0, 0, 0, 5, 5, 3, 0, 0, 9, 4, 6, 0]));
    }

    /// The answers of the formatting requests of a document, one for each set of options.
    fn formatting_answers(text: &str, options: &[Value]) -> Vec<Value> {
        let uri = lsp::Url::from_file_path(std::env::temp_dir().join("phem-fmt/src/Card.phem")).unwrap();
        let request = |id: usize, options: &Value| json!({"jsonrpc": "2.0", "id": id, "method": "textDocument/formatting", "params": {"textDocument": {"uri": uri}, "options": options}});

        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}));
        server.handle(json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}));

        for (i, options) in options.iter().enumerate() {
            server.handle(request(i + 2, options));
        }

        let out = responses(&server.out);
        assert_eq!(out[0]["result"]["capabilities"]["documentFormattingProvider"], true);

        (0..options.len()).map(|i| out.iter().find(|m| m["id"] == i + 2).unwrap()["result"].clone()).collect()
    }

    #[test]
    fn formats_the_markup_with_the_options_of_the_client() {
        let text = "<?phem\nreturn <p   title=\"é\"  >\n    <b>{{x}}</b>\n</p>;\n";
        let answers = formatting_answers(text, &[json!({"tabSize": 2, "insertSpaces": true}), json!({"tabSize": 4, "insertSpaces": false})]);

        // The positions are in UTF-16 units: `é` is 2 bytes and 1 unit.
        let edit = |line: u32, start: u32, end_line: u32, end: u32, text: &str| {
            json!({"range": {"start": {"line": line, "character": start}, "end": {"line": end_line, "character": end}}, "newText": text})
        };

        assert_eq!(
            answers[0],
            json!([edit(1, 9, 1, 12, " "), edit(1, 21, 1, 23, ""), edit(1, 24, 2, 4, "\n  "), edit(2, 9, 2, 9, " "), edit(2, 10, 2, 10, " ")])
        );

        assert_eq!(answers[1][2], edit(1, 24, 2, 4, "\n\t"), "a tab without `insertSpaces`");
    }

    #[test]
    fn keeps_the_indent_of_the_client_from_1_to_16_spaces() {
        let text = "<?phem\nreturn <p>\n<b>x</b>\n</p>;\n";
        let answers = formatting_answers(text, &[json!({"tabSize": 0, "insertSpaces": true}), json!({"tabSize": 4294967295u32, "insertSpaces": true})]);

        assert_eq!(answers[0][0]["newText"], "\n ");
        assert_eq!(answers[1][0]["newText"], format!("\n{}", " ".repeat(16)));
    }

    #[test]
    fn gives_no_formatting_edits_on_a_parse_error() {
        let answers = formatting_answers("<?phem\nreturn <div>\n      <p>{{x}}</p>;\n", &[json!({"tabSize": 4, "insertSpaces": true})]);

        assert_eq!(answers[0], json!([]));
    }

    #[test]
    fn gives_no_formatting_edits_for_a_formatted_document() {
        let answers = formatting_answers("<?phem\nreturn <div>\n    <p>{{ x }}</p>\n</div>;\n", &[json!({"tabSize": 4, "insertSpaces": true})]);

        assert_eq!(answers[0], json!([]));
    }

    #[test]
    fn answers_requests_and_publishes_diagnostics() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        let file = dir.join("src/index.phem");
        let text = "<?phem\nnamespace App;\n\nfunction Home()\n{\n    return <Missing />;\n}\n";
        std::fs::write(&file, text).unwrap();
        let uri = lsp::Url::from_file_path(&file).unwrap();

        let mut server = Server::new(Vec::new());
        let input = [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "initializationOptions": {"sourceDir": "src"}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
            json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/completion", "params": {"textDocument": {"uri": uri}, "position": {"line": 5, "character": 12}}}),
            json!({"jsonrpc": "2.0", "id": 3, "method": TWIG_DELIMITERS, "params": {"uri": uri}}),
        ];
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }
        server.check_dirty();

        let out = responses(&server.out);
        assert!(out[0]["result"]["capabilities"]["completionProvider"].is_object());
        let completion = out.iter().find(|m| m["id"] == 2).unwrap();
        assert!(completion["result"].as_array().unwrap().iter().any(|i| i["label"] == "div"));
        assert_eq!(out.iter().find(|m| m["id"] == 3).unwrap()["result"], json!([]));
        let diagnostics = out.iter().find(|m| m["method"] == "textDocument/publishDiagnostics").unwrap();
        assert_eq!(diagnostics["params"]["diagnostics"][0]["code"], "E010");
        assert_eq!(diagnostics["params"]["diagnostics"][0]["range"]["start"], json!({"line": 5, "character": 12}));

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn checks_each_psr4_dir_of_the_app_as_a_build() {
        // Two kernels: each one has a `Layout` component at the same path.
        let dir = crate::tests::temp_dir();
        let write = |file: &str, text: &str| {
            std::fs::create_dir_all(dir.join(file).parent().unwrap()).unwrap();
            std::fs::write(dir.join(file), text).unwrap();
        };

        write("composer.json", r#"{"autoload": {"psr-4": {"Admin\\": "apps/admin/src/", "App\\": "src/", "Shop\\": "apps/shop/src/"}}}"#);
        write("apps/shop/src/Kernel.php", "<?php\n");
        for (root, namespace) in [("src", "App"), ("apps/admin/src", "Admin")] {
            write(&format!("{root}/Layout/Layout.phem"), &format!("<?phem\nnamespace {namespace}\\Layout;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Layout() {{ return <main />; }}\n"));
        }

        // The page of the admin uses its layout. The page of the app uses the layout of the admin.
        let dashboard = "<?phem\nnamespace Admin\\Dashboard;\n\nuse Admin\\Layout\\Layout;\n\nfunction DashboardPage() { return <Layout />; }\n";
        let home = "<?phem\nnamespace App;\n\nuse Admin\\Layout\\Layout;\n\nfunction HomePage() { return <Layout />; }\n";
        write("apps/admin/src/Dashboard/DashboardPage.phem", dashboard);
        write("src/HomePage.phem", home);
        let uri = |file: &str| lsp::Url::from_file_path(dir.join(file)).unwrap();
        let open = |file: &str, text: &str| json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri(file), "languageId": "phem", "version": 1, "text": text}}});

        let mut server = Server::new(Vec::new());
        for m in [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "initializationOptions": {"sourceDir": ""}}}),
            open("apps/admin/src/Dashboard/DashboardPage.phem", dashboard),
            open("src/HomePage.phem", home),
        ] {
            server.handle(m);
        }

        server.check_dirty();

        // The first `.phem` file of the shop, after the server read the dirs, with no event of
        // the file watcher: opening it adds the build of its dir.
        let shop = "<?phem\nnamespace Shop;\n\nfunction CartPage() { return <Missing />; }\n";
        write("apps/shop/src/CartPage.phem", shop);
        server.handle(open("apps/shop/src/CartPage.phem", shop));
        server.check_dirty();

        // A file compiles with the components of its own dir only, as in `phemc build <dir>`.
        let codes = |file: &str| -> Vec<String> {
            let out = responses(&server.out);
            let published = out.iter().rev().find(|m| m["method"] == "textDocument/publishDiagnostics" && m["params"]["uri"] == uri(file).as_str());
            published.map_or_else(Vec::new, |p| p["params"]["diagnostics"].as_array().unwrap().iter().map(|d| d["code"].as_str().unwrap().to_string()).collect())
        };
        assert_eq!(codes("apps/admin/src/Dashboard/DashboardPage.phem"), Vec::<String>::new());
        assert_eq!(codes("src/HomePage.phem"), ["E010"]);
        assert_eq!(codes("apps/shop/src/CartPage.phem"), ["E010"]);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn publishes_a_hint_with_its_quick_fix() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        let file = dir.join("src/Invoice.phem");
        let text = "<?phem\nnamespace App;\n\nuse Phem\\Attribute\\{Component, State};\n\n#[Component]\nfinal class Invoice\n{\n    #[State] private array $lines = [];\n\n    public function render()\n    {\n        $rows = $this->lines;\n\n        return <p>{{ rows|length }}</p>;\n    }\n}\n";
        std::fs::write(&file, text).unwrap();
        let uri = lsp::Url::from_file_path(&file).unwrap();

        let mut server = Server::new(Vec::new());
        let input = [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
        ];
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }
        server.check_dirty();

        // The action of a range on the line of the copy.
        server.handle(json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/codeAction", "params": {"textDocument": {"uri": uri}, "range": {"start": {"line": 12, "character": 10}, "end": {"line": 12, "character": 10}}, "context": {"diagnostics": []}}}));
        // No action on another line.
        server.handle(json!({"jsonrpc": "2.0", "id": 3, "method": "textDocument/codeAction", "params": {"textDocument": {"uri": uri}, "range": {"start": {"line": 3, "character": 0}, "end": {"line": 3, "character": 0}}, "context": {"diagnostics": []}}}));
        // A change before the next check: the fix has the offsets of the old text.
        let changed = format!("\n{text}");
        server.handle(json!({"jsonrpc": "2.0", "method": "textDocument/didChange", "params": {"textDocument": {"uri": uri, "version": 2}, "contentChanges": [{"text": changed}]}}));
        server.handle(json!({"jsonrpc": "2.0", "id": 4, "method": "textDocument/codeAction", "params": {"textDocument": {"uri": uri}, "range": {"start": {"line": 12, "character": 10}, "end": {"line": 12, "character": 10}}, "context": {"diagnostics": []}}}));

        let out = responses(&server.out);
        assert_eq!(out[0]["result"]["capabilities"]["codeActionProvider"]["codeActionKinds"], json!(["quickfix", "refactor.extract", "refactor.rewrite", "source.organizeImports"]));
        let published = out.iter().find(|m| m["method"] == "textDocument/publishDiagnostics").unwrap();
        let hint = &published["params"]["diagnostics"][0];
        assert_eq!(hint["code"], "H001");
        assert_eq!(hint["severity"], 4);
        assert_eq!(hint["tags"], json!([1]));
        assert_eq!(hint["range"], json!({"start": {"line": 12, "character": 8}, "end": {"line": 12, "character": 29}}));

        let actions = &out.iter().find(|m| m["id"] == 2).unwrap()["result"];
        assert_eq!(actions[0]["title"], "Read `lines` in the markup");
        assert_eq!(actions[0]["kind"], "quickfix");
        assert_eq!(actions[0]["isPreferred"], true);
        assert_eq!(actions[0]["diagnostics"][0]["code"], "H001");
        assert_eq!(
            actions[0]["edit"]["changes"][uri.as_str()],
            json!([
                {"range": {"start": {"line": 12, "character": 0}, "end": {"line": 14, "character": 0}}, "newText": ""},
                {"range": {"start": {"line": 14, "character": 21}, "end": {"line": 14, "character": 25}}, "newText": "lines"},
            ])
        );
        assert_eq!(out.iter().find(|m| m["id"] == 3).unwrap()["result"], json!([]));
        assert_eq!(out.iter().find(|m| m["id"] == 4).unwrap()["result"], json!([]));

        std::fs::remove_dir_all(dir).unwrap();
    }

    /// Opens the files of a new project (the first one is the open document), checks it, and
    /// asks the quick fixes and Organize Imports at the start of `needle` in the document (the
    /// refactors have their own tests). Returns the published diagnostics of the document and the
    /// actions.
    fn code_actions(files: &[(&str, &str)], needle: &str) -> (Value, Value) {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        for (name, text) in files {
            std::fs::create_dir_all(dir.join(name).parent().unwrap()).unwrap();
            std::fs::write(dir.join(name), text).unwrap();
        }

        let (name, text) = files[0];
        let uri = lsp::Url::from_file_path(dir.join(name)).unwrap();
        let at = position(text, text.find(needle).expect("no needle"));

        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}));
        server.handle(json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}));
        server.check_dirty();
        server.handle(json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/codeAction", "params": {"textDocument": {"uri": uri}, "range": {"start": at, "end": at}, "context": {"diagnostics": [], "only": ["quickfix", "source.organizeImports"]}}}));

        let out = responses(&server.out);
        let published = out.iter().find(|m| m["method"] == "textDocument/publishDiagnostics" && m["params"]["uri"] == json!(uri)).expect("no diagnostics");
        let actions = out.iter().find(|m| m["id"] == 2).unwrap()["result"].clone();
        std::fs::remove_dir_all(dir).unwrap();

        (published["params"]["diagnostics"].clone(), json!({ "uri": uri, "actions": actions }))
    }

    #[test]
    fn publishes_an_import_fix_for_an_unknown_component() {
        let home = "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Node;\n\nfunction Home(): Node\n{\n    return <Card title=\"News\" />;\n}\n";
        let card = "<?phem\nnamespace App\\Ui\\Common;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card(string $title = '')\n{\n    return <div>{{ title }}</div>;\n}\n";
        let other = "<?phem\nnamespace App\\Other;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfinal class Card\n{\n    public function render()\n    {\n        return <b />;\n    }\n}\n";

        let (diagnostics, result) = code_actions(&[("src/Ui/Home.phem", home), ("src/Ui/Common/Card.phem", card)], "Card title");
        assert_eq!(diagnostics[0]["code"], "E010");
        let actions = &result["actions"];
        assert_eq!(actions.as_array().unwrap().len(), 1);
        assert_eq!(actions[0]["title"], "Import `App\\Ui\\Common\\Card`");
        assert_eq!(actions[0]["kind"], "quickfix");
        assert_eq!(actions[0]["isPreferred"], true);
        assert_eq!(actions[0]["diagnostics"][0]["code"], "E010");
        assert_eq!(
            actions[0]["edit"]["changes"][result["uri"].as_str().unwrap()],
            json!([{"range": {"start": {"line": 3, "character": 14}, "end": {"line": 3, "character": 14}}, "newText": "\n\nuse function App\\Ui\\Common\\Card;"}])
        );

        // Two components with the name: two fixes, and none is the preferred one.
        let (_, result) = code_actions(&[("src/Ui/Home.phem", home), ("src/Ui/Common/Card.phem", card), ("src/Other/Card.phem", other)], "Card title");
        let actions = result["actions"].as_array().unwrap();
        let titles: Vec<_> = actions.iter().map(|a| (a["title"].as_str().unwrap(), a["isPreferred"].as_bool().unwrap())).collect();
        assert_eq!(titles, [("Import `App\\Other\\Card`", false), ("Import `App\\Ui\\Common\\Card`", false)]);
        let class_import = &actions[0]["edit"]["changes"][result["uri"].as_str().unwrap()][0]["newText"];
        assert_eq!(class_import, "use App\\Other\\Card;\n", "a class component");
    }

    #[test]
    fn publishes_a_faded_hint_and_a_fix_for_an_unused_import() {
        let home = "<?phem\nnamespace App;\n\nuse App\\Ui\\Card;\nuse Phem\\Node;\n\nfunction Home(): Node\n{\n    return <p />;\n}\n";
        let (diagnostics, result) = code_actions(&[("src/Home.phem", home)], "use App");
        assert_eq!(diagnostics[0]["code"], "H002");
        assert_eq!(diagnostics[0]["message"], "`Card` is not used");
        assert_eq!(diagnostics[0]["severity"], 4);
        assert_eq!(diagnostics[0]["tags"], json!([1]), "the editor fades it");

        let uri = result["uri"].as_str().unwrap();
        let actions = result["actions"].as_array().unwrap();
        assert_eq!(actions[0]["title"], "Remove the unused import");
        assert_eq!(actions[0]["kind"], "quickfix");
        assert_eq!(actions[0]["edit"]["changes"][uri], json!([{"range": {"start": {"line": 3, "character": 0}, "end": {"line": 4, "character": 0}}, "newText": ""}]));
        assert_eq!(actions[1]["title"], "Organize Imports");
        assert_eq!(actions[1]["kind"], "source.organizeImports");
        assert_eq!(actions[1]["edit"]["changes"][uri], json!([{"range": {"start": {"line": 3, "character": 0}, "end": {"line": 4, "character": 14}}, "newText": "use Phem\\Node;"}]));
    }

    #[test]
    fn organize_imports_answers_only_its_kind() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        let text = "<?phem\nnamespace App;\n\nuse Phem\\Node;\nuse App\\Ui\\Card;\n\nfunction Home(): Node\n{\n    return <Card />;\n}\n";
        let uri = lsp::Url::from_file_path(dir.join("src/Home.phem")).unwrap();

        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}));
        server.handle(json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}));
        let at = json!({"line": 0, "character": 0});
        for (id, only) in [(2, json!(["source"])), (3, json!(["quickfix"])), (4, json!(["source.organizeImports"]))] {
            server.handle(json!({"jsonrpc": "2.0", "id": id, "method": "textDocument/codeAction", "params": {"textDocument": {"uri": uri}, "range": {"start": at, "end": at}, "context": {"diagnostics": [], "only": only}}}));
        }

        let out = responses(&server.out);
        let titles = |id: i64| out.iter().find(|m| m["id"] == id).unwrap()["result"].as_array().unwrap().iter().map(|a| a["title"].as_str().unwrap().to_string()).collect::<Vec<_>>();
        assert_eq!(titles(2), ["Organize Imports"]);
        assert!(titles(3).is_empty());
        let action = &out.iter().find(|m| m["id"] == 4).unwrap()["result"][0];
        assert_eq!(action["edit"]["changes"][uri.as_str()][0]["newText"], "use App\\Ui\\Card;\nuse Phem\\Node;");
        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn publishes_an_import_fix_for_an_attribute() {
        let card = "<?phem\nnamespace App\\Ui;\n\n#[Component]\nfunction Card()\n{\n    return <div />;\n}\n";
        let (diagnostics, result) = code_actions(&[("src/Ui/Card.phem", card)], "Component");
        assert_eq!(diagnostics[0]["code"], "W004");
        assert_eq!(result["actions"][0]["title"], "Import `Phem\\Attribute\\Component`");
        assert_eq!(
            result["actions"][0]["edit"]["changes"][result["uri"].as_str().unwrap()],
            json!([{"range": {"start": {"line": 1, "character": 17}, "end": {"line": 1, "character": 17}}, "newText": "\n\nuse Phem\\Attribute\\Component;"}])
        );
    }

    #[test]
    fn publishes_a_fix_for_a_void_element() {
        let home = "<?phem\nnamespace App;\n\nfunction Home()\n{\n    return <p>One<br>Two</p>;\n}\n";
        let (diagnostics, result) = code_actions(&[("src/Home.phem", home)], "<br>");
        assert_eq!(diagnostics[0]["code"], "E004");
        let actions = &result["actions"];
        assert_eq!(actions[0]["title"], "Self-close `<br />`");
        assert_eq!(actions[0]["isPreferred"], true);
        assert_eq!(
            actions[0]["edit"]["changes"][result["uri"].as_str().unwrap()],
            json!([{"range": {"start": {"line": 5, "character": 20}, "end": {"line": 5, "character": 21}}, "newText": " />"}])
        );
    }

    /// The refactor actions of the selection `selected` in the first file of a new project. The
    /// client can create a file when `create` is true. Returns the URI of the document and the
    /// actions.
    fn refactors(files: &[(&str, &str)], selected: &str, create: bool, only: Option<Value>) -> (lsp::Url, Value) {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), r#"{"autoload": {"psr-4": {"App\\": "src/"}}}"#).unwrap();
        for (name, text) in files {
            std::fs::create_dir_all(dir.join(name).parent().unwrap()).unwrap();
            std::fs::write(dir.join(name), text).unwrap();
        }

        let (name, text) = files[0];
        let uri = lsp::Url::from_file_path(dir.join(name)).unwrap();
        let start = text.find(selected).expect("no selection");
        let range = json!({"start": position(text, start), "end": position(text, start + selected.len())});
        let capabilities = if create { json!({"workspace": {"workspaceEdit": {"documentChanges": true, "resourceOperations": ["create", "rename"]}}}) } else { json!({}) };
        let mut context = json!({"diagnostics": []});
        if let Some(only) = only {
            context["only"] = only;
        }

        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": capabilities}}));
        server.handle(json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}));
        server.handle(json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/codeAction", "params": {"textDocument": {"uri": uri}, "range": range, "context": context}}));

        let out = responses(&server.out);
        let actions = out.iter().find(|m| m["id"] == 2).unwrap()["result"].clone();
        std::fs::remove_dir_all(dir).unwrap();

        (uri, actions)
    }

    const TODO_LIST: &str = "<?phem\nnamespace App\\Ui;\n\nuse App\\Entity\\Todo;\nuse Phem\\Attribute\\{Component, Prop, State};\nuse Phem\\Node;\n\n#[Component]\nfinal class TodoList\n{\n    #[Prop] public string $title = '';\n    /** @var list<Todo> */\n    #[State] public array $todos = [];\n\n    public function remove(int $id): void\n    {\n    }\n\n    public function render(): Node\n    {\n        return (\n            <section>\n                <h2>{{ title }}</h2>\n                <ul>\n                    {% for todo in todos %}\n                        <li key={{ todo.id }}>\n                            {{ todo.title }}\n                            <button onClick={{ remove(todo.id) }}>Remove</button>\n                        </li>\n                    {% endfor %}\n                </ul>\n            </section>\n        );\n    }\n}\n";
    const TODO_ITEM: &str = "<li key={{ todo.id }}>\n                            {{ todo.title }}\n                            <button onClick={{ remove(todo.id) }}>Remove</button>\n                        </li>";

    #[test]
    fn wraps_the_selected_markup_with_an_element() {
        let home = "<?phem\nnamespace App;\n\nfunction Home(string $name)\n{\n    return <p><span>{{ name }}</span></p>;\n}\n";
        let (uri, actions) = refactors(&[("src/Home.phem", home)], "<span>{{ name }}</span>", false, None);

        // The client can't create a file: no Extract Component.
        let actions = actions.as_array().unwrap();
        assert_eq!(actions.len(), 1);
        assert_eq!(actions[0]["title"], "Wrap with Element");
        assert_eq!(actions[0]["kind"], "refactor.rewrite");
        assert_eq!(
            actions[0]["edit"]["changes"][uri.as_str()],
            json!([{"range": {"start": {"line": 5, "character": 14}, "end": {"line": 5, "character": 37}}, "newText": "<div><span>{{ name }}</span></div>"}])
        );

        let (uri, actions) = refactors(&[("src/Ui/TodoList.phem", TODO_LIST)], TODO_ITEM, false, None);
        let expected = "<div>\n                            <li key={{ todo.id }}>\n                                {{ todo.title }}\n                                <button onClick={{ remove(todo.id) }}>Remove</button>\n                            </li>\n                        </div>";
        assert_eq!(actions[0]["edit"]["changes"][uri.as_str()][0]["newText"], expected, "more lines get one more indent");
    }

    #[test]
    fn extracts_the_selected_markup_to_a_new_component() {
        let (uri, actions) = refactors(&[("src/Ui/TodoList.phem", TODO_LIST)], TODO_ITEM, true, None);
        let action = &actions.as_array().unwrap().iter().find(|a| a["kind"] == "refactor.extract").unwrap();
        assert_eq!(action["title"], "Extract Component `NewComponent`");

        let new_uri = uri.as_str().replace("TodoList.phem", "NewComponent.phem");
        let changes = &action["edit"]["documentChanges"];
        assert_eq!(changes[0], json!({"kind": "create", "uri": new_uri, "options": {"overwrite": false, "ignoreIfExists": false}}));
        assert_eq!(changes[1]["textDocument"]["uri"], new_uri);
        let expected = "<?phem\n\nnamespace App\\Ui;\n\nuse App\\Entity\\Todo;\nuse Phem\\Attribute\\Component;\nuse Phem\\Node;\n\n#[Component]\nfunction NewComponent(Todo $todo, \\Closure $remove): Node\n{\n    return (\n        <li>\n            {{ todo.title }}\n            <button onClick={{ remove(todo.id) }}>Remove</button>\n        </li>\n    );\n}\n";
        assert_eq!(changes[1]["edits"][0]["newText"], expected);
        assert_eq!(changes[2]["textDocument"]["uri"], uri.as_str());
        assert_eq!(
            changes[2]["edits"][0],
            json!({"range": {"start": {"line": 25, "character": 24}, "end": {"line": 28, "character": 29}}, "newText": "<NewComponent key={{ todo.id }} todo={{ todo }} remove={{ remove }} />"})
        );
    }

    #[test]
    fn extracts_more_nodes_to_a_fragment_with_their_imports() {
        let card = "<?phem\nnamespace App\\Ui;\n\nuse App\\Ui\\Common\\Badge as Tag;\nuse Phem\\Attribute\\Component;\nuse Phem\\Html;\n\n#[Component]\nfunction Card(string $title, ?Html $footer = null)\n{\n    return <div><b>{{ title }}</b> <Tag /> {{ footer }}</div>;\n}\n";
        let taken = "<?phem\nnamespace App\\Ui;\n";
        let (_, actions) = refactors(&[("src/Ui/Card.phem", card), ("src/Ui/NewComponent.phem", taken)], "<b>{{ title }}</b> <Tag /> {{ footer }}", true, Some(json!(["refactor"])));

        let actions = actions.as_array().unwrap();
        let titles: Vec<_> = actions.iter().map(|a| a["title"].as_str().unwrap()).collect();
        assert_eq!(titles, ["Wrap with Element", "Extract Component `NewComponent2`"], "the name has no file yet");
        let changes = &actions[1]["edit"]["documentChanges"];
        assert!(changes[0]["uri"].as_str().unwrap().ends_with("/src/Ui/NewComponent2.phem"));
        let expected = "<?phem\n\nnamespace App\\Ui;\n\nuse App\\Ui\\Common\\Badge as Tag;\nuse Phem\\Attribute\\Component;\nuse Phem\\Html;\nuse Phem\\Node;\n\n#[Component]\nfunction NewComponent2(string $title, ?Html $footer): Node\n{\n    return (\n        <>\n            <b>{{ title }}</b> <Tag /> {{ footer }}\n        </>\n    );\n}\n";
        assert_eq!(changes[1]["edits"][0]["newText"], expected);
        assert_eq!(changes[2]["edits"][0]["newText"], "<NewComponent2 title={{ title }} footer={{ footer }} />");
    }

    #[test]
    fn gives_no_refactor_outside_of_a_markup_node() {
        let home = "<?phem\nnamespace App;\n\nfunction Home(string $name)\n{\n    $n = 1;\n    return <p>{% set label = name %}<b>{{ label }}</b></p>;\n}\n";
        assert_eq!(refactors(&[("src/Home.phem", home)], "$n = 1;", true, None).1, json!([]), "PHP code");
        assert_eq!(refactors(&[("src/Home.phem", home)], "b>{{ label }}</b", true, None).1, json!([]), "a cut node");

        // Extract Component can't move a `{% set %}`: the markup after it can read its variable.
        let (_, actions) = refactors(&[("src/Home.phem", home)], "{% set label = name %}<b>{{ label }}</b>", true, None);
        let titles: Vec<_> = actions.as_array().unwrap().iter().map(|a| a["title"].as_str().unwrap()).collect();
        assert_eq!(titles, ["Wrap with Element"]);

        let (_, actions) = refactors(&[("src/Home.phem", home)], "<b>{{ label }}</b>", true, Some(json!(["refactor.extract"])));
        let titles: Vec<_> = actions.as_array().unwrap().iter().map(|a| a["title"].as_str().unwrap()).collect();
        assert_eq!(titles, ["Extract Component `NewComponent`"], "only the asked kind");
    }

    /// The text of the new file of Extract Component, or `None` when the server gives no action.
    fn extracted(files: &[(&str, &str)], selected: &str) -> Option<(String, String)> {
        let (_, actions) = refactors(files, selected, true, Some(json!(["refactor.extract"])));
        let changes = &actions.as_array()?.first()?["edit"]["documentChanges"];

        Some((changes[1]["edits"][0]["newText"].as_str()?.to_string(), changes[2]["edits"][0]["newText"].as_str()?.to_string()))
    }

    #[test]
    fn extracts_a_twig_block_in_a_fragment() {
        let home = "<?phem\nnamespace App;\n\nfunction Home(array $items)\n{\n    return <ul>{% for i in items %}<li>{{ i }}</li>{% endfor %}</ul>;\n}\n";
        let (text, tag) = extracted(&[("src/Home.phem", home)], "{% for i in items %}<li>{{ i }}</li>{% endfor %}").unwrap();

        assert!(text.contains("function NewComponent(array $items): Node\n{\n    return (\n        <>\n            {% for i in items %}<li>{{ i }}</li>{% endfor %}\n        </>\n    );\n}"), "{text}");
        assert_eq!(tag, "<NewComponent items={{ items }} />");
    }

    #[test]
    fn does_not_extract_a_set_that_the_markup_after_it_reads() {
        let home = "<?phem\nnamespace App;\n\nfunction Home(string $name)\n{\n    return <p><div>{% set label = name %}<b>x</b></div>{% if name %}{% set other = 1 %}{% endif %}{{ label }}</p>;\n}\n";
        assert!(extracted(&[("src/Home.phem", home)], "<div>{% set label = name %}<b>x</b></div>").is_none(), "an element shares the scope");
        assert!(extracted(&[("src/Home.phem", home)], "{% if name %}{% set other = 1 %}{% endif %}").is_none(), "an if shares the scope");

        let list = "<?phem\nnamespace App;\n\nfunction Home(array $items)\n{\n    return <ul>{% for i in items %}{% set n = i %}<li>{{ n }}</li>{% endfor %}</ul>;\n}\n";
        assert!(extracted(&[("src/Home.phem", list)], "{% for i in items %}{% set n = i %}<li>{{ n }}</li>{% endfor %}").is_some(), "a for has its own scope");
    }

    #[test]
    fn does_not_extract_a_variable_that_the_tag_cannot_pass() {
        let home = "<?phem\nnamespace App;\n\nfunction Home(array $options)\n{\n    return <select>{% for key, label in options %}<option value={{ key }}>{{ label }}</option>{% endfor %}</select>;\n}\n";
        assert!(extracted(&[("src/Home.phem", home)], "<option value={{ key }}>{{ label }}</option>").is_none());
    }

    #[test]
    fn extracts_the_union_types_and_keeps_the_names_of_the_namespace() {
        let card = "<?phem\nnamespace App\\Ui;\n\nuse App\\Common\\Tag;\nuse App\\Entity\\{Note, Todo};\nuse Phem\\Attribute\\{Component, Prop};\n\n#[Component]\nfinal class Card\n{\n    #[Prop] public Todo|Note $item;\n    #[Prop] public Badge $badge;\n\n    public function render()\n    {\n        return <div><p>{{ item.title }} {{ badge.label }} <Tag /></p></div>;\n    }\n}\n";
        let other = "<?phem\nnamespace App\\Ui;\n\nfunction NewComponent()\n{\n    return <b />;\n}\n";
        let (text, _) = extracted(&[("src/Ui/Card.phem", card), ("src/Ui/Parts.phem", other)], "<p>{{ item.title }} {{ badge.label }} <Tag /></p>").unwrap();

        assert!(text.contains("function NewComponent2(Todo|Note $item, Badge $badge): Node"), "the namespace has NewComponent: {text}");
        assert!(text.contains("use App\\Common\\Tag;\nuse App\\Entity\\Note;\nuse App\\Entity\\Todo;\n"), "{text}");

        // A class of the namespace with the short name of an import gets its qualified name.
        let card = card.replace("public Badge $badge", "public \\App\\Ui\\Tag $badge");
        let (text, _) = extracted(&[("src/Ui/Card.phem", &card)], "<p>{{ item.title }} {{ badge.label }} <Tag /></p>").unwrap();
        assert!(text.contains("\\App\\Ui\\Tag $badge"), "{text}");
    }

    #[test]
    fn extract_keeps_the_white_space_of_a_pre() {
        let home = "<?phem\nnamespace App;\n\nfunction Home(string $code)\n{\n    return (\n        <div>\n            <section>\n                <pre>{{ code }}\n  indented\n</pre>\n            </section>\n        </div>\n    );\n}\n";
        let (text, _) = extracted(&[("src/Home.phem", home)], "<section>\n                <pre>{{ code }}\n  indented\n</pre>\n            </section>").unwrap();

        assert!(text.contains("    return (\n        <section>\n            <pre>{{ code }}\n  indented\n</pre>\n        </section>\n    );"), "{text}");
    }

    #[test]
    fn extract_answers_only_a_request_of_the_user() {
        let home = "<?phem\nnamespace App;\n\nfunction Home(string $name)\n{\n    return <p><b>{{ name }}</b></p>;\n}\n";
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        let uri = lsp::Url::from_file_path(dir.join("src/Home.phem")).unwrap();
        let start = home.find("<b>").unwrap();
        let range = json!({"start": position(home, start), "end": position(home, home.find("</p>").unwrap())});

        let mut server = Server::new(Vec::new());
        let capabilities = json!({"workspace": {"workspaceEdit": {"documentChanges": true, "resourceOperations": ["create"]}}});
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": capabilities}}));
        server.handle(json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": home}}}));
        for (id, trigger) in [(2, 2), (3, 1)] {
            server.handle(json!({"jsonrpc": "2.0", "id": id, "method": "textDocument/codeAction", "params": {"textDocument": {"uri": uri}, "range": range, "context": {"diagnostics": [], "triggerKind": trigger}}}));
        }

        let out = responses(&server.out);
        let titles = |id: i64| out.iter().find(|m| m["id"] == id).unwrap()["result"].as_array().unwrap().iter().map(|a| a["title"].as_str().unwrap().to_string()).collect::<Vec<_>>();
        assert_eq!(titles(2), ["Wrap with Element"], "an automatic request: a cursor move");
        assert_eq!(titles(3), ["Wrap with Element", "Extract Component `NewComponent`"]);
        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn publishes_a_fix_for_the_old_slot_syntax() {
        let home = "<?phem\nnamespace App;\n\nuse Phem\\Attribute\\Component;\nuse Phem\\Html;\n\n#[Component]\nfunction Card(?Html $footer = null)\n{\n    return <div>{{ footer }}</div>;\n}\n\nfunction Home()\n{\n    return <Card><Card:footer>Saved</Card:footer></Card>;\n}\n";
        let (diagnostics, result) = code_actions(&[("src/Home.phem", home)], "Card:footer");
        assert_eq!(diagnostics[0]["code"], "E013");
        let actions = &result["actions"];
        assert_eq!(actions[0]["title"], "Change to `<Card.footer>`");
        assert_eq!(
            actions[0]["edit"]["changes"][result["uri"].as_str().unwrap()],
            json!([
                {"range": {"start": {"line": 14, "character": 18}, "end": {"line": 14, "character": 29}}, "newText": "Card.footer"},
                {"range": {"start": {"line": 14, "character": 37}, "end": {"line": 14, "character": 48}}, "newText": "Card.footer"},
            ])
        );
    }

    #[test]
    fn answers_rename_with_a_workspace_edit() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src/Ui/Common")).unwrap();
        let layout = dir.join("src/Ui/Common/Layout.phem");
        let layout_text = "<?phem\nnamespace App\\Ui\\Common;\n\nuse Phem\\Attribute\\Component;\nuse Phem\\Html;\n\n#[Component]\nfunction Layout(string $title, ?Html $children = null, ?Html $footer = null)\n{\n    return <main>{{ children }}{{ footer }}</main>;\n}\n";
        std::fs::write(&layout, layout_text).unwrap();
        let page = dir.join("src/Ui/TeamPage.phem");
        let text = "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Common\\Layout;\n\nfunction TeamPage()\n{\n    return (\n        <Layout title=\"Team\">\n            <Layout.footer><em>Saved</em></Layout.footer>\n        </Layout>\n    );\n}\n";
        std::fs::write(&page, text).unwrap();

        // The URI of the client for the open document: `%50` is `P`.
        let uri = lsp::Url::parse(&lsp::Url::from_file_path(&page).unwrap().as_str().replace("TeamPage", "Team%50age")).unwrap();
        assert_eq!(file_of(&uri), Some(page.clone()));
        let layout_uri = lsp::Url::from_file_path(&layout).unwrap();
        let at = |needle: &str| json!({"textDocument": {"uri": uri}, "position": position(text, text.find(needle).unwrap())});
        let rename = |needle: &str, name: &str| {
            let mut params = at(needle);
            params["newName"] = json!(name);
            params
        };

        let mut server = Server::new(Vec::new());
        for message in [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {"textDocument": {"rename": {"prepareSupport": true}}}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
            json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/prepareRename", "params": at("Layout title")}),
            json!({"jsonrpc": "2.0", "id": 3, "method": "textDocument/prepareRename", "params": at("title=")}),
            json!({"jsonrpc": "2.0", "id": 4, "method": "textDocument/rename", "params": rename("Layout title", "Shell")}),
            json!({"jsonrpc": "2.0", "id": 5, "method": "textDocument/rename", "params": rename("Layout title", "shell")}),
            json!({"jsonrpc": "2.0", "id": 6, "method": "textDocument/prepareRename", "params": at("TeamPage")}),
        ] {
            server.handle(message);
        }

        let out = responses(&server.out);
        let answer = |id: i64| out.iter().find(|m| m["id"] == id).unwrap();
        assert_eq!(out[0]["result"]["capabilities"]["renameProvider"], json!({"prepareProvider": true}));
        assert_eq!(answer(2)["result"], json!({"range": {"start": {"line": 8, "character": 9}, "end": {"line": 8, "character": 15}}, "placeholder": "Layout"}));
        assert_eq!(answer(3)["result"]["placeholder"], "title", "a prop");
        assert_eq!(answer(6)["result"]["placeholder"], "TeamPage");

        let edit = |line: u32, start: u32| json!({"range": {"start": {"line": line, "character": start}, "end": {"line": line, "character": start + 6}}, "newText": "Shell"});
        let changes = answer(4)["result"]["changes"].as_object().unwrap();
        assert_eq!(changes.len(), 2, "{changes:?}");
        assert_eq!(changes[layout_uri.as_str()], json!([edit(7, 9)]));
        assert_eq!(changes[uri.as_str()], json!([edit(3, 27), edit(8, 9), edit(9, 13), edit(9, 43), edit(10, 10)]), "the URI of the open document");

        // A refused rename is an error with its message.
        assert_eq!(answer(5)["error"], json!({"code": -32803, "message": "the name of a component starts with an uppercase letter: `<shell>` is an HTML element"}));
        assert!(answer(5).get("result").is_none());

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_rename_renames_the_file_when_the_client_can() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), r#"{"autoload": {"psr-4": {"App\\": "src/"}}}"#).unwrap();
        std::fs::create_dir_all(dir.join("src/Ui")).unwrap();
        let card = dir.join("src/Ui/Card.phem");
        let text = "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card()\n{\n    return <div />;\n}\n";
        std::fs::write(&card, text).unwrap();
        let page = dir.join("src/Ui/HomePage.phem");
        std::fs::write(&page, "<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{\n    return <Card />;\n}\n").unwrap();
        std::fs::write(dir.join("src/Ui/Tile.phem"), "").unwrap();

        let uri = lsp::Url::from_file_path(&card).unwrap();
        let page_uri = lsp::Url::from_file_path(&page).unwrap();
        let rename = |id: i64, name: &str| json!({"jsonrpc": "2.0", "id": id, "method": "textDocument/rename", "params": {"textDocument": {"uri": uri}, "position": position(text, text.find("Card()").unwrap()), "newName": name}});
        let run = |capabilities: Value| {
            let mut server = Server::new(Vec::new());
            for message in [
                json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": capabilities}}),
                json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
                rename(2, "Panel"),
                rename(3, "Tile"),
            ] {
                server.handle(message);
            }

            responses(&server.out)
        };

        let edit = |line: u32, start: u32, name: &str| json!({"range": {"start": {"line": line, "character": start}, "end": {"line": line, "character": start + 4}}, "newText": name});
        let text_edit = |uri: &lsp::Url, line: u32, start: u32, name: &str| json!({"textDocument": {"uri": uri, "version": null}, "edits": [edit(line, start, name)]});

        // The text edits use the old URI, and the file gets its new name after them.
        let out = run(json!({"workspace": {"workspaceEdit": {"documentChanges": true, "resourceOperations": ["create", "rename", "delete"]}}}));
        let answer = |id: i64| out.iter().find(|m| m["id"] == id).unwrap()["result"].clone();
        assert_eq!(
            answer(2),
            json!({"documentChanges": [
                text_edit(&uri, 6, 9, "Panel"),
                text_edit(&page_uri, 5, 12, "Panel"),
                {"kind": "rename", "oldUri": uri, "newUri": lsp::Url::from_file_path(dir.join("src/Ui/Panel.phem")).unwrap()},
            ]})
        );

        // A file with the new name exists already: the file keeps its name.
        assert_eq!(answer(3), json!({"changes": {uri.as_str(): [edit(6, 9, "Tile")], page_uri.as_str(): [edit(5, 12, "Tile")]}}));

        // The server hears about the renames of the `.phem` files.
        let operations = &out[0]["result"]["capabilities"]["workspace"]["fileOperations"];
        assert_eq!(operations["willRename"], operations["didRename"]);
        assert_eq!(operations["didRename"], json!({"filters": [{"scheme": "file", "pattern": {"glob": "**/*.phem", "matches": "file"}}, {"scheme": "file", "pattern": {"glob": "**", "matches": "folder"}}]}));

        // A client without the `rename` operation, or without `documentChanges`, gets only the
        // text edits.
        for capabilities in [json!({"workspace": {"workspaceEdit": {"documentChanges": true}}}), json!({"workspace": {"workspaceEdit": {"resourceOperations": ["rename"]}}})] {
            let out = run(capabilities);
            let changes = out.iter().find(|m| m["id"] == 2).unwrap()["result"]["changes"].clone();
            assert_eq!(changes, json!({page_uri.as_str(): [edit(5, 12, "Panel")], uri.as_str(): [edit(6, 9, "Panel")]}));
        }

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_renamed_file_changes_the_index() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), r#"{"autoload": {"psr-4": {"App\\": "src/"}}}"#).unwrap();
        std::fs::create_dir_all(dir.join("src/Ui")).unwrap();
        let old = dir.join("src/Ui/Card.phem");
        let new = dir.join("src/Ui/Panel.phem");
        std::fs::write(&old, "<?phem\nnamespace App\\Ui;\n\nfunction Card() {}\n").unwrap();

        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}));
        server.project(&old);
        let root = server.root_of(&old);
        assert!(server.projects[&root].phem.contains_key(&old));

        // The client renames the file, with no file watcher.
        std::fs::rename(&old, &new).unwrap();
        std::fs::write(&new, "<?phem\nnamespace App\\Ui;\n\nfunction Panel() {}\n").unwrap();
        let file = |path: &Path| lsp::Url::from_file_path(path).unwrap();
        server.handle(json!({"jsonrpc": "2.0", "method": "workspace/didRenameFiles", "params": {"files": [{"oldUri": file(&old), "newUri": file(&new)}]}}));

        let phem = &server.projects[&root].phem;
        assert!(!phem.contains_key(&old));
        assert_eq!(phem[&new].functions[0].fqn, "App\\Ui\\Panel");

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn answers_will_rename_files_with_the_new_namespaces() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), r#"{"autoload": {"psr-4": {"App\\": "src/"}}}"#).unwrap();
        std::fs::create_dir_all(dir.join("src/Ui")).unwrap();
        let card = dir.join("src/Ui/Card.phem");
        std::fs::write(&card, "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card()\n{\n    return <div />;\n}\n").unwrap();
        let page = dir.join("src/Ui/HomePage.phem");
        std::fs::write(&page, "<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{\n    return <Card />;\n}\n").unwrap();

        let file = |path: PathBuf| lsp::Url::from_file_path(path).unwrap();
        let will_rename = |id: i64, old: PathBuf, new: PathBuf| json!({"jsonrpc": "2.0", "id": id, "method": "workspace/willRenameFiles", "params": {"files": [{"oldUri": file(old), "newUri": file(new)}]}});
        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}));
        server.project(&card);
        for message in [
            will_rename(2, card.clone(), dir.join("src/Ui/Common/Card.phem")),
            will_rename(3, dir.join("src/Ui"), dir.join("src/View")),
            will_rename(4, card.clone(), dir.join("src/Ui/Panel.phem")),
        ] {
            server.handle(message);
        }

        let out = responses(&server.out);
        let answer = |id: i64| out.iter().find(|m| m["id"] == id).unwrap()["result"].clone();
        let at = |line: u32, start: u32, end: u32, text: &str| json!({"range": {"start": {"line": line, "character": start}, "end": {"line": line, "character": end}}, "newText": text});

        // A file: its namespace, and an import in a file of its old namespace.
        let changes = answer(2)["changes"].clone();
        assert_eq!(changes[file(card.clone()).as_str()], json!([at(1, 10, 16, "App\\Ui\\Common")]));
        assert_eq!(changes[file(page.clone()).as_str()], json!([at(1, 17, 17, "\n\nuse function App\\Ui\\Common\\Card;")]));

        // A folder: its files move together, so they keep their names.
        let changes = answer(3)["changes"].clone();
        assert_eq!(changes[file(card.clone()).as_str()], json!([at(1, 10, 16, "App\\View")]));
        assert_eq!(changes[file(page.clone()).as_str()], json!([at(1, 10, 16, "App\\View")]));

        // The same directory: nothing changes.
        assert_eq!(answer(4), Value::Null);

        // A folder before the first request of its project: the project loads.
        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}));
        server.handle(will_rename(2, dir.join("src/Ui"), dir.join("src/View")));
        let out = responses(&server.out);
        let changes = out.iter().find(|m| m["id"] == 2).unwrap()["result"]["changes"].clone();
        assert_eq!(changes[file(card.clone()).as_str()], json!([at(1, 10, 16, "App\\View")]));

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_refused_prepare_rename_is_an_error() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src/Ui")).unwrap();
        let file = dir.join("src/Ui/Counter.phem");
        let text = "<?phem\nnamespace App\\Ui;\n\nfinal class Counter\n{\n    public function render()\n    {\n        return <b />;\n    }\n}\n";
        std::fs::write(&file, text).unwrap();
        let uri = lsp::Url::from_file_path(&file).unwrap();

        let mut server = Server::new(Vec::new());
        for message in [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {"textDocument": {"rename": {"prepareSupport": true}}}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
            json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/prepareRename", "params": {"textDocument": {"uri": uri}, "position": position(text, text.find("render()").unwrap())}}),
        ] {
            server.handle(message);
        }

        // The editor shows the message before it asks for the new name.
        let out = responses(&server.out);
        let answer = out.iter().find(|m| m["id"] == 2).unwrap();
        assert_eq!(answer["error"], json!({"code": -32803, "message": "Phem and PHP call `render()` by its name: it cannot have another name"}));
        assert!(answer.get("result").is_none());

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_client_without_prepare_support_gets_a_plain_rename_provider() {
        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}));
        assert_eq!(responses(&server.out)[0]["result"]["capabilities"]["renameProvider"], true);
    }

    #[test]
    fn checks_the_components_of_the_packages_with_the_app() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        std::fs::create_dir_all(dir.join("vendor/composer")).unwrap();
        std::fs::create_dir_all(dir.join("vendor/acme/ui/components")).unwrap();
        std::fs::write(dir.join("vendor/acme/ui/composer.json"), "{}").unwrap();
        std::fs::write(dir.join("vendor/composer/installed.json"), r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#).unwrap();
        // W002 in the package: a list item with no key.
        let badge = dir.join("vendor/acme/ui/components/Badge.phem");
        std::fs::write(&badge, "<?phem\nnamespace Acme\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Badge()\n{\n    return <ul>{% for i in [1] %}<li>{{ i }}</li>{% endfor %}</ul>;\n}\n").unwrap();
        let file = dir.join("src/index.phem");
        let text = "<?phem\nnamespace App;\n\nuse Acme\\Ui\\Badge;\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Home()\n{\n    return <div><Badge /><Missing /></div>;\n}\n";
        std::fs::write(&file, text).unwrap();
        let uri = lsp::Url::from_file_path(&file).unwrap();

        let mut server = Server::new(Vec::new());
        let input = [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
        ];
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }
        server.check_dirty();

        // `<Badge>` is a component of the package. Only the app file has diagnostics.
        let out = responses(&server.out);
        let published: Vec<_> = out.iter().filter(|m| m["method"] == "textDocument/publishDiagnostics").collect();
        assert_eq!(published.len(), 1, "{published:?}");
        assert_eq!(published[0]["params"]["uri"], json!(uri));
        let codes: Vec<_> = published[0]["params"]["diagnostics"].as_array().unwrap().iter().map(|d| d["code"].clone()).collect();
        assert_eq!(codes, [json!("E010")]);

        // The app checks a file of the package, but the class index of the file is the one of
        // the package.
        assert_eq!(installer_root(&badge, None), Some(dir.clone()));
        assert_eq!(find_root(&badge, None), dir.join("vendor/acme/ui"));

        std::fs::remove_dir_all(dir).unwrap();
    }

    /// Opens the documents in the workspace, and checks the dirty projects two times, as after
    /// two changes. `between` comes before the second check.
    fn open_and_check(workspace: &Path, docs: &[(&Path, &str)], between: Option<Value>) -> Vec<Value> {
        let handle = |server: &mut Server<Vec<u8>>, input: Vec<Value>| {
            let bytes: String = input.into_iter().map(frame).collect();
            let mut reader = BufReader::new(bytes.as_bytes());
            while let Some(m) = read_message(&mut reader).unwrap() {
                server.handle(m);
            }
        };

        let mut server = Server::new(Vec::new());
        let root = lsp::Url::from_file_path(workspace).unwrap();
        let mut input = vec![json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": root}})];
        for (file, text) in docs {
            let uri = lsp::Url::from_file_path(file).unwrap();
            input.push(json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}));
        }

        handle(&mut server, input);
        server.check_dirty();

        handle(&mut server, between.into_iter().collect());
        let checked: Vec<PathBuf> = server.published.keys().cloned().collect();
        server.dirty.extend(checked);
        server.check_dirty();

        responses(&server.out)
    }

    #[test]
    fn a_wrong_package_root_shows_an_error_and_checks_the_app() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        std::fs::create_dir_all(dir.join("vendor/composer")).unwrap();
        std::fs::write(dir.join("vendor/composer/installed.json"), r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#).unwrap();
        let file = dir.join("src/index.phem");
        let text = "<?phem\nnamespace App;\n\nfunction Home()\n{\n    return <Missing />;\n}\n";
        std::fs::write(&file, text).unwrap();

        let out = open_and_check(&dir, &[(&file, text)], None);

        // One message for two checks with the same error.
        let messages: Vec<_> = out.iter().filter(|m| m["method"] == "window/showMessage").collect();
        assert_eq!(messages.len(), 1, "{messages:?}");
        assert!(messages[0]["params"]["message"].as_str().unwrap().contains("the package `acme/ui` gives the source dir `components`"));
        let diagnostics = out.iter().find(|m| m["method"] == "textDocument/publishDiagnostics").unwrap();
        assert_eq!(diagnostics["params"]["diagnostics"][0]["code"], "E010");

        // After a Composer change, the error shows again.
        let installed = lsp::Url::from_file_path(dir.join("vendor/composer/installed.json")).unwrap();
        let change = json!({"jsonrpc": "2.0", "method": "workspace/didChangeWatchedFiles", "params": {"changes": [{"uri": installed, "type": 2}]}});
        let out = open_and_check(&dir, &[(&file, text)], Some(change));
        assert_eq!(out.iter().filter(|m| m["method"] == "window/showMessage").count(), 2);

        std::fs::remove_dir_all(dir).unwrap();
    }

    /// An app in `dir` with two packages: `acme/base` in `vendor/`, and `acme/ui` in
    /// `packages/ui`, linked in `vendor/` (a Composer path repository). `acme/ui` gives its own root
    /// too, but it has no `vendor/`: only the app has `acme/base`.
    #[cfg(unix)]
    fn linked_app(dir: &Path) {
        let write = |file: &str, text: &str| {
            std::fs::create_dir_all(dir.join(file).parent().unwrap()).unwrap();
            std::fs::write(dir.join(file), text).unwrap();
        };

        write("composer.json", "{}");
        write("src/index.phem", "<?phem\nnamespace App;\n\nfunction Home()\n{\n    return <p />;\n}\n");
        write("vendor/acme/base/components/Base.phem", "<?phem\nnamespace Acme\\Base;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Base()\n{\n    return <b />;\n}\n");
        write("packages/ui/composer.json", r#"{"name": "acme/ui", "extra": {"phem": {"source": "components"}}}"#);
        write("packages/ui/components/Badge.phem", "<?phem\n");
        write("vendor/composer/installed.json", r#"{"packages": [
            {"name": "acme/base", "install-path": "../acme/base", "extra": {"phem": {"source": "components"}}},
            {"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}
        ]}"#);
        std::os::unix::fs::symlink(dir.join("packages/ui"), dir.join("vendor/acme/ui")).unwrap();
    }

    #[cfg(unix)]
    #[test]
    fn the_app_checks_a_linked_package_at_its_real_files() {
        let dir = crate::tests::temp_dir();
        linked_app(&dir);
        let badge = dir.join("packages/ui/components/Badge.phem");
        let uri = json!(lsp::Url::from_file_path(&badge).unwrap());
        let publishes = |out: &[Value]| out.iter().filter(|m| m["method"] == "textDocument/publishDiagnostics" && m["params"]["uri"] == uri).map(|m| m["params"]["diagnostics"].clone()).collect::<Vec<_>>();

        // Only the package file is open, and the app has no check yet. The editor has the text of
        // the document, not the text on disk. `<Base>` is in the app only, so the package does
        // not check itself: it would report E010.
        let text = "<?phem\nnamespace Acme\\Ui;\n\nuse Acme\\Base\\Base;\n\nfunction Badge()\n{\n    return <div><Base /><Missing /></div>;\n}\n";
        let out = open_and_check(&dir, &[(&badge, text)], None);
        let codes: Vec<_> = publishes(&out).iter().flat_map(|d| d.as_array().unwrap().iter().map(|d| d["code"].clone()).collect::<Vec<_>>()).collect();
        assert!(!codes.is_empty() && codes.iter().all(|c| c == "E010"), "{codes:?}");
        assert!(publishes(&out).iter().all(|d| d.as_array().unwrap().len() == 1), "only `<Missing>`: {:?}", publishes(&out));

        std::fs::remove_dir_all(dir).unwrap();
    }

    /// Gives the messages to a server.
    fn feed(server: &mut Server<Vec<u8>>, input: Vec<Value>) {
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }
    }

    fn file_event(file: &Path, typ: u32) -> Value {
        json!({"jsonrpc": "2.0", "method": "workspace/didChangeWatchedFiles", "params": {"changes": [{"uri": lsp::Url::from_file_path(file).unwrap(), "type": typ}]}})
    }

    /// The codes of the last diagnostics of a file.
    fn last_codes(server: &Server<Vec<u8>>, file: &Path) -> Vec<Value> {
        let uri = json!(lsp::Url::from_file_path(file).unwrap());
        let out = responses(&server.out);
        let last = out.iter().rev().find(|m| m["method"] == "textDocument/publishDiagnostics" && m["params"]["uri"] == uri);
        last.map(|m| m["params"]["diagnostics"].as_array().unwrap().iter().map(|d| d["code"].clone()).collect()).unwrap_or_default()
    }

    #[test]
    fn publishes_a_warning_for_an_asset_path_with_no_file() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), r#"{"autoload": {"psr-4": {"App\\": "src/"}}}"#).unwrap();
        std::fs::create_dir_all(dir.join("vendor/symfony/asset-mapper")).unwrap();
        std::fs::create_dir_all(dir.join("assets/images")).unwrap();
        std::fs::create_dir_all(dir.join("src/Ui")).unwrap();
        std::fs::write(dir.join("assets/images/logo.svg"), "<svg/>").unwrap();
        let page = dir.join("src/Ui/HomePage.phem");
        let text = "<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{\n    return <p><img src={{ asset('images/logo.svg') }} /><img src={{ asset('images/hero.webp') }} /></p>;\n}\n";
        std::fs::write(&page, text).unwrap();

        let mut server = Server::new(Vec::new());
        feed(
            &mut server,
            vec![
                json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}}),
                json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": lsp::Url::from_file_path(&page).unwrap(), "languageId": "phem", "version": 1, "text": text}}}),
            ],
        );
        server.check_dirty();

        let uri = json!(lsp::Url::from_file_path(&page).unwrap());
        let out = responses(&server.out);
        let published = out.iter().rev().find(|m| m["method"] == "textDocument/publishDiagnostics" && m["params"]["uri"] == uri).unwrap();
        let start = text.lines().nth(5).unwrap().find("images/hero").unwrap();
        assert_eq!(published["params"]["diagnostics"], json!([{
            "range": {"start": {"line": 5, "character": start}, "end": {"line": 5, "character": start + "images/hero.webp".len()}},
            "severity": 2,
            "code": "unknown-asset",
            "source": "phem",
            "message": "No asset has the path `images/hero.webp`\nhelp: AssetMapper and public/ have no file with this path",
        }]));

        // A new asset: the check runs again.
        let hero = dir.join("assets/images/hero.webp");
        std::fs::write(&hero, "").unwrap();
        feed(&mut server, vec![file_event(&hero, 1)]);
        server.check_dirty();

        assert_eq!(last_codes(&server, &page), Vec::<Value>::new());

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_new_package_root_is_checked_after_its_first_file() {
        // A package whose root does not exist yet.
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), r#"{"name": "acme/ui", "extra": {"phem": {"source": "components"}}}"#).unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        let mut server = Server::new(Vec::new());
        feed(&mut server, vec![json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}})]);
        assert!(server.sources.of(&dir).error.is_some());

        let badge = dir.join("components/Badge.phem");
        std::fs::create_dir_all(badge.parent().unwrap()).unwrap();
        std::fs::write(&badge, "<?phem\nnamespace Acme\\Ui;\n\nfunction Badge()\n{\n    return <Missing />;\n}\n").unwrap();
        feed(&mut server, vec![file_event(&badge, 1)]);
        server.check_dirty();

        assert_eq!(last_codes(&server, &badge), [json!("E010")]);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[cfg(unix)]
    #[test]
    fn a_package_that_the_app_installs_does_not_check_itself() {
        let dir = crate::tests::temp_dir();
        linked_app(&dir);
        let badge = dir.join("packages/ui/components/Badge.phem");
        std::fs::write(&badge, "<?phem\nnamespace Acme\\Ui;\n\nuse Acme\\Base\\Base;\n\nfunction Badge()\n{\n    return <div><Base /><Missing /></div>;\n}\n").unwrap();

        // The package checked itself before (E010 for `<Base>` and `<Missing>`), then a Composer
        // change makes the app and the package dirty.
        let mut server = Server::new(Vec::new());
        feed(&mut server, vec![json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}})]);
        let package = dir.join("packages/ui");
        server.dirty.insert(package.clone());
        server.workspace = None;
        server.check_dirty();
        assert_eq!(last_codes(&server, &badge), [json!("E010"), json!("E010")]);

        server.workspace = Some(dir.clone());
        server.dirty.extend([dir.clone(), package.clone()]);
        server.check_dirty();

        // Only the app checks the file: `<Base>` is a component of the app.
        assert_eq!(last_codes(&server, &badge), [json!("E010")]);
        assert!(!server.published.contains_key(&package));

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn the_files_of_the_packages_are_read_one_time() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("vendor/acme/ui/components")).unwrap();
        std::fs::create_dir_all(dir.join("vendor/composer")).unwrap();
        std::fs::write(dir.join("vendor/composer/installed.json"), r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#).unwrap();
        let badge = dir.join("vendor/acme/ui/components/Badge.phem");
        std::fs::write(&badge, "<?phem\nnamespace Acme\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Badge()\n{\n    return <b />;\n}\n").unwrap();
        let home = dir.join("src/index.phem");
        let text = "<?phem\nnamespace App;\n\nuse Acme\\Ui\\Badge;\n\nfunction Home()\n{\n    return <Badge />;\n}\n";
        std::fs::create_dir_all(home.parent().unwrap()).unwrap();
        std::fs::write(&home, text).unwrap();

        let mut server = Server::new(Vec::new());
        feed(&mut server, vec![
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": lsp::Url::from_file_path(&home).unwrap(), "languageId": "phem", "version": 1, "text": text}}}),
        ]);
        server.check_dirty();
        assert_eq!(last_codes(&server, &home), Vec::<Value>::new());

        // A change on disk with no event: the check keeps the text that it read.
        std::fs::write(&badge, "<?phem\nnamespace Acme\\Ui;\n").unwrap();
        server.dirty.insert(dir.clone());
        server.check_dirty();
        assert_eq!(last_codes(&server, &home), Vec::<Value>::new());

        // The event of the change: the check reads the file again.
        feed(&mut server, vec![file_event(&badge, 2)]);
        server.check_dirty();
        assert_eq!(last_codes(&server, &home), [json!("E010")]);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[cfg(unix)]
    #[test]
    fn a_linked_package_file_open_in_vendor_keeps_its_path() {
        let dir = crate::tests::temp_dir();
        linked_app(&dir);
        let badge = dir.join("vendor/acme/ui/components/Badge.phem");
        let text = "<?phem\nnamespace Acme\\Ui;\n\nfunction Badge()\n{\n    return <Missing />;\n}\n";

        let out = open_and_check(&dir, &[(&badge, text)], None);

        // The editor opened the file in `vendor/`: the diagnostics go there, not to the real path.
        let uri = json!(lsp::Url::from_file_path(&badge).unwrap());
        let published = out.iter().find(|m| m["method"] == "textDocument/publishDiagnostics" && m["params"]["uri"] == uri).unwrap();
        assert_eq!(published["params"]["diagnostics"][0]["code"], "E010");

        std::fs::remove_dir_all(dir).unwrap();
    }

    /// An app in `dir` with the package `acme/ui` in `vendor/`, and its page that renders `<Badge>`.
    /// Returns the file of the package and the file of the page.
    fn app_with_badge(dir: &Path) -> (PathBuf, PathBuf) {
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("vendor/composer")).unwrap();
        std::fs::create_dir_all(dir.join("vendor/acme/ui/components")).unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        std::fs::write(dir.join("vendor/composer/installed.json"), r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#).unwrap();
        let badge = dir.join("vendor/acme/ui/components/Badge.phem");
        std::fs::write(&badge, "<?phem\nnamespace Acme\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Badge()\n{\n    return <b />;\n}\n").unwrap();
        let home = dir.join("src/index.phem");
        std::fs::write(&home, "<?phem\nnamespace App;\n\nuse Acme\\Ui\\Badge;\n\nfunction Home()\n{\n    return <Badge />;\n}\n").unwrap();

        (badge, home)
    }

    fn open(file: &Path) -> Value {
        let text = std::fs::read_to_string(file).unwrap();
        json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": lsp::Url::from_file_path(file).unwrap(), "languageId": "phem", "version": 1, "text": text}}})
    }

    #[test]
    fn answers_the_compiled_files_request() {
        let dir = crate::tests::temp_dir();
        let (badge, home) = app_with_badge(&dir);
        let build = dir.join("build");
        std::fs::create_dir_all(build.join("php/vendor/acme/ui")).unwrap();
        std::fs::write(build.join("php/index.php"), "").unwrap();
        std::fs::write(build.join("php/vendor/acme/ui/Badge.php"), "").unwrap();
        std::fs::write(build.join("manifest.json"), r#"{"templates": {"index.0.twig": {"source": "src/index.phem", "line": 8}, "vendor/acme/ui/Badge.0.twig": {"source": "vendor/acme/ui/components/Badge.phem", "line": 9}}}"#).unwrap();

        let at = |id: i64, file: &Path, line: u32| {
            json!({"jsonrpc": "2.0", "id": id, "method": COMPILED_FILES, "params": {"textDocument": {"uri": lsp::Url::from_file_path(file).unwrap()}, "position": {"line": line, "character": 12}}})
        };
        let initialize = |build_dir: &str| {
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap(), "initializationOptions": {"buildDir": build_dir}}})
        };

        let mut server = Server::new(Vec::new());
        feed(&mut server, vec![initialize("build"), open(&home), at(2, &home, 7), at(3, &badge, 8), at(4, &home, 3)]);

        let out = responses(&server.out);
        let answer = |id: i64| out.iter().find(|m| m["id"] == id).unwrap().clone();
        let uri = |path: &str| json!(lsp::Url::from_file_path(build.join(path)).unwrap());

        // The PHP file keeps the line of the position. The template of the markup at the position
        // is the current one.
        assert_eq!(
            answer(2)["result"],
            json!({"php": {"uri": uri("php/index.php"), "line": 7}, "templates": [{"uri": uri("templates/index.0.twig"), "name": "index.0.twig", "line": 7, "current": true}]})
        );

        // A package file has the key of the package in the build of the app.
        assert_eq!(answer(3)["result"]["php"]["uri"], uri("php/vendor/acme/ui/Badge.php"));
        assert_eq!(answer(3)["result"]["templates"][0]["name"], "vendor/acme/ui/Badge.0.twig");

        // Outside the markup, no template is the current one.
        assert_eq!(answer(4)["result"]["templates"][0]["current"], false);

        // With the default build dir, the editor shows the message of the error.
        let mut server = Server::new(Vec::new());
        feed(&mut server, vec![json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}}), at(2, &home, 7)]);

        let out = responses(&server.out);
        assert_eq!(out[1]["error"], json!({"code": REQUEST_FAILED, "message": "No build output in `var/phem`. Run `phemc build`."}));

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_closed_package_document_is_read_again_from_disk() {
        let dir = crate::tests::temp_dir();
        let (badge, home) = app_with_badge(&dir);
        let mut server = Server::new(Vec::new());
        feed(&mut server, vec![json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}}), open(&home)]);
        server.check_dirty();
        assert_eq!(last_codes(&server, &home), Vec::<Value>::new());

        // The package file changes on disk with no event, and the editor opens and closes it.
        std::fs::write(&badge, "<?phem\nnamespace Acme\\Ui;\n").unwrap();
        let uri = lsp::Url::from_file_path(&badge).unwrap();
        feed(&mut server, vec![open(&badge), json!({"jsonrpc": "2.0", "method": "textDocument/didClose", "params": {"textDocument": {"uri": uri}}})]);
        server.check_dirty();

        assert_eq!(last_codes(&server, &home), [json!("E010")]);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_removed_package_root_is_read_again() {
        let dir = crate::tests::temp_dir();
        let (badge, home) = app_with_badge(&dir);
        let mut server = Server::new(Vec::new());
        feed(&mut server, vec![json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}}), open(&home)]);
        server.check_dirty();

        // The package goes away, and `installed.json` has it still (a `composer update` that runs).
        std::fs::remove_dir_all(dir.join("vendor/acme")).unwrap();
        feed(&mut server, vec![file_event(&badge, 3)]);
        server.check_dirty();

        let out = responses(&server.out);
        assert!(out.iter().any(|m| m["method"] == "window/showMessage" && m["params"]["message"].as_str().unwrap().contains("acme/ui")));
        assert_eq!(last_codes(&server, &home), [json!("E010")]);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn answers_references_and_usage_counts() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        let card = dir.join("src/Card.phem");
        let card_text = "<?phem\nnamespace App;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card()\n{\n    return <p />;\n}\n";
        std::fs::write(&card, card_text).unwrap();
        let page = dir.join("src/index.phem");
        std::fs::write(&page, "<?phem\nnamespace App;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Home()\n{\n    return <div><Card /><Card /></div>;\n}\n").unwrap();
        let card_uri = lsp::Url::from_file_path(&card).unwrap();
        let page_uri = lsp::Url::from_file_path(&page).unwrap();

        let mut server = Server::new(Vec::new());
        let input = [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": card_uri, "languageId": "phem", "version": 1, "text": card_text}}}),
            json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/codeLens", "params": {"textDocument": {"uri": card_uri}}}),
            json!({"jsonrpc": "2.0", "id": 3, "method": "textDocument/references", "params": {"textDocument": {"uri": card_uri}, "position": {"line": 6, "character": 10}, "context": {"includeDeclaration": true}}}),
            json!({"jsonrpc": "2.0", "id": 4, "method": "textDocument/definition", "params": {"textDocument": {"uri": card_uri}, "position": {"line": 6, "character": 10}}}),
        ];
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }

        let out = responses(&server.out);
        assert_eq!(out[0]["result"]["capabilities"]["referencesProvider"], true);

        // The usage count of `Card`: the client shows the two tags of the page.
        let lens = &out.iter().find(|m| m["id"] == 2).unwrap()["result"][0];
        assert_eq!(lens["range"]["start"], json!({"line": 6, "character": 9}));
        assert_eq!(lens["command"]["title"], "2 usages");
        assert_eq!(lens["command"]["command"], SHOW_REFERENCES);
        assert_eq!(lens["command"]["arguments"][0], json!(card_uri));
        assert_eq!(lens["command"]["arguments"][1], json!({"line": 6, "character": 9}));
        let tag = |character: u32| json!({"uri": page_uri, "range": {"start": {"line": 8, "character": character}, "end": {"line": 8, "character": character + 4}}});
        assert_eq!(lens["command"]["arguments"][2], json!([tag(17), tag(25)]));

        let references = &out.iter().find(|m| m["id"] == 3).unwrap()["result"];
        assert_eq!(references.as_array().unwrap().len(), 3);
        assert_eq!(references[0]["uri"], json!(card_uri));
        assert_eq!(references[1], tag(17));

        // A declaration goes to itself.
        let definition = &out.iter().find(|m| m["id"] == 4).unwrap()["result"];
        assert_eq!(definition, &json!({"uri": card_uri, "range": {"start": {"line": 6, "character": 9}, "end": {"line": 6, "character": 9}}}));

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn the_references_of_a_built_in_function_have_no_declaration() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        let page = dir.join("src/index.phem");
        let page_text = "<?phem\nnamespace App;\n\nfunction Home(string $s)\n{\n    return mb_strlen($s) + mb_strlen('a');\n}\n";
        std::fs::write(&page, page_text).unwrap();
        let page_uri = lsp::Url::from_file_path(&page).unwrap();

        let mut server = Server::new(Vec::new());
        let input = [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": page_uri, "languageId": "phem", "version": 1, "text": page_text}}}),
            json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/references", "params": {"textDocument": {"uri": page_uri}, "position": {"line": 5, "character": 12}, "context": {"includeDeclaration": true}}}),
            json!({"jsonrpc": "2.0", "id": 3, "method": "textDocument/definition", "params": {"textDocument": {"uri": page_uri}, "position": {"line": 5, "character": 12}}}),
        ];
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }

        let out = responses(&server.out);

        // The two calls, and not the stub of the declaration.
        let call = |character: u32| json!({"uri": page_uri, "range": {"start": {"line": 5, "character": character}, "end": {"line": 5, "character": character + 9}}});
        let references = &out.iter().find(|m| m["id"] == 2).unwrap()["result"];
        assert_eq!(references, &json!([call(11), call(27)]));

        // A built-in function has no definition.
        assert_eq!(out.iter().find(|m| m["id"] == 3).unwrap()["result"], Value::Null);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_constant_goes_to_its_name_in_an_open_document() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        let limits = dir.join("src/Limits.phem");
        std::fs::write(&limits, "<?phem\nnamespace App;\n\nconst LIMIT = 3;\n").unwrap();
        let page = dir.join("src/index.phem");
        let page_text = "<?phem\nnamespace App;\n\nfunction Home()\n{\n    return LIMIT;\n}\n";
        std::fs::write(&page, page_text).unwrap();
        let limits_uri = lsp::Url::from_file_path(&limits).unwrap();
        let page_uri = lsp::Url::from_file_path(&page).unwrap();

        // Two new lines before the constant, not saved.
        let limits_text = "<?phem\nnamespace App;\n\n// The limits.\n\nconst LIMIT = 3;\n";

        let mut server = Server::new(Vec::new());
        let input = [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": limits_uri, "languageId": "phem", "version": 1, "text": limits_text}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": page_uri, "languageId": "phem", "version": 1, "text": page_text}}}),
            json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/definition", "params": {"textDocument": {"uri": page_uri}, "position": {"line": 5, "character": 13}}}),
        ];
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }

        let out = responses(&server.out);
        let at = json!({"line": 5, "character": 6});
        assert_eq!(out.iter().find(|m| m["id"] == 2).unwrap()["result"], json!({"uri": limits_uri, "range": {"start": at, "end": at}}));

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn answers_the_document_highlight_with_the_open_documents() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();
        std::fs::write(dir.join("src/Card.phem"), "<?phem\nnamespace App;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card()\n{\n    return <p />;\n}\n").unwrap();
        let page = dir.join("src/index.phem");
        let page_text = "<?phem\nnamespace App;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Home()\n{\n    return <div><Card /><Card /></div>;\n}\n";
        std::fs::write(&page, page_text).unwrap();
        let page_uri = lsp::Url::from_file_path(&page).unwrap();
        let at = |id: u32, line: u32, character: u32| json!({"jsonrpc": "2.0", "id": id, "method": "textDocument/documentHighlight", "params": {"textDocument": {"uri": page_uri}, "position": {"line": line, "character": character}}});

        let mut server = Server::new(Vec::new());
        let input = [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": page_uri, "languageId": "phem", "version": 1, "text": page_text}}}),
            at(2, 8, 18),
            at(3, 8, 6),
        ];
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }

        let out = responses(&server.out);
        assert_eq!(out[0]["result"]["capabilities"]["documentHighlightProvider"], true);

        // The two tags of the page, not the declaration in `Card.phem`.
        let tag = |character: u32| json!({"range": {"start": {"line": 8, "character": character}, "end": {"line": 8, "character": character + 4}}, "kind": 2});
        assert_eq!(out.iter().find(|m| m["id"] == 2).unwrap()["result"], json!([tag(17), tag(25)]));

        // No declaration at `return`.
        assert_eq!(out.iter().find(|m| m["id"] == 3).unwrap()["result"], Value::Null);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn answers_the_folding_ranges_of_a_document() {
        let dir = crate::tests::temp_dir();
        let page = dir.join("index.phem");
        let text = "<?phem\nuse A\\B;\nuse A\\C;\n\n/*\n * Home.\n */\nfunction Home()\n{\n    return <div>\n        <p>a</p>\n    </div>;\n}\n";
        let uri = lsp::Url::from_file_path(&page).unwrap();

        let mut server = Server::new(Vec::new());
        let input = [
            json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}}}),
            json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
            json!({"jsonrpc": "2.0", "id": 2, "method": "textDocument/foldingRange", "params": {"textDocument": {"uri": uri}}}),
        ];
        let bytes: String = input.into_iter().map(frame).collect();
        let mut reader = BufReader::new(bytes.as_bytes());
        while let Some(m) = read_message(&mut reader).unwrap() {
            server.handle(m);
        }

        let out = responses(&server.out);
        assert_eq!(out[0]["result"]["capabilities"]["foldingRangeProvider"], true);
        assert_eq!(
            out.iter().find(|m| m["id"] == 2).unwrap()["result"],
            json!([
                {"startLine": 1, "endLine": 2, "kind": "imports"},
                {"startLine": 4, "endLine": 6, "kind": "comment"},
                {"startLine": 8, "endLine": 11},
                {"startLine": 9, "endLine": 10},
            ])
        );

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[cfg(unix)]
    #[test]
    fn a_new_class_of_a_linked_package_goes_into_the_index_of_the_app() {
        // As a Composer path repository: `vendor/phem/phem` is a link to the package, outside the app.
        let dir = crate::tests::temp_dir();
        let package = dir.join("phem");
        std::fs::create_dir_all(package.join("src")).unwrap();
        std::fs::write(package.join("composer.json"), r#"{"autoload": {"psr-4": {"Phem\\": "src/"}}}"#).unwrap();
        std::fs::write(package.join("src/Html.php"), "<?php\n").unwrap();
        let app = dir.join("app");
        std::fs::create_dir_all(app.join("src")).unwrap();
        std::fs::create_dir_all(app.join("vendor/composer")).unwrap();
        std::fs::create_dir_all(app.join("vendor/phem")).unwrap();
        std::os::unix::fs::symlink("../../../phem", app.join("vendor/phem/phem")).unwrap();
        std::fs::write(app.join("composer.json"), r#"{"autoload": {"psr-4": {"App\\": "src/"}}}"#).unwrap();
        std::fs::write(
            app.join("vendor/composer/autoload_psr4.php"),
            "<?php\n$vendorDir = dirname(__DIR__);\n$baseDir = dirname($vendorDir);\nreturn array(\n    'Phem\\\\' => array($vendorDir . '/phem/phem/src'),\n    'App\\\\' => array($baseDir . '/src'),\n);\n",
        )
        .unwrap();
        let page = app.join("src/index.phem");
        std::fs::write(&page, "<?phem\n").unwrap();

        let mut server = Server::new(Vec::new());
        let class = |server: &mut Server<Vec<u8>>, fqn: &str| server.project(&page).1.file_of(SymbolKind::Class, fqn);
        assert!(class(&mut server, "Phem\\Html").is_some());
        assert!(class(&mut server, "Phem\\NewClass").is_none());

        // The editor sends the real path of the new file: it is in the package, not in the app.
        let file = package.join("src/NewClass.php");
        std::fs::write(&file, "<?php\n").unwrap();
        server.file_changed(&file, lsp::FileChangeType::CREATED);
        assert!(class(&mut server, "Phem\\NewClass").is_some());

        std::fs::remove_file(&file).unwrap();
        server.file_changed(&file, lsp::FileChangeType::DELETED);
        assert!(class(&mut server, "Phem\\NewClass").is_none());

        // A new class of the app goes into the index too.
        std::fs::write(app.join("src/Kernel.php"), "<?php\n").unwrap();
        server.file_changed(&app.join("src/Kernel.php"), lsp::FileChangeType::CREATED);
        assert!(class(&mut server, "App\\Kernel").is_some());

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn answers_the_workspace_symbols_with_the_open_documents() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src/Ui")).unwrap();
        let team = dir.join("src/Ui/TeamPage.phem");
        std::fs::write(&team, "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Page;\n\n#[Page('/team')]\nclass TeamPage\n{\n}\n").unwrap();
        let card = dir.join("src/Ui/TeamCard.phem");
        std::fs::write(&card, "<?phem\n").unwrap();
        let card_text = "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction TeamCard()\n{\n    return <p />;\n}\n";

        let mut server = Server::new(Vec::new());
        let card_uri = lsp::Url::from_file_path(&card).unwrap();
        feed(
            &mut server,
            vec![
                json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}}),
                json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": card_uri, "languageId": "phem", "version": 1, "text": card_text}}}),
                json!({"jsonrpc": "2.0", "id": 2, "method": "workspace/symbol", "params": {"query": "team"}}),
                json!({"jsonrpc": "2.0", "id": 3, "method": "workspace/symbol", "params": {"query": "/team"}}),
            ],
        );

        let out = responses(&server.out);
        assert_eq!(out[0]["result"]["capabilities"]["workspaceSymbolProvider"], true);

        // The unsaved component of the open document is a symbol too.
        let mut found: Vec<(String, String)> =
            out.iter().find(|m| m["id"] == 2).unwrap()["result"].as_array().unwrap().iter().map(|s| (s["name"].as_str().unwrap().to_string(), s["containerName"].as_str().unwrap().to_string())).collect();
        found.sort();
        assert_eq!(found, [("/team".to_string(), "TeamPage".to_string()), ("TeamCard".into(), "App\\Ui".into()), ("TeamPage".into(), "/team".into())]);

        let path = &out.iter().find(|m| m["id"] == 3).unwrap()["result"];
        assert_eq!(path.as_array().unwrap().len(), 1);
        assert_eq!(path[0]["kind"], json!(lsp::SymbolKind::KEY));
        assert_eq!(path[0]["location"]["uri"], json!(lsp::Url::from_file_path(&team).unwrap()));
        assert_eq!(path[0]["location"]["range"]["end"]["line"], 8);

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn a_changed_controller_file_changes_the_completion() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), r#"{"autoload": {"psr-4": {"App\\": "src/"}}}"#).unwrap();
        std::fs::create_dir_all(dir.join("src/Ui")).unwrap();
        std::fs::create_dir_all(dir.join("assets/controllers")).unwrap();
        let page = dir.join("src/Ui/HomePage.phem");
        let text = "<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{\n    return <p data-hello-target=\"\">x</p>;\n}\n";
        std::fs::write(&page, text).unwrap();

        let controller = dir.join("assets/controllers/hello_controller.js");
        let write_controller = |target: &str| std::fs::write(&controller, format!("export default class extends Controller {{\n    static targets = ['{target}'];\n}}\n")).unwrap();
        write_controller("name");

        let uri = lsp::Url::from_file_path(&page).unwrap();
        let character = text.lines().nth(5).unwrap().find("target=\"").unwrap() + 8;
        let mut id = 1;
        let mut labels = |server: &mut Server<Vec<u8>>| {
            id += 1;
            feed(server, vec![json!({"jsonrpc": "2.0", "id": id, "method": "textDocument/completion", "params": {"textDocument": {"uri": uri}, "position": {"line": 5, "character": character}}})]);
            let out = responses(&server.out);
            let items = &out.iter().rev().find(|m| m["id"] == id).unwrap()["result"];
            items.as_array().unwrap().iter().map(|i| i["label"].as_str().unwrap().to_string()).collect::<Vec<_>>()
        };

        let mut server = Server::new(Vec::new());
        feed(
            &mut server,
            vec![
                json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}}),
                json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
            ],
        );
        assert_eq!(labels(&mut server), ["name"]);

        // The list stays until the event.
        write_controller("output");
        assert_eq!(labels(&mut server), ["name"]);
        feed(&mut server, vec![file_event(&controller, 2)]);
        assert_eq!(labels(&mut server), ["output"]);
    }

    #[test]
    fn a_changed_php_file_changes_the_twig_items_and_the_routes() {
        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), r#"{"autoload": {"psr-4": {"App\\": "src/"}}}"#).unwrap();
        std::fs::create_dir_all(dir.join("src/Ui")).unwrap();
        std::fs::create_dir_all(dir.join("src/Twig")).unwrap();
        std::fs::create_dir_all(dir.join("src/Controller")).unwrap();
        let page = dir.join("src/Ui/HomePage.phem");
        let text = "<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{\n    return <p>{{ 1| }}<a href={{ path('') }}>x</a></p>;\n}\n";
        std::fs::write(&page, text).unwrap();

        let extension = dir.join("src/Twig/AppExtension.php");
        let write_extension = |name: &str| std::fs::write(&extension, format!("<?php\nnamespace App\\Twig;\n\nfinal class AppExtension\n{{\n    #[AsTwigFilter('{name}')]\n    public function format(int $cents): string {{ return ''; }}\n}}\n")).unwrap();
        write_extension("money");

        let uri = lsp::Url::from_file_path(&page).unwrap();
        let line = text.lines().nth(5).unwrap();
        let filter_at = line.find("1|").unwrap() + 2;
        let route_at = line.find("path('").unwrap() + 6;
        let mut id = 1;
        let mut labels = |server: &mut Server<Vec<u8>>, character: usize| {
            id += 1;
            feed(server, vec![json!({"jsonrpc": "2.0", "id": id, "method": "textDocument/completion", "params": {"textDocument": {"uri": uri}, "position": {"line": 5, "character": character}}})]);
            let out = responses(&server.out);
            let items = &out.iter().rev().find(|m| m["id"] == id).unwrap()["result"];
            items.as_array().unwrap().iter().map(|i| i["label"].as_str().unwrap().to_string()).collect::<Vec<_>>()
        };

        let mut server = Server::new(Vec::new());
        feed(
            &mut server,
            vec![
                json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "rootUri": lsp::Url::from_file_path(&dir).unwrap()}}),
                json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}}),
            ],
        );
        assert!(labels(&mut server, filter_at).contains(&"money".to_string()));

        // A changed file: the app index reads it again after the event, not before.
        write_extension("price");
        assert!(labels(&mut server, filter_at).contains(&"money".to_string()));
        feed(&mut server, vec![file_event(&extension, 2)]);
        let filters = labels(&mut server, filter_at);
        assert!(filters.contains(&"price".to_string()) && !filters.contains(&"money".to_string()), "{filters:?}");

        // A new file: the project loads again.
        assert!(!labels(&mut server, route_at).contains(&"api_export".to_string()));
        let controller = dir.join("src/Controller/ApiController.php");
        std::fs::write(&controller, "<?php\nnamespace App\\Controller;\n\n#[Route('/api', name: 'api_')]\nfinal class ApiController\n{\n    #[Route('/export', name: 'export')]\n    public function export() {}\n}\n").unwrap();
        feed(&mut server, vec![file_event(&controller, 1)]);
        assert!(labels(&mut server, route_at).contains(&"api_export".to_string()));

        std::fs::remove_dir_all(dir).unwrap();
    }

    /// The time from a change of a document to its diagnostics, in a project of 500 `.phem` files:
    /// `cargo test --release -p phemc-lsp change_time -- --ignored --nocapture`.
    #[test]
    #[ignore]
    fn change_time() {
        let files: usize = std::env::var("PHEM_FILES").ok().and_then(|n| n.parse().ok()).unwrap_or(500);
        const RUNS: usize = 20;

        let dir = crate::tests::temp_dir();
        std::fs::write(dir.join("composer.json"), "{}").unwrap();
        std::fs::create_dir_all(dir.join("src")).unwrap();

        // Each component renders the component before it. `PHEM_BLOCKS` makes the files larger.
        let blocks: usize = std::env::var("PHEM_BLOCKS").ok().and_then(|n| n.parse().ok()).unwrap_or(0);
        let body: String = (0..blocks).map(|j| format!("\n                <div className=\"row-{j}\">{{% if count > {j} %}}<p title=\"Row {j}\">{{{{ title|upper }}}} {j}</p>{{% else %}}<em>{{{{ count + {j} }}}}</em>{{% endif %}}<button type=\"button\" onClick={{{{ add }}}} disabled={{{{ count > {j} }}}}>Add {j}</button></div>")).collect();
        let component = |i: usize, extra: &str| {
            let child = if i > 0 { format!("<Card{} title={{{{ title }}}} />", i - 1) } else { String::new() };
            format!(
                "<?phem\nnamespace App;\n\nuse Phem\\Attribute\\{{Component, Prop, State}};\nuse Phem\\Node;\n\n#[Component]\nfinal class Card{i}\n{{\n    #[Prop] public string $title;\n    #[State] public int $count = 0;\n\n    public function add(): void\n    {{\n        ++$this->count;\n    }}\n\n    public function render(): Node\n    {{\n        return (\n            <section className=\"card\">\n                <h2>{{{{ title }}}} {{{{ count }}}}</h2>\n                {{% for n in 1..count %}}<span key={{{{ n }}}}>{{{{ n }}}}</span>{{% endfor %}}\n                <button type=\"button\" onClick={{{{ add }}}}>Add</button>\n                {child}{extra}{body}\n            </section>\n        );\n    }}\n}}\n"
            )
        };
        for i in 0..files {
            std::fs::write(dir.join(format!("src/Card{i}.phem")), component(i, "")).unwrap();
        }

        let file = dir.join(format!("src/Card{}.phem", files / 2));
        let uri = lsp::Url::from_file_path(&file).unwrap();
        let mut server = Server::new(Vec::new());
        server.handle(json!({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"capabilities": {}, "initializationOptions": {"sourceDir": "src"}}}));

        let start = Instant::now();
        server.handle(json!({"jsonrpc": "2.0", "method": "textDocument/didOpen", "params": {"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": component(files / 2, "")}}}));
        server.check_dirty();
        println!("open: {:?}", start.elapsed());

        let (mut handle, mut check) = (Vec::new(), Vec::new());
        for run in 0..RUNS {
            // A key press: a new text, with an error in every second run.
            let extra = if run % 2 == 0 { "<Missing />" } else { "" };
            let text = component(files / 2, extra);

            let start = Instant::now();
            server.handle(json!({"jsonrpc": "2.0", "method": "textDocument/didChange", "params": {"textDocument": {"uri": uri, "version": run + 2}, "contentChanges": [{"text": text}]}}));
            handle.push(start.elapsed());

            let start = Instant::now();
            server.check_dirty();
            check.push(start.elapsed());
        }

        handle.sort();
        check.sort();
        // The check found the error of the last change: it compiled the file.
        let out = responses(&server.out);
        let last = out.iter().rev().find(|m| m["method"] == "textDocument/publishDiagnostics" && m["params"]["uri"] == json!(uri)).unwrap();
        assert_eq!(last["params"]["diagnostics"], json!([]));
        assert!(out.iter().any(|m| m["params"]["diagnostics"][0]["code"] == "E010"));

        println!("{files} files, median of {RUNS} changes: didChange {:?}, check {:?} (max {:?})", handle[RUNS / 2], check[RUNS / 2], check[RUNS - 1]);

        std::fs::remove_dir_all(dir).unwrap();
    }
}
