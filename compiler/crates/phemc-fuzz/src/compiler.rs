//! Compiles and formats broken files in this process.

use crate::findings::Findings;
use crate::mutate::{Corpus, Rng};
use anyhow::Result;
use phemc_codegen::SourceInput;
use phemc_fmt::{Indent, Options};
use std::cell::{Cell, RefCell};
use std::panic::{catch_unwind, AssertUnwindSafe};
use std::time::{Duration, Instant};

/// A file takes a few milliseconds.
const SLOW: Duration = Duration::from_secs(1);

thread_local! {
    /// Whether the thread tests a file now.
    static TESTING: Cell<bool> = const { Cell::new(false) };
    static PANIC: RefCell<String> = const { RefCell::new(String::new()) };
}

/// Keeps the place and the message of a panic in a test for its finding, and prints nothing.
pub fn record_panics() {
    let default = std::panic::take_hook();

    std::panic::set_hook(Box::new(move |info| {
        if !TESTING.get() {
            return default(info);
        }

        let payload = info.payload();
        let message = payload.downcast_ref::<String>().map(String::as_str).or_else(|| payload.downcast_ref::<&str>().copied());
        let place = info.location().map(|l| format!("{}:{}", l.file(), l.line())).unwrap_or_default();
        // The message can have the text of the file: its start is enough to know the kind.
        let message: String = message.unwrap_or_default().lines().next().unwrap_or_default().chars().take(80).collect();

        PANIC.with_borrow_mut(|panic| *panic = format!("panic at {place}: {message}"));
    }));
}

/// Tests broken files until the end, and returns their number.
pub fn run(worker: usize, corpus: &Corpus, mut rng: Rng, findings: &Findings, end: Instant) -> Result<u64> {
    let running = findings.running(worker);

    // The compiler uses rayon. A pool of one thread keeps the panics of this worker apart from
    // the panics of the other workers, and has the stack size of a thread of phemc.
    let pool = rayon::ThreadPoolBuilder::new().num_threads(1).build()?;

    let count = pool.install(|| -> Result<u64> {
        let mut count = 0;

        while Instant::now() < end {
            let (_, text) = corpus.broken(&mut rng);
            std::fs::write(&running, &text)?;

            check("compile", &text, findings, compile);
            check("format", &text, findings, format);
            count += 1;
        }

        Ok(count)
    })?;

    std::fs::remove_file(running)?;

    Ok(count)
}

fn check(name: &str, text: &str, findings: &Findings, test: fn(&str) -> Result<(), &'static str>) {
    let start = Instant::now();
    TESTING.set(true);
    let result = catch_unwind(AssertUnwindSafe(|| test(text)));
    TESTING.set(false);
    let elapsed = start.elapsed();

    match result {
        Ok(Ok(())) => {}
        Ok(Err(problem)) => findings.add(format!("{name}: {problem}"), text),
        Err(_) => findings.add(format!("{name}: {}", PANIC.with_borrow(String::clone)), text),
    }

    if elapsed > SLOW {
        findings.add(format!("{name}: slower than {} s", SLOW.as_secs()), text);
    }
}

fn compile(text: &str) -> Result<(), &'static str> {
    phemc_codegen::compile(vec![SourceInput::app("Ui/A.phem", text)]);

    Ok(())
}

/// A file that parses also parses after the formatter, and the formatter changes it only once.
fn format(text: &str) -> Result<(), &'static str> {
    let options = Options { indent: Indent::Spaces(4) };
    let Ok(once) = phemc_fmt::format(text, &options) else { return Ok(()) };

    match phemc_fmt::format(&once, &options) {
        Ok(twice) if twice == once => Ok(()),
        Ok(_) => Err("a second run changes the file again"),
        Err(_) => Err("the formatted file does not parse"),
    }
}
