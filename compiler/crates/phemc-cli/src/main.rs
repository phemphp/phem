//! `phemc` — the `.phem` compiler.
//!
//! - `phemc build <src>`: compiles to PHP + Twig, writes the manifest, and warms up the Twig cache
//!   (`bin/console phem:warmup` of the Symfony application). It compiles the `.phem` roots of the
//!   Composer packages with the app (see `phemc_sources`). It runs from the project root.
//! - `phemc check <src>`: reports diagnostics only. `--format json` prints them as JSON (for editors).
//!   `phemc check <file>` and `phemc check -` (stdin) report the diagnostics of one file.
//! - `phemc fmt <paths>`: formats the markup of the `.phem` files. `--check` writes nothing and
//!   fails when a file is not formatted.
//! - `phemc watch <src> --exec <cmd>`: rebuilds on change, restarts `<cmd>`, and tells the open
//!   pages to render again with their state (see `hot`).
//! - `phemc lsp`: runs the language server on stdin and stdout (for editors).
//! - `phemc mcp`: runs the Model Context Protocol server on stdin and stdout (for coding agents).
//! - `phemc docs`, `phemc components`, `phemc examples`, `phemc search`: the texts for the coding
//!   agents (see `phemc_knowledge`).

use anyhow::{bail, Context, Result};
use clap::{Args, Parser, Subcommand, ValueEnum};
use phemc_codegen::{FileDiagnostics, ProjectOutput, SourceInput};
use phemc_sources::SourceRoot;
use phemc_syntax::Severity;
use std::collections::HashMap;
use std::path::{Path, PathBuf};
use std::process::{Child, Command, ExitCode};
use std::sync::mpsc;
use std::time::{Duration, Instant};

#[derive(Parser)]
#[command(name = "phemc", version, about = "Compiles .phem files (PHP + Twig markup) to PHP and Twig")]
struct Cli {
    #[command(subcommand)]
    cmd: Cmd,
}

#[derive(Subcommand)]
enum Cmd {
    /// Compile a source directory.
    Build(BuildArgs),
    /// Report diagnostics, write nothing.
    Check(CheckArgs),
    /// Format the markup of the `.phem` files. The PHP code stays as written.
    Fmt(FmtArgs),
    /// Build, run a command, and rebuild + restart it when a source file changes.
    Watch {
        #[command(flatten)]
        build: BuildArgs,
        /// The command to run (and restart) after each successful build.
        #[arg(long)]
        exec: Option<String>,
        #[command(flatten)]
        hot: HotArgs,
    },
    /// Run the language server on stdin and stdout.
    Lsp,
    /// Run the Model Context Protocol server on stdin and stdout: the docs, the components, the
    /// examples, the search and the check, as tools for the coding agents.
    Mcp {
        /// The project root (the directory of `composer.json`).
        #[arg(long, default_value = ".")]
        project: PathBuf,
        /// The source directory of the app, from the project root. With no `--src`: the dirs of
        /// `autoload.psr-4` in `composer.json` (see `phemc_sources::AppDirs`).
        #[arg(long)]
        src: Option<PathBuf>,
    },
    /// Show the docs of phem (of this version), or the guide of a package.
    Docs {
        /// A doc (`events`), a section (`events#debounce`), or a package guide (`acme/ui`).
        key: Option<String>,
        /// List the key of each section.
        #[arg(long, conflicts_with = "key")]
        toc: bool,
        #[command(flatten)]
        project: ProjectArgs,
    },
    /// Show the components of the app and of the packages, or one component.
    Components {
        /// A component: its tag (`Dialog`) or its FQCN.
        name: Option<String>,
        /// Only the components of a package (`app` for the app).
        #[arg(long)]
        package: Option<String>,
        #[command(flatten)]
        project: ProjectArgs,
    },
    /// Show the examples of the packages: all, the ones of a component, or one example.
    Examples {
        /// A component (its examples), or an example (its code).
        name: Option<String>,
        #[arg(long)]
        package: Option<String>,
        #[command(flatten)]
        project: ProjectArgs,
    },
    /// Search the docs, the components and the examples.
    Search {
        /// The words to search.
        #[arg(required_unless_present = "eval")]
        query: Option<String>,
        /// Run a retrieval eval (a YAML file of queries and keys) and fail under 100 % recall.
        #[arg(long, conflicts_with = "query")]
        eval: Option<PathBuf>,
        /// The number of results.
        #[arg(long, default_value_t = 20)]
        limit: usize,
        #[command(flatten)]
        project: ProjectArgs,
    },
}

#[derive(Clone, Copy, ValueEnum)]
enum Format {
    Text,
    Json,
}

/// The output format of the texts for the agents.
#[derive(Clone, Copy, ValueEnum)]
enum TextFormat {
    Md,
    Json,
}

#[derive(Args, Clone)]
struct ProjectArgs {
    /// The source directory of the app. With no `--src`: the dirs of `autoload.psr-4` in
    /// `composer.json` that have `.phem` files.
    #[arg(long)]
    src: Option<PathBuf>,
    /// The output format: `md` (for the agents) or `json` (for the tools).
    #[arg(long, value_enum, default_value_t = TextFormat::Md)]
    format: TextFormat,
}

#[derive(Args, Clone)]
struct CheckArgs {
    /// The source directory, one `.phem` file, or `-` for a file on stdin.
    path: PathBuf,
    /// The source directory of the app, when `path` is a file or `-`. With no `--src`: the dir of
    /// `autoload.psr-4` in `composer.json` that has the file, else `src`.
    #[arg(long)]
    src: Option<PathBuf>,
    /// The path of the file on stdin: its text replaces this file. With no path, it is a new
    /// file of the app.
    #[arg(long)]
    stdin_path: Option<PathBuf>,
    /// Check the examples of a package too (the demo of a package).
    #[arg(long = "examples-of", value_name = "PACKAGE")]
    examples_of: Vec<String>,
    /// The output format: `text` (on stderr) or `json` (on stdout, for editors).
    #[arg(long, value_enum, default_value_t = Format::Text)]
    format: Format,
}

#[derive(Args, Clone)]
struct FmtArgs {
    /// The `.phem` files and the directories to format.
    #[arg(default_value = "src")]
    paths: Vec<PathBuf>,
    /// Write nothing, and fail when a file is not formatted.
    #[arg(long)]
    check: bool,
    /// The indent unit: a number of spaces (1 to 16), or `tab`.
    #[arg(long, default_value = "4")]
    indent: String,
}

