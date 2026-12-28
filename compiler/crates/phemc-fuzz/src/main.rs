//! `phemc-fuzz` (`make fuzz`): breaks the `.phem` files of the repository at random places, and
//! gives them to the compiler, the formatter and the language server. A broken file must give
//! diagnostics: never a panic, a stack overflow or an endless loop.

mod compiler;
mod findings;
mod mutate;
mod server;

use anyhow::{ensure, Context, Result};
use clap::Parser;
use findings::Findings;
use mutate::{Corpus, Rng};
use std::path::{Path, PathBuf};
use std::process::ExitCode;
use std::time::{Duration, Instant, SystemTime, UNIX_EPOCH};

/// Tests the compiler, the formatter and the language server with broken .phem files.
#[derive(Parser)]
struct Args {
    /// The time of the run in seconds.
    #[arg(long, default_value_t = 60)]
    seconds: u64,
    /// The seed of the random changes: the same seed makes the same broken files in the same order.
    #[arg(long)]
    seed: Option<u64>,
    /// The threads that compile and format. The language server has one more thread.
    #[arg(long)]
    threads: Option<usize>,
    /// The root of the repository.
    #[arg(long, default_value = ".")]
    root: PathBuf,
}

/// The directories with no source of the repository.
const SKIPPED: &[&str] = &["node_modules", "target", "var", ".git"];

/// A longer file makes the run slow, and has no other syntax.
const MAX_BYTES: usize = 60_000;

fn main() -> Result<ExitCode> {
    let args = Args::parse();
    let root = args.root.canonicalize().context("the root of the repository")?;
    let corpus = Corpus::new(sources(&root)?);
    ensure!(!corpus.files.is_empty(), "no .phem file in {}", root.display());

    let seed = match args.seed {
        Some(seed) => seed,
        None => SystemTime::now().duration_since(UNIX_EPOCH)?.as_secs(),
    };
    let threads = match args.threads {
        Some(threads) => threads.max(1),
        None => std::thread::available_parallelism()?.get(),
    };
    println!("{} files, {} s, {threads} threads, --seed={seed}", corpus.files.len(), args.seconds);

    let findings = Findings::new(&root)?;
    let end = Instant::now() + Duration::from_secs(args.seconds);
    compiler::record_panics();

    let (compiled, requests) = std::thread::scope(|scope| {
        let workers: Vec<_> = (0..threads)
            .map(|worker| {
                let (corpus, findings) = (&corpus, &findings);
                scope.spawn(move || compiler::run(worker, corpus, Rng::new(seed, worker + 1), findings, end))
            })
            .collect();
        // The numbers of the language server do not depend on the number of threads.
        let requests = server::run(&root, &corpus, Rng::new(seed, 0), &findings, end);
        let compiled: Result<u64> = workers.into_iter().map(|w| w.join().expect("a worker does not panic")).sum();

        (compiled, requests)
    });

    println!("{} broken files compiled and formatted, {} requests to the language server", compiled?, requests?);

    Ok(if findings.report()? { ExitCode::FAILURE } else { ExitCode::SUCCESS })
}

/// The `.phem` files of the repository, in the same order on each machine.
fn sources(root: &Path) -> Result<Vec<(PathBuf, String)>> {
    let entries = walkdir::WalkDir::new(root)
        .sort_by_file_name()
        .into_iter()
        .filter_entry(|e| !SKIPPED.iter().any(|name| e.file_name() == *name));
    let mut files = Vec::new();

    for entry in entries {
        let path = entry?.into_path();
        if path.extension().is_none_or(|e| e != "phem") || !path.is_file() {
            continue;
        }

        // A fixture that is not UTF-8 has its own test.
        let Ok(text) = std::fs::read_to_string(&path) else { continue };

        if text.len() < MAX_BYTES {
            files.push((path, text));
        }
    }

    Ok(files)
}
