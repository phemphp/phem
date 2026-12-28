//! Opens broken files in the language server, and sends requests at random places.

use crate::findings::Findings;
use crate::mutate::{floor, Corpus, Rng};
use anyhow::{bail, Context, Result};
use serde_json::{json, Value};
use std::io::{BufRead, BufReader, Read, Write};
use std::path::{Path, PathBuf};
use std::process::{Child, ChildStdin, ChildStdout, Command, Stdio};
use std::sync::mpsc::{channel, Receiver, RecvTimeoutError};
use std::time::{Duration, Instant};

const METHODS: &[&str] = &[
    "completion", "hover", "signatureHelp", "definition", "references", "documentHighlight", "codeLens", "documentSymbol", "codeAction",
    "prepareRename", "rename", "linkedEditingRange", "foldingRange", "semanticTokens/full", "formatting",
];

const REQUESTS_PER_FILE: usize = 5;

/// The first request also reads the project.
const TIMEOUT: Duration = Duration::from_secs(20);

/// Sends requests until the end, and returns their number.
pub fn run(root: &Path, corpus: &Corpus, mut rng: Rng, findings: &Findings, end: Instant) -> Result<u64> {
    let mut server = Server::start(root)?;
    let mut count = 0;

    while Instant::now() < end {
        let (path, text) = corpus.broken(&mut rng);
        let uri = format!("file://{}", path.display());

        if let Err(problem) = requests(&mut server, &uri, &text, &mut rng, &mut count) {
            let reason = server.stop();
            findings.add(format!("language server: {problem}{reason}"), &text);
            server = Server::start(root)?;
        }
    }

    server.stop();

    Ok(count)
}

/// Opens a file, sends some requests and closes the file. The error is the problem of the server.
fn requests(server: &mut Server, uri: &str, text: &str, rng: &mut Rng, count: &mut u64) -> Result<(), String> {
    server.notify("textDocument/didOpen", json!({"textDocument": {"uri": uri, "languageId": "phem", "version": 1, "text": text}}));

    for _ in 0..REQUESTS_PER_FILE {
        let method = METHODS[rng.below(METHODS.len())];
        server.request(&format!("textDocument/{method}"), params(method, uri, text, rng))?;
        *count += 1;
    }

    server.notify("textDocument/didClose", json!({"textDocument": {"uri": uri}}));

    Ok(())
}

fn params(method: &str, uri: &str, text: &str, rng: &mut Rng) -> Value {
    let position = position(text, floor(text, rng.below(text.len() + 1)));
    let mut params = json!({"textDocument": {"uri": uri}, "position": position});

    match method {
        "codeAction" => {
            params["range"] = json!({"start": position, "end": position});
            params["context"] = json!({"diagnostics": []});
        }
        "references" => params["context"] = json!({"includeDeclaration": true}),
        "rename" => params["newName"] = json!(["foo", "Foo", "9x", "é"][rng.below(4)]),
        "formatting" => params["options"] = json!({"tabSize": 4, "insertSpaces": true}),
        _ => {}
    }

    params
}

/// The line and the UTF-16 column of an offset.
fn position(text: &str, offset: usize) -> Value {
    let before = &text[..offset];
    let line = before.rfind('\n').map_or(0, |i| i + 1);

    json!({"line": before.matches('\n').count(), "character": before[line..].encode_utf16().count()})
}

/// The process of the language server.
struct Server {
    process: Child,
    input: ChildStdin,
    /// The answers, without the notifications.
    answers: Receiver<Value>,
    id: u64,
}

impl Server {
    fn start(root: &Path) -> Result<Self> {
        let binary = binary()?;
        let mut process = Command::new(&binary)
            .current_dir(root)
            .stdin(Stdio::piped())
            .stdout(Stdio::piped())
            .stderr(Stdio::piped())
            .spawn()
            .with_context(|| format!("cannot start {}", binary.display()))?;
        let input = process.stdin.take().context("the input of the language server")?;
        let output = process.stdout.take().context("the output of the language server")?;

        // The thread ends when the process closes its output.
        let (sender, answers) = channel();
        std::thread::spawn(move || {
            let mut output = BufReader::new(output);

            while let Some(message) = read(&mut output) {
                if message.get("method").is_none() && sender.send(message).is_err() {
                    return;
                }
            }
        });

        let mut server = Self { process, input, answers, id: 0 };
        let params = json!({"processId": null, "rootUri": format!("file://{}", root.display()), "capabilities": {}});

        if let Err(problem) = server.request("initialize", params) {
            bail!("the language server does not start: {problem}{}", server.stop());
        }

        server.notify("initialized", json!({}));

        Ok(server)
    }

    fn notify(&mut self, method: &str, params: Value) {
        self.send(json!({"jsonrpc": "2.0", "method": method, "params": params}));
    }

    /// Waits for the answer. An answer with an error is correct: the server refuses the request.
    fn request(&mut self, method: &str, params: Value) -> Result<(), String> {
        self.id += 1;
        self.send(json!({"jsonrpc": "2.0", "id": self.id, "method": method, "params": params}));

        match self.answers.recv_timeout(TIMEOUT) {
            Ok(answer) if answer["id"] == self.id => Ok(()),
            Ok(_) => Err(format!("{method} got the answer of another request")),
            Err(RecvTimeoutError::Timeout) => Err(format!("{method} got no answer in {} s", TIMEOUT.as_secs())),
            Err(RecvTimeoutError::Disconnected) => Err(format!("stopped at {method}")),
        }
    }

    /// A write fails when the process stopped: the next request gives the problem.
    fn send(&mut self, message: Value) {
        let body = message.to_string();
        let _ = write!(self.input, "Content-Length: {}\r\n\r\n{body}", body.len()).and_then(|()| self.input.flush());
    }

    /// Stops the process, and returns the reason that it printed.
    fn stop(mut self) -> String {
        let _ = self.process.kill();
        let _ = self.process.wait();

        let mut errors = String::new();
        if let Some(mut output) = self.process.stderr.take() {
            let _ = output.read_to_string(&mut errors);
        }

        let reason = errors.lines().find(|line| line.contains("panicked") || line.contains("overflow"));

        reason.map(|line| format!(" ({line})")).unwrap_or_default()
    }
}

/// `make fuzz` builds the language server next to this binary.
fn binary() -> Result<PathBuf> {
    let binary = std::env::current_exe()?.with_file_name(format!("phem-lsp{}", std::env::consts::EXE_SUFFIX));
    if !binary.exists() {
        bail!("{} does not exist: build phemc-lsp with the same profile", binary.display());
    }

    Ok(binary)
}

/// The next message, or `None` at the end of the output.
fn read(output: &mut BufReader<ChildStdout>) -> Option<Value> {
    let mut length = 0;

    loop {
        let mut line = String::new();
        if output.read_line(&mut line).ok()? == 0 {
            return None;
        }

        if line.trim_end().is_empty() {
            break;
        }

        if let Some(value) = line.strip_prefix("Content-Length:") {
            length = value.trim().parse().ok()?;
        }
    }

    let mut body = vec![0; length];
    output.read_exact(&mut body).ok()?;

    serde_json::from_slice(&body).ok()
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn a_position_counts_utf16_units() {
        assert_eq!(position("a\n😀b", 6), json!({"line": 1, "character": 2}));
    }
}