/// The hot reload of `phemc watch` (see `hot`).
#[derive(Args, Clone)]
struct HotArgs {
    /// The address of the hot reload stream. Port 0 takes the port of the last run when it is free.
    #[arg(long, value_name = "ADDR", default_value = "127.0.0.1:0")]
    hot: String,
    /// The origin that the browser connects to, when it is not the address (Docker):
    /// `http://localhost:35729`.
    #[arg(long, value_name = "URL")]
    hot_url: Option<String>,
    /// No hot reload stream.
    #[arg(long, conflicts_with_all = ["hot", "hot_url", "assets", "code"])]
    no_hot: bool,
    /// A dir whose changes reload the assets of the open pages (repeatable). Default: `assets` and
    /// `var/tailwind`, when they exist.
    #[arg(long = "assets", value_name = "DIR")]
    assets: Vec<PathBuf>,
    /// A dir whose `.php` and `.twig` changes render the open pages again (repeatable), with the
    /// source roots. Default: `templates`, when it exists.
    #[arg(long = "code", value_name = "DIR")]
    code: Vec<PathBuf>,
}

#[derive(Args, Clone)]
struct BuildArgs {
    /// The source directory.
    src: PathBuf,
    /// The output directory.
    #[arg(long, default_value = "var/phem")]
    out: PathBuf,
    /// The PHP binary for the Twig warmup.
    #[arg(long, default_value = "php")]
    php: String,
    /// Do not run `bin/console phem:warmup` after the build.
    #[arg(long)]
    no_warmup: bool,
    /// Do not write or remove the Xdebug map (`.xdebug/phem.map`), whatever `PHEM_XDEBUG` is.
    #[arg(long)]
    no_xdebug: bool,
    /// Compile the examples of a package too (the demo of a package).
    #[arg(long = "examples-of", value_name = "PACKAGE")]
    examples_of: Vec<String>,
}

fn main() -> ExitCode {
    let cli = Cli::parse();
    let result = match cli.cmd {
        Cmd::Build(args) => build(&args),
        Cmd::Check(args) => check(&args),
        Cmd::Fmt(args) => fmt::run(&args.paths, args.check, &args.indent),
        Cmd::Watch { build, exec, hot } => watch(&build, exec.as_deref(), &hot).map(|_| true),
        Cmd::Lsp => phemc_lsp::run().map(|_| true).map_err(Into::into),
        Cmd::Mcp { project, src } => mcp::run(&project, src.as_deref()).map(|_| true).map_err(Into::into),
        Cmd::Docs { key, toc, project } => knowledge::docs(key.as_deref(), toc, &project),
        Cmd::Components { name, package, project } => knowledge::components(name.as_deref(), package.as_deref(), &project),
        Cmd::Examples { name, package, project } => knowledge::examples(name.as_deref(), package.as_deref(), &project),
        Cmd::Search { query, eval, limit, project } => knowledge::search(query.as_deref(), eval.as_deref(), limit, &project),
    };

    match result {
        Ok(true) => ExitCode::SUCCESS,
        Ok(false) => ExitCode::FAILURE,
        Err(e) => {
            eprintln!("phemc: {e:#}");
            ExitCode::FAILURE
        }
    }
}

mod fmt;
mod hot;
mod knowledge;
mod mcp;
mod xdebug;

/// The source roots of the project in the current directory: the app and the packages, and the
/// examples of the packages in `examples_of`.
fn source_roots(src: &Path, examples_of: &[String]) -> Result<Vec<SourceRoot>> {
    source_roots_in(Path::new("."), src, examples_of)
}

/// The source roots of a project, and the examples of the packages in `examples_of`.
fn source_roots_in(project: &Path, src: &Path, examples_of: &[String]) -> Result<Vec<SourceRoot>> {
    let mut roots = phemc_sources::roots(project, src)?;
    for package in examples_of {
        let examples = phemc_sources::examples_root(project, &roots, package)?;
        roots.push(examples);
    }

    Ok(roots)
}

fn read_sources(roots: &[SourceRoot]) -> Result<Vec<SourceInput>> {
    Ok(phemc_sources::read(roots, &HashMap::new())?)
}

/// Prints the diagnostics of the command line (see `FileDiagnostics::printed()`). Returns (errors,
/// warnings).
fn report(files: &[FileDiagnostics]) -> (usize, usize) {
    let (mut errors, mut warnings) = (0, 0);
    for f in files {
        for d in f.printed() {
            let severity = match d.severity {
                Severity::Error => {
                    errors += 1;
                    miette::Severity::Error
                }
                Severity::Warning => {
                    warnings += 1;
                    miette::Severity::Warning
                }
                Severity::Hint => continue,
            };

            print_diagnostic(&f.path, &f.text, d, severity);
        }
    }

    (errors, warnings)
}

/// Prints a diagnostic of a file, with its source line, its label and its help.
fn print_diagnostic(path: &str, text: &str, d: &phemc_syntax::Diagnostic, severity: miette::Severity) {
    let mut md = miette::MietteDiagnostic::new(d.message.clone())
        .with_code(d.code)
        .with_severity(severity)
        .with_label(miette::LabeledSpan::new(d.label.clone(), d.span.start, d.span.len().max(1)));
    if let Some(h) = &d.help {
        md = md.with_help(h.clone());
    }

    let report = miette::Report::new(md).with_source_code(miette::NamedSource::new(path, text.to_string()));
    eprintln!("{report:?}");
}

struct Compiled {
    out: Option<ProjectOutput>,
    /// The `.phem` files, and the files in "(2 package(s))" when there are packages.
    files: String,
    errors: usize,
    warnings: usize,
}

fn compile(src: &Path, examples_of: &[String]) -> Result<Compiled> {
    let roots = source_roots(src, examples_of)?;
    let inputs = read_sources(&roots)?;
    let files = files_summary(inputs.len(), packages(&roots));

    let (out, diags) = phemc_codegen::compile(inputs);
    let (errors, warnings) = report(&diags);

    Ok(Compiled { out, files, errors, warnings })
}

/// The number of packages of the roots: the examples of a package are not another package.
fn packages(roots: &[SourceRoot]) -> usize {
    roots.iter().filter_map(|r| r.package.as_ref()).collect::<std::collections::HashSet<_>>().len()
}

/// "42 file(s)", or "42 file(s) (2 package(s))" when there are packages.
fn files_summary(files: usize, packages: usize) -> String {
    match packages {
        0 => format!("{files} file(s)"),
        n => format!("{files} file(s) ({n} package(s))"),
    }
}

fn check(args: &CheckArgs) -> Result<bool> {
    let stdin = args.path.as_os_str() == "-";
    let one = stdin || args.path.is_file();
    let src = match (one, &args.src) {
        (false, _) => args.path.clone(),
        (true, Some(src)) => src.clone(),
        (true, None) => {
            let file = if stdin { args.stdin_path.as_deref().unwrap_or(Path::new("stdin.phem")) } else { &args.path };

            app_dir_of(Path::new("."), file)
        }
    };

    let roots = source_roots(&src, &args.examples_of)?;
    let mut inputs = read_sources(&roots)?;
    let files = files_summary(inputs.len(), packages(&roots));

    // One file: the project compiles with it, and only its diagnostics show.
    let only = one.then(|| one_file(args, &roots, &mut inputs)).transpose()?;
    let (_, mut diags) = phemc_codegen::compile(inputs);
    if let Some(path) = &only {
        diags.retain(|f| &f.path == path);
    }

    let ok = !diags.iter().flat_map(|f| f.printed()).any(|d| d.is_error());
    match args.format {
        // `--format json` prints the diagnostics to stdout. The exit code is the same as with
        // `--format text`.
        Format::Json => println!("{}", diagnostics_json(&diags)),
        Format::Text => {
            let (errors, warnings) = report(&diags);
            eprintln!("phemc: checked {}: {errors} error(s), {warnings} warning(s)", only.as_deref().unwrap_or(&files));
        }
    }

    Ok(ok)
}

/// Puts the file of `phemc check <file>` or `phemc check -` in the inputs, and gives its path. A
/// file of the roots keeps its key. Another file (or stdin with no `--stdin-path`) is a new file
/// of the app.
fn one_file(args: &CheckArgs, roots: &[SourceRoot], inputs: &mut Vec<SourceInput>) -> Result<String> {
    let (path, text) = match args.path.as_os_str() == "-" {
        true => {
            let mut text = String::new();
            std::io::Read::read_to_string(&mut std::io::stdin(), &mut text).context("cannot read stdin")?;
            (args.stdin_path.clone().unwrap_or_else(|| PathBuf::from("stdin.phem")), text)
        }
        false => (args.path.clone(), std::fs::read_to_string(&args.path).with_context(|| format!("cannot read {}", args.path.display()))?),
    };

    Ok(put_file(Path::new("."), roots, inputs, &path, text))
}

/// Puts a text in the inputs as the file of a path, and gives the path from the project root. A
/// file of the roots keeps its key. Another file is a new file of the app.
fn put_file(project: &Path, roots: &[SourceRoot], inputs: &mut Vec<SourceInput>, path: &Path, text: String) -> String {
    let path = path_from(&std::path::absolute(project).unwrap_or_default(), path);
    if let Some(input) = inputs.iter_mut().find(|i| i.path == path) {
        input.text = text;
        return path;
    }

    // A new file: its key must not be the key of a file of the roots.
    let app = roots.iter().find(|r| r.package.is_none());
    let rel = app.and_then(|r| path.strip_prefix(&format!("{}/", r.path))).map_or_else(|| format!("phemc-check/{}", path.trim_start_matches('/')), String::from);
    inputs.push(SourceInput { rel, path: path.clone(), package: None, text });

    path
}

/// The source dir of the app that compiles a file (from the current dir, or absolute): the dir of
/// `autoload.psr-4` that has it, else `src` (see `phemc_sources::AppDirs`).
fn app_dir_of(project: &Path, file: &Path) -> PathBuf {
    phemc_sources::AppDirs::read(project).of_file(project, file).to_path_buf()
}

/// The diagnostics of one file, compiled with the project: the file on disk, or a text in place
/// of it (`phemc mcp`). With no `src`, the source dir of the app is the one of the file (see
/// [`app_dir_of`]).
fn check_one(project: &Path, src: Option<&Path>, path: &Path, text: Option<String>) -> Result<(String, Vec<FileDiagnostics>)> {
    let file = if path.is_absolute() { path.to_path_buf() } else { project.join(path) };
    let src = src.map_or_else(|| app_dir_of(project, &file), Path::to_path_buf);
    let roots = source_roots_in(project, &src, &[])?;
    let mut inputs = read_sources(&roots)?;
    let text = match text {
        Some(t) => t,
        None => std::fs::read_to_string(&file).with_context(|| format!("cannot read {}", path.display()))?,
    };

    let path = put_file(project, &roots, &mut inputs, path, text);
    let (_, mut diags) = phemc_codegen::compile(inputs);
    diags.retain(|f| f.path == path);

    Ok((path, diags))
}

/// The path of a file from a project root (absolute), with `/` separators. A file outside the
/// project keeps its absolute path.
fn path_from(project: &Path, path: &Path) -> String {
    let absolute = if path.is_absolute() { path.to_path_buf() } else { project.join(path) };
    let inner = absolute.strip_prefix(project).map(Path::to_path_buf).unwrap_or(absolute);
    if inner.is_absolute() {
        return inner.to_string_lossy().replace('\\', "/");
    }

    let parts: Vec<String> = inner.components().filter(|c| !matches!(c, std::path::Component::CurDir)).map(|c| c.as_os_str().to_string_lossy().into_owned()).collect();

    parts.join("/")
}

/// The diagnostics as JSON:
/// `{"files": [{"file": "src/Ui/HomePage.phem", "diagnostics": [{"severity", "code", "message", "label",
/// "help", "start": {"line", "character"}, "end": {...}}]}]}`.
/// The file is relative to the project root. The diagnostics are the ones of the command line (see
/// `FileDiagnostics::printed()`). The lines start at 0, and the characters count UTF-16 code units,
/// as the Language Server Protocol and VS Code do.
fn diagnostics_json(files: &[FileDiagnostics]) -> serde_json::Value {
    let files: Vec<_> = files
        .iter()
        .filter(|f| f.printed().next().is_some())
        .map(|f| {
            let diags: Vec<_> = f
                .printed()
                .map(|d| {
                    serde_json::json!({
                        "severity": if d.is_error() { "error" } else { "warning" },
                        "code": d.code,
                        "message": d.message,
                        "label": d.label,
                        "help": d.help,
                        "start": position(&f.text, d.span.start),
                        "end": position(&f.text, end_of(&f.text, d.span.start, d.span.end)),
                    })
                })
                .collect();
            serde_json::json!({ "file": f.path, "diagnostics": diags })
        })
        .collect();

    serde_json::json!({ "files": files })
}

/// The end of a span. An empty span gets the next character, as in the text format.
fn end_of(text: &str, start: usize, end: usize) -> usize {
    if end > start {
        return end;
    }

    text.get(start..).and_then(|rest| rest.chars().next()).map_or(start, |c| start + c.len_utf8())
}

/// The 0-based line and the UTF-16 column of a byte offset, as JSON.
fn position(text: &str, offset: usize) -> serde_json::Value {
    let (line, character) = line_and_column(text, offset);

    serde_json::json!({ "line": line, "character": character })
}

/// The 0-based line and the UTF-16 column of a byte offset. Editors do not keep the byte order
/// mark in the text, so it does not count.
fn line_and_column(text: &str, offset: usize) -> (usize, usize) {
    let mut offset = offset.min(text.len());
    while !text.is_char_boundary(offset) {
        offset -= 1;
    }

    let before = &text[..offset];
    let line_start = before.rfind('\n').map_or(0, |i| i + 1);
    let line = &before[line_start..];

    (before.matches('\n').count(), line.strip_prefix('\u{feff}').unwrap_or(line).encode_utf16().count())
}

fn build(args: &BuildArgs) -> Result<bool> {
    Ok(build_counted(args)?.ok)
}

/// The result of a build, for the hot reload stream.
#[derive(Clone, Copy)]
struct Built {
    ok: bool,
    errors: usize,
    warnings: usize,
}

fn build_counted(args: &BuildArgs) -> Result<Built> {
    let started = Instant::now();
    let Compiled { out, files, errors, warnings } = compile(&args.src, &args.examples_of)?;
    let Some(project) = out else {
        eprintln!("phemc: build failed: {errors} error(s), {warnings} warning(s)");
        return Ok(Built { ok: false, errors, warnings });
    };

    let mut written = write_output(args, &project)?;

    // A breakpoint in a `.phem` file stops in its compiled PHP (with PHEM_XDEBUG=1).
    if !args.no_xdebug {
        let enabled = xdebug::enabled(std::env::var(xdebug::ENV).ok().as_deref());
        written += xdebug::update(Path::new("."), &args.out, &project.files, enabled)?;
    }

    eprintln!(
        "phemc: compiled {files}, {} template(s), {} page(s); {written} file(s) changed, {warnings} warning(s) in {} ms",
        project.manifest.templates.len(),
        project.manifest.pages.len(),
        started.elapsed().as_millis()
    );

    if !args.no_warmup {
        warmup(args)?;
    }

    Ok(Built { ok: true, errors, warnings })
}

/// Writes a file only when its content changed (keeps mtimes for the Twig cache and OPcache).
fn write_if_changed(path: &Path, content: &str) -> Result<bool> {
    if std::fs::read(path).is_ok_and(|old| old == content.as_bytes()) {
        return Ok(false);
    }

    if let Some(dir) = path.parent() {
        std::fs::create_dir_all(dir)?;
    }

    std::fs::write(path, content).with_context(|| format!("cannot write {}", path.display()))?;
    Ok(true)
}

fn write_output(args: &BuildArgs, project: &ProjectOutput) -> Result<usize> {
    let out = &args.out;
    std::fs::create_dir_all(out)?;
    let mut written = 0;
    let mut keep = std::collections::HashSet::new();

    for f in &project.files {
        let p = out.join(&f.php_path);
        written += write_if_changed(&p, &f.php)? as usize;
        keep.insert(p);

        for t in &f.templates {
            let p = out.join("templates").join(&t.name);
            written += write_if_changed(&p, &t.content)? as usize;
            keep.insert(p);
        }
    }

    // Remove stale outputs of deleted sources.
    for dir in ["php", "templates"] {
        for e in walkdir::WalkDir::new(out.join(dir)).into_iter().filter_map(|e| e.ok()) {
            if e.file_type().is_file() && !keep.contains(e.path()) {
                std::fs::remove_file(e.path())?;
                written += 1;
            }
        }
    }

    let manifest = &project.manifest;
    written += write_if_changed(&out.join("manifest.php"), &manifest.to_php())? as usize;
    written += write_if_changed(&out.join("manifest.json"), &manifest.to_json())? as usize;

    let mut autoload = String::from("<?php\n\n// Generated by phemc. Loads the compiled components.\n\n");
    for f in &manifest.files {
        autoload.push_str(&format!("require_once __DIR__.'/{f}';\n"));
    }

    written += write_if_changed(&out.join("autoload.php"), &autoload)? as usize;
    Ok(written)
}

fn warmup(args: &BuildArgs) -> Result<()> {
    let bin = Path::new("bin/console");
    if !bin.exists() || !Path::new("vendor/autoload.php").exists() {
        eprintln!("phemc: skipped the Twig warmup (no bin/console or vendor/; run `composer install`)");
        return Ok(());
    }

    let status = Command::new(&args.php)
        .arg(bin)
        .arg("phem:warmup")
        .status()
        .with_context(|| format!("cannot run `{}`", args.php))?;
    if !status.success() {
        bail!("the Twig warmup failed");
    }

    Ok(())
}

fn spawn(cmd: &str) -> Result<Child> {
    eprintln!("phemc: $ {cmd}");
    Command::new("sh").arg("-c").arg(format!("exec {cmd}")).spawn().context("cannot start the command")
}

/// The dirs that `phemc watch` watches: the source roots (recursive), and the Composer dir of the
/// vendor dir (not recursive) for a change of `installed.json` (a `composer require` or a
/// `composer update`). Composer writes a new file, so the watch is on the dir.
struct Watched {
    roots: Vec<PathBuf>,
    composer: Option<PathBuf>,
    /// The packages of `--examples-of`: their examples dirs are watched too.
    examples_of: Vec<String>,
}

impl Watched {
    /// Watches the roots of the project again: it watches the new dirs and unwatches the old ones.
    /// When the roots cannot be read (a wrong package root), it keeps the dirs that it watches and
    /// adds the source dir of the app, so the app still rebuilds, and a later fix in
    /// `composer.json` or `installed.json` reads the roots again.
    fn update(&mut self, watcher: &mut impl notify::Watcher, project: &Path, src: &Path) -> Result<()> {
        use notify::RecursiveMode;

        let composer = phemc_sources::vendor_dir(project).join("composer");
        if self.composer.as_ref() != Some(&composer) && composer.is_dir() {
            watcher.watch(&composer, RecursiveMode::NonRecursive)?;
            self.composer = Some(composer);
        }

        let (dirs, mut failed): (Vec<PathBuf>, _) = match phemc_sources::roots_or_app(project, src) {
            Ok((roots, None)) => {
                let examples = roots.iter().filter(|r| r.package.as_ref().is_some_and(|p| self.examples_of.contains(p))).filter_map(|r| r.examples.clone()).collect::<Vec<_>>();
                (roots.into_iter().map(|r| r.dir).chain(examples).collect(), None)
            }
            Ok((app, Some(e))) => (self.roots.iter().cloned().chain(app.into_iter().map(|r| r.dir)).collect(), Some(anyhow::Error::from(e))),
            Err(e) => (self.roots.clone(), Some(anyhow::Error::from(e))),
        };

        for dir in self.roots.iter().filter(|d| !dirs.contains(d)) {
            let _ = watcher.unwatch(dir);
        }

        let mut watched: Vec<PathBuf> = self.roots.iter().filter(|d| dirs.contains(d)).cloned().collect();
        for dir in dirs.into_iter().filter(|d| !self.roots.contains(d)) {
            match watcher.watch(&dir, RecursiveMode::Recursive) {
                Ok(()) => watched.push(dir),
                Err(e) => failed = Some(anyhow::Error::from(e).context(format!("cannot watch {}", dir.display()))),
            }
        }

        self.roots = watched;

        failed.map_or(Ok(()), Err)
    }
}

/// What a change of the watched files needs: a build (a `.phem` file, `installed.json`), a new
/// render with the PHP code of now (a `.php` or a `.twig` file), or the new assets (a file of an
/// asset dir).
#[derive(Clone, Copy, Debug, Default, PartialEq)]
struct Change {
    build: bool,
    installed: bool,
    code: bool,
    assets: bool,
}

impl Change {
    fn merge(&mut self, other: Change) {
        self.build |= other.build;
        self.installed |= other.installed;
        self.code |= other.code;
        self.assets |= other.assets;
    }

    fn any(&self) -> bool {
        self.build || self.code || self.assets
    }
}

/// The dirs that give the kind of a change: the asset dirs, and the dirs whose changes do not
/// count (the output of the build).
#[derive(Default)]
struct Kinds {
    assets: Vec<PathBuf>,
    ignored: Vec<PathBuf>,
}

fn change_of(event: &notify::Result<notify::Event>, kinds: &Kinds) -> Change {
    let mut change = Change::default();
    let Ok(e) = event else {
        return change;
    };

    if e.kind.is_access() {
        return change;
    }

    for path in &e.paths {
        if kinds.ignored.iter().any(|d| path.starts_with(d)) {
            continue;
        }

        let extension = path.extension().and_then(|x| x.to_str());
        if path.file_name().is_some_and(|n| n == "installed.json") {
            change.build = true;
            change.installed = true;
        } else if extension == Some("phem") {
            change.build = true;
        } else if kinds.assets.iter().any(|d| path.starts_with(d)) {
            change.assets = true;
        } else if matches!(extension, Some("php" | "twig")) {
            change.code = true;
        }
    }

    change
}

/// A dir as the watcher can give its paths: with no symbolic link (FSEvents on macOS gives
/// `/private/var`), and as it was given, absolute (inotify on Linux keeps a symbolic link).
fn watcher_paths(dir: &Path) -> Vec<PathBuf> {
    let absolute = std::path::absolute(dir).unwrap_or_else(|_| dir.to_path_buf());
    let mut paths = vec![absolute.clone()];
    if let Ok(real) = std::fs::canonicalize(dir) {
        if real != absolute {
            paths.push(real);
        }
    }

    paths
}

/// The dirs of `--assets` or `--code`, or the default dirs that exist.
fn extra_dirs(given: &[PathBuf], defaults: &[&str]) -> Vec<PathBuf> {
    if !given.is_empty() {
        return given.to_vec();
    }

    defaults.iter().map(PathBuf::from).filter(|d| d.is_dir()).collect()
}

/// Starts the command of `--exec` again (or the first time).
fn restart(exec: Option<&str>, child: &mut Option<Child>) -> Result<()> {
    let Some(cmd) = exec else {
        return Ok(());
    };

    if let Some(mut c) = child.take() {
        let _ = c.kill();
        let _ = c.wait();
    }

    *child = Some(spawn(cmd)?);

    Ok(())
}

/// Starts the command of `--exec` again after a change of the PHP code, only when it runs: with
/// no good build yet, it waits for one. Returns whether it started again.
fn restart_running(exec: Option<&str>, child: &mut Option<Child>) -> Result<bool> {
    if child.is_none() {
        return Ok(false);
    }

    restart(exec, child)?;

    Ok(true)
}

/// Builds, and starts the command again after a successful build.
fn rebuild(args: &BuildArgs, exec: Option<&str>, child: &mut Option<Child>, first: bool) -> Result<Built> {
    let built = match build_counted(args) {
        Ok(built) => built,
        Err(e) => {
            eprintln!("phemc: {e:#}");
            return Ok(Built { ok: false, errors: 1, warnings: 0 });
        }
    };

    if built.ok {
        restart(exec, child)?;
    } else if !first {
        // The first build has no previous build.
        eprintln!("phemc: the previous build keeps running");
    }

    Ok(built)
}

/// Sends a message to the open pages.
fn tell(server: Option<&hot::HotServer>, message: &hot::Message) {
    let Some(server) = server else {
        return;
    };

    match server.broadcast(message) {
        Ok(0) => {}
        Ok(n) => eprintln!("phemc: hot reload sent to {n} tab group(s)"),
        Err(e) => eprintln!("phemc: {e:#}"),
    }
}

fn watch(args: &BuildArgs, exec: Option<&str>, hot: &HotArgs) -> Result<()> {
    let project = Path::new(".");

    // A missing source dir is an error (a typo). A wrong package root is reported, and the watch
    // waits for its fix.
    phemc_sources::roots_or_app(project, &args.src)?;

    // Before the first build: a page of the last run connects again, and gets its message.
    let server = match hot.no_hot {
        true => None,
        false => Some(hot::HotServer::start(&hot.hot, hot.hot_url.as_deref(), &args.out)?),
    };

    let mut child = None;
    let built = rebuild(args, exec, &mut child, true)?;
    tell(server.as_ref(), &hot::Message::Build { ok: built.ok, errors: built.errors, warnings: built.warnings });

    let (tx, rx) = mpsc::channel();
    let mut watcher = notify::recommended_watcher(tx)?;
    let mut watched = Watched { roots: Vec::new(), composer: None, examples_of: args.examples_of.clone() };
    if let Err(e) = watched.update(&mut watcher, project, &args.src) {
        eprintln!("phemc: {e:#}");
    }

    // The asset and the code dirs: only the pages need them.
    let (assets, code) = match server {
        Some(_) => (extra_dirs(&hot.assets, &["assets", "var/tailwind"]), extra_dirs(&hot.code, &["templates"])),
        None => (Vec::new(), Vec::new()),
    };

    for dir in assets.iter().chain(&code) {
        if let Err(e) = notify::Watcher::watch(&mut watcher, dir, notify::RecursiveMode::Recursive) {
            eprintln!("phemc: cannot watch {}: {e}", dir.display());
        }
    }

    let kinds = Kinds { assets: assets.iter().flat_map(|d| watcher_paths(d)).collect(), ignored: watcher_paths(&args.out) };

    if let Some(server) = &server {
        eprintln!("phemc: hot reload at {}", server.url());
    }

    eprintln!("phemc: watching {} source dir(s), {} code dir(s) and {} asset dir(s) for changes", watched.roots.len(), code.len(), assets.len());

    loop {
        let mut change = change_of(&rx.recv()?, &kinds);
        if !change.any() {
            continue;
        }

        // Debounce: editors write files in several steps, and Composer writes several files.
        while let Ok(e) = rx.recv_timeout(Duration::from_millis(150)) {
            change.merge(change_of(&e, &kinds));
        }

        if change.installed {
            eprintln!("phemc: the Composer packages changed");
            if let Err(e) = watched.update(&mut watcher, project, &args.src) {
                eprintln!("phemc: {e:#}");
            }
        }

        // A build renders the code and the assets of now too.
        let message = if change.build {
            eprintln!("phemc: change detected, rebuilding");
            let built = rebuild(args, exec, &mut child, false)?;

            hot::Message::Build { ok: built.ok, errors: built.errors, warnings: built.warnings }
        } else if change.code {
            // The workers of FrankenPHP keep the old code.
            if restart_running(exec, &mut child)? {
                eprintln!("phemc: a PHP or Twig file changed, restarted");
            }

            hot::Message::Code
        } else {
            hot::Message::Assets
        };

        tell(server.as_ref(), &message);
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use phemc_syntax::{Diagnostic, Span};
    use serde_json::json;

    #[test]
    fn position_counts_utf16_units() {
        // `♥` is 3 bytes and 1 UTF-16 unit; `😀` is 4 bytes and 2 UTF-16 units.
        let text = "a\n♥ 😀x";
        let offset = text.find('x').unwrap();

        assert_eq!(position(text, offset), json!({"line": 1, "character": 4}));
        assert_eq!(position(text, 0), json!({"line": 0, "character": 0}));
        assert_eq!(position(text, text.len() + 10), json!({"line": 1, "character": 5}));
        assert_eq!(position("\u{feff}<?phem", 4), json!({"line": 0, "character": 1}));
    }

    #[test]
    fn an_empty_span_gets_the_next_character() {
        assert_eq!(end_of("a♥b", 1, 1), 4);
        assert_eq!(end_of("ab", 0, 2), 2);
        assert_eq!(end_of("ab", 2, 2), 2);
    }

    #[test]
    fn json_lists_the_files_with_diagnostics() {
        let text = "<?phem\nreturn <Foo />;\n".to_string();
        let start = text.find("Foo").unwrap();
        let files = vec![
            FileDiagnostics {
                rel: "Ui/index.phem".into(),
                path: "src/Ui/index.phem".into(),
                package: None,
                text: text.clone(),
                diags: vec![Diagnostic::error("E001", "Unknown component", Span::new(start, start + 3))
                    .with_label("here")
                    .with_help("Import it")],
            },
            FileDiagnostics { rel: "Ui/ok.phem".into(), path: "src/Ui/ok.phem".into(), package: None, text: String::new(), diags: vec![] },
            // The app cannot fix a warning of a package.
            FileDiagnostics {
                rel: "vendor/acme/ui/Badge.phem".into(),
                path: "vendor/acme/ui/components/Badge.phem".into(),
                package: Some("acme/ui".into()),
                text: text.clone(),
                diags: vec![Diagnostic::warning("W002", "No key", Span::new(start, start + 3))],
            },
        ];

        assert_eq!(
            diagnostics_json(&files),
            json!({"files": [{"file": "src/Ui/index.phem", "diagnostics": [{
                "severity": "error",
                "code": "E001",
                "message": "Unknown component",
                "label": "here",
                "help": "Import it",
                "start": {"line": 1, "character": 8},
                "end": {"line": 1, "character": 11},
            }]}]})
        );
    }

    /// A watcher that keeps the watched paths.
    #[derive(Default)]
    struct FakeWatcher {
        paths: Vec<PathBuf>,
    }

    impl notify::Watcher for FakeWatcher {
        fn new<F: notify::EventHandler>(_: F, _: notify::Config) -> notify::Result<Self> {
            Ok(Self::default())
        }

        fn watch(&mut self, path: &Path, _: notify::RecursiveMode) -> notify::Result<()> {
            self.paths.push(path.to_path_buf());
            Ok(())
        }

        fn unwatch(&mut self, path: &Path) -> notify::Result<()> {
            self.paths.retain(|p| p != path);
            Ok(())
        }

        fn kind() -> notify::WatcherKind {
            notify::WatcherKind::NullWatcher
        }
    }

    #[test]
    fn watch_keeps_the_app_and_composer_when_a_package_root_is_wrong() {
        let dir = std::env::temp_dir().join(format!("phemc-cli-watch-{}", std::process::id()));
        let _ = std::fs::remove_dir_all(&dir);
        let write = |file: &str, text: &str| {
            std::fs::create_dir_all(dir.join(file).parent().unwrap()).unwrap();
            std::fs::write(dir.join(file), text).unwrap();
        };

        write("src/Home.phem", "");
        write("vendor/acme/ui/components/Badge.phem", "");
        write("vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#);

        let mut watcher = FakeWatcher::default();
        let mut watched = Watched { roots: Vec::new(), composer: None, examples_of: vec![] };
        watched.update(&mut watcher, &dir, Path::new("src")).unwrap();
        assert_eq!(watcher.paths, [dir.join("vendor/composer"), dir.join("src"), dir.join("vendor/acme/ui/components")]);

        // `composer update` gives a wrong root: the app and Composer stay watched.
        write("vendor/composer/installed.json", r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "missing"}}}]}"#);
        assert!(watched.update(&mut watcher, &dir, Path::new("src")).unwrap_err().to_string().contains("missing"));
        assert!(watcher.paths.contains(&dir.join("vendor/composer")) && watcher.paths.contains(&dir.join("src")));

        // The fix removes the package: its dir is not watched any more, and the other dirs are not
        // watched two times.
        write("vendor/composer/installed.json", r#"{"packages": []}"#);
        watched.update(&mut watcher, &dir, Path::new("src")).unwrap();
        assert_eq!(watcher.paths, [dir.join("vendor/composer"), dir.join("src")]);

        std::fs::remove_dir_all(dir).unwrap();
    }

    /// A project with two kernels: two PSR-4 dirs with `.phem` files. Each one has a `Layout`
    /// component at the same path, and a page that uses it.
    pub(crate) fn two_kernels(name: &str) -> PathBuf {
        let dir = std::env::temp_dir().join(format!("phemc-cli-{name}-{}", std::process::id()));
        let _ = std::fs::remove_dir_all(&dir);
        let write = |file: &str, text: &str| {
            std::fs::create_dir_all(dir.join(file).parent().unwrap()).unwrap();
            std::fs::write(dir.join(file), text).unwrap();
        };

        write("composer.json", r#"{"autoload": {"psr-4": {"Admin\\": "apps/admin/src/", "App\\": "src/", "App\\Ui\\": "src/Ui/"}}}"#);
        for (root, namespace) in [("src", "App"), ("apps/admin/src", "Admin")] {
            write(&format!("{root}/Layout/Layout.phem"), &format!("<?phem\nnamespace {namespace}\\Layout;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Layout() {{ return <main />; }}\n"));
        }

        write("src/Ui/HomePage.phem", "<?phem\nnamespace App\\Ui;\n\nuse App\\Layout\\Layout;\n\nfunction HomePage() { return <Layout />; }\n");
        write("apps/admin/src/Dashboard/DashboardPage.phem", "<?phem\nnamespace Admin\\Dashboard;\n\nuse Admin\\Layout\\Layout;\n\nfunction DashboardPage() { return <Layout />; }\n");

        dir
    }

    /// The codes of the diagnostics of a checked file.
    fn codes(diags: &[FileDiagnostics]) -> Vec<&'static str> {
        diags.iter().flat_map(|f| f.printed()).map(|d| d.code).collect()
    }

    #[test]
    fn a_file_compiles_with_the_psr4_dir_that_has_it() {
        let dir = two_kernels("psr4-check");

        // Each file compiles with the components of its own dir. `src/Ui` is a part of `src`.
        for file in ["apps/admin/src/Dashboard/DashboardPage.phem", "src/Ui/HomePage.phem"] {
            let (path, diags) = check_one(&dir, None, Path::new(file), None).unwrap();
            assert_eq!((path.as_str(), codes(&diags)), (file, vec![]));
        }

        // An absolute path finds its dir too.
        let (_, diags) = check_one(&dir, None, &dir.join("apps/admin/src/Dashboard/DashboardPage.phem"), None).unwrap();
        assert_eq!(codes(&diags), Vec::<&str>::new());

        // `--src` gives the dir: the components of the admin are not in `src`.
        let (_, diags) = check_one(&dir, Some(Path::new("src")), Path::new("apps/admin/src/Dashboard/DashboardPage.phem"), None).unwrap();
        assert_eq!(codes(&diags), ["E010"]);

        // A file in no PSR-4 dir is a new file of `src`.
        let (path, diags) = check_one(&dir, None, Path::new("draft.phem"), Some("<?phem\nnamespace App;\n\nuse App\\Layout\\Layout;\n\nfunction Draft() { return <Layout />; }\n".into())).unwrap();
        assert_eq!((path.as_str(), codes(&diags)), ("draft.phem", vec![]));

        std::fs::remove_dir_all(dir).unwrap();
    }

    #[test]
    fn the_summary_gives_the_packages() {
        assert_eq!(files_summary(3, 0), "3 file(s)");
        assert_eq!(files_summary(42, 2), "42 file(s) (2 package(s))");

        // The examples of a package are not another package.
        let root = |package: Option<&str>| SourceRoot { dir: "x".into(), path: "x".into(), prefix: String::new(), package: package.map(String::from), installed: true, real_dir: None, examples: None, guide: None };
        assert_eq!(packages(&[root(None), root(Some("acme/ui")), root(Some("acme/ui"))]), 1);
    }

    #[test]
    fn a_checked_file_has_a_path_from_the_project_root() {
        let project = Path::new("/app");

        assert_eq!(path_from(project, Path::new("./src/Ui/Home.phem")), "src/Ui/Home.phem");
        assert_eq!(path_from(project, Path::new("/app/src/Ui/Home.phem")), "src/Ui/Home.phem");
        assert_eq!(path_from(project, Path::new("/tmp/draft.phem")), "/tmp/draft.phem");
    }

    #[test]
    fn the_build_removes_the_output_of_a_removed_package() {
        let out = std::env::temp_dir().join(format!("phemc-cli-out-{}", std::process::id()));
        let _ = std::fs::remove_dir_all(&out);
        let args = BuildArgs { src: "src".into(), out: out.clone(), php: "php".into(), no_warmup: true, no_xdebug: true, examples_of: vec![] };
        let home = SourceInput::app("Home.phem", "<?phem\nnamespace App;\nfunction Home() { return <p />; }\n");
        let badge = SourceInput { rel: "vendor/acme/ui/Badge.phem".into(), path: "vendor/acme/ui/components/Badge.phem".into(), package: Some("acme/ui".into()), text: "<?phem\nnamespace Acme\\Ui;\nuse Phem\\Attribute\\Component;\n#[Component]\nfunction Badge() { return <b />; }\n".into() };

        let (project, _) = phemc_codegen::compile(vec![home.clone(), badge]);
        write_output(&args, &project.unwrap()).unwrap();
        assert!(out.join("php/vendor/acme/ui/Badge.php").is_file());
        assert!(out.join("templates/vendor/acme/ui/Badge.0.twig").is_file());

        // `composer remove acme/ui`: the next build has no file of the package.
        let (project, _) = phemc_codegen::compile(vec![home]);
        write_output(&args, &project.unwrap()).unwrap();
        assert!(!out.join("php/vendor/acme/ui/Badge.php").exists());
        assert!(!out.join("templates/vendor/acme/ui/Badge.0.twig").exists());
        assert!(!std::fs::read_to_string(out.join("autoload.php")).unwrap().contains("vendor/acme"));

        std::fs::remove_dir_all(out).unwrap();
    }

    #[test]
    fn a_change_gives_a_build_a_render_or_the_assets() {
        use notify::event::{AccessKind, EventKind, ModifyKind};

        let event = |kind: EventKind, paths: &[&str]| Ok(paths.iter().fold(notify::Event::new(kind), |e, p| e.add_path(PathBuf::from(p))));
        let modify = EventKind::Modify(ModifyKind::Any);
        let kinds = Kinds { assets: vec!["/app/assets".into(), "/app/var/tailwind".into()], ignored: vec!["/app/var/phem".into()] };
        let change = |build, installed, code, assets| Change { build, installed, code, assets };

        assert_eq!(change_of(&event(modify, &["/app/src/Home.phem"]), &kinds), change(true, false, false, false));
        assert_eq!(change_of(&event(modify, &["/app/vendor/composer/installed.json"]), &kinds), change(true, true, false, false));
        assert_eq!(change_of(&event(modify, &["/app/src/Kernel.php"]), &kinds), change(false, false, true, false));
        assert_eq!(change_of(&event(modify, &["/app/templates/base.html.twig"]), &kinds), change(false, false, true, false));
        assert_eq!(change_of(&event(modify, &["/app/assets/styles/app.css"]), &kinds), change(false, false, false, true));
        assert_eq!(change_of(&event(modify, &["/app/var/tailwind/app.built.css"]), &kinds), change(false, false, false, true));
        // A PHP file of an asset dir is an asset (the vendor dir of the import map has none).
        assert_eq!(change_of(&event(modify, &["/app/assets/controllers/x.php"]), &kinds), change(false, false, false, true));
        assert_eq!(change_of(&event(modify, &["/app/src/Home.phem", "/app/assets/app.js"]), &kinds), change(true, false, false, true));

        // The output of the build, another file, a read, an error: nothing.
        assert!(!change_of(&event(modify, &["/app/var/phem/php/Home.php"]), &kinds).any());
        assert!(!change_of(&event(modify, &["/app/src/notes.txt"]), &kinds).any());
        assert!(!change_of(&event(EventKind::Access(AccessKind::Any), &["/app/src/Home.phem"]), &kinds).any());
        assert!(!change_of(&Err(notify::Error::generic("lost")), &kinds).any());

        let mut merged = change(false, false, true, false);
        merged.merge(change(false, false, false, true));
        assert_eq!(merged, change(false, false, true, true));
    }

    #[test]
    fn a_dir_with_a_symbolic_link_matches_the_paths_of_each_watcher() {
        use notify::event::{EventKind, ModifyKind};

        let base = std::env::temp_dir().join(format!("phemc-watch-link-{}", std::process::id()));
        let _ = std::fs::remove_dir_all(&base);
        std::fs::create_dir_all(base.join("shared/styles")).unwrap();
        std::os::unix::fs::symlink(base.join("shared"), base.join("assets")).unwrap();

        let paths = watcher_paths(&base.join("assets"));
        assert!(paths.contains(&base.join("assets")));
        assert!(paths.contains(&std::fs::canonicalize(base.join("shared")).unwrap()));

        let kinds = Kinds { assets: paths, ignored: Vec::new() };
        let event = |path: PathBuf| Ok(notify::Event::new(EventKind::Modify(ModifyKind::Any)).add_path(path));
        assert!(change_of(&event(base.join("assets/styles/app.css")), &kinds).assets, "inotify");
        assert!(change_of(&event(std::fs::canonicalize(base.join("shared")).unwrap().join("styles/app.css")), &kinds).assets, "FSEvents");

        std::fs::remove_dir_all(base).unwrap();
    }

    #[test]
    fn a_change_of_the_code_does_not_start_the_command_before_a_good_build() {
        let mut child = None;

        assert!(!restart_running(Some("true"), &mut child).unwrap());
        assert!(child.is_none());
    }

    #[test]
    fn no_hot_refuses_the_options_of_the_hot_reload() {
        use clap::Parser;

        for option in [["--hot", "127.0.0.1:1"], ["--hot-url", "http://localhost:1"], ["--assets", "web"], ["--code", "lib"]] {
            assert!(Cli::try_parse_from(["phemc", "watch", "src", "--no-hot", option[0], option[1]]).is_err(), "{}", option[0]);
        }

        assert!(Cli::try_parse_from(["phemc", "watch", "src", "--no-hot"]).is_ok());
    }

    #[test]
    fn the_extra_dirs_are_the_given_ones_or_the_defaults_that_exist() {
        assert_eq!(extra_dirs(&["web".into()], &["src"]), [PathBuf::from("web")]);
        assert_eq!(extra_dirs(&[], &["src", "no-such-dir"]), [PathBuf::from("src")]);
    }
}
