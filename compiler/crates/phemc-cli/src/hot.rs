//! The hot reload stream of `phemc watch`: a small Server-Sent Events server.
//!
//! The browser of each open page connects to it (see `assets/dist/phem_hot.js`). After a build, a
//! change of the PHP code or a change of the assets, the watcher sends a message, and the page
//! renders again with its state. The messages carry no source code, only counts:
//!
//! ```text
//! data: {"type":"build","run":"b41e…","id":4,"ok":true,"errors":0,"warnings":1}
//! ```
//!
//! The server writes its URL to `<out>/hot.json`. Phem reads it in debug mode and puts it in the
//! page (see `Phem\HotReload\HotReloadUrl`). The path of the URL is a random token: only a page
//! of the app knows it.

use anyhow::{Context, Result};
use std::collections::hash_map::RandomState;
use std::hash::{BuildHasher, Hasher};
use std::io::{BufRead, BufReader, Write};
use std::net::{IpAddr, Ipv4Addr, SocketAddr, TcpListener, TcpStream, ToSocketAddrs};
use std::path::{Path, PathBuf};
use std::sync::mpsc::{self, Sender};
use std::sync::{Arc, Mutex};
use std::time::Duration;

/// The file of the URL, in the output dir of the build.
pub const FILE: &str = "hot.json";

/// The time between two pings: a ping finds the clients that left.
const PING: Duration = Duration::from_secs(15);

/// The time that a client has to send its request, and to take a message. Each client has its own
/// writer: a slow client does not hold the others nor the watcher.
const TIMEOUT: Duration = Duration::from_secs(5);

/// The wait of the browser before it connects again (`retry` of the stream), in milliseconds.
const RETRY: u32 = 2000;

/// A message of the stream: `build`, `code` or `assets`.
pub enum Message {
    /// A build ended: `ok` is false when it failed (the previous build keeps running).
    Build { ok: bool, errors: usize, warnings: usize },
    /// A PHP or a Twig file that is not a `.phem` file changed.
    Code,
    /// A file of an asset dir changed (a stylesheet, a JS module).
    Assets,
}

struct Shared {
    /// The writer of each client: a channel to the thread of its connection.
    clients: Vec<Sender<Arc<str>>>,
    id: u64,
}

/// The server. It runs until the process ends.
pub struct HotServer {
    url: String,
    listen: SocketAddr,
    run: String,
    file: PathBuf,
    shared: Arc<Mutex<Shared>>,
}

impl HotServer {
    /// Starts the server on `addr`, and writes `<out>/hot.json`. A port 0 takes the port of the
    /// last run when it is free (from its `hot.json`), and the token of the last run too: the open
    /// pages connect again after a restart of the watcher. `public` is the origin that the browser
    /// connects to, when it is not the address (Docker).
    pub fn start(addr: &str, public: Option<&str>, out: &Path) -> Result<Self> {
        let file = out.join(FILE);
        let wanted: SocketAddr = addr.to_socket_addrs().with_context(|| format!("`{addr}` is not an address (--hot)"))?.next().with_context(|| format!("`{addr}` is not an address (--hot)"))?;
        let last = Last::read(&file);

        let reused = last.as_ref().filter(|_| wanted.port() == 0).and_then(|l| TcpListener::bind(SocketAddr::new(wanted.ip(), l.port)).ok());
        let listener = match reused {
            Some(l) => l,
            None => TcpListener::bind(wanted).with_context(|| format!("cannot listen on {wanted} for the hot reload (--hot)"))?,
        };

        let bound = listener.local_addr()?;
        let token = last.map(|l| l.token).unwrap_or_else(|| random_hex(16));
        let url = format!("{}/{token}", public.map_or_else(|| origin(bound), |p| p.trim_end_matches('/').to_string()));
        let listen = SocketAddr::new(if bound.ip().is_unspecified() { IpAddr::V4(Ipv4Addr::LOCALHOST) } else { bound.ip() }, bound.port());

        let server = Self { url, listen, run: random_hex(8), file, shared: Arc::new(Mutex::new(Shared { clients: Vec::new(), id: 0 })) };
        server.write_file(0)?;

        let shared = Arc::clone(&server.shared);
        let path = format!("/{token}");
        let run = server.run.clone();
        std::thread::spawn(move || accept(listener, &path, &run, &shared));

        let shared = Arc::clone(&server.shared);
        std::thread::spawn(move || loop {
            std::thread::sleep(PING);
            let ping: Arc<str> = Arc::from(": ping\n\n");
            shared.lock().unwrap().clients.retain(|c| c.send(Arc::clone(&ping)).is_ok());
        });

        Ok(server)
    }

    /// The URL of the stream, as the browser connects to it.
    pub fn url(&self) -> &str {
        &self.url
    }

    /// Sends a message to the open pages, and writes its id to `hot.json`. Returns the number of
    /// connections that got it (a tab group: the tabs of a browser share one, see phem_hot.js). It
    /// does not wait for the writes: the thread of each connection writes its messages.
    pub fn broadcast(&self, message: &Message) -> Result<usize> {
        let mut shared = self.shared.lock().unwrap();
        shared.id += 1;

        let data = self.json(message, shared.id);
        let event: Arc<str> = Arc::from(format!("data: {data}\n\n"));
        shared.clients.retain(|c| c.send(Arc::clone(&event)).is_ok());

        let sent = shared.clients.len();
        let id = shared.id;
        drop(shared);

        self.write_file(id)?;

        Ok(sent)
    }

    fn json(&self, message: &Message, id: u64) -> String {
        let value = match message {
            Message::Build { ok, errors, warnings } => serde_json::json!({ "type": "build", "run": self.run, "id": id, "ok": ok, "errors": errors, "warnings": warnings }),
            Message::Code => serde_json::json!({ "type": "code", "run": self.run, "id": id }),
            Message::Assets => serde_json::json!({ "type": "assets", "run": self.run, "id": id }),
        };

        value.to_string()
    }

    /// Writes `hot.json` with a rename: Phem never reads half a file.
    fn write_file(&self, id: u64) -> Result<()> {
        let json = serde_json::json!({ "url": self.url, "listen": self.listen.to_string(), "run": self.run, "id": id });
        if let Some(dir) = self.file.parent() {
            std::fs::create_dir_all(dir)?;
        }

        let tmp = self.file.with_extension(format!("json.{}", std::process::id()));
        std::fs::write(&tmp, format!("{json}\n")).with_context(|| format!("cannot write {}", tmp.display()))?;
        std::fs::rename(&tmp, &self.file).with_context(|| format!("cannot write {}", self.file.display()))?;

        Ok(())
    }
}

/// The port and the token of the last run, from its `hot.json`.
struct Last {
    port: u16,
    token: String,
}

impl Last {
    fn read(file: &Path) -> Option<Self> {
        let json: serde_json::Value = serde_json::from_str(&std::fs::read_to_string(file).ok()?).ok()?;
        let port = json["listen"].as_str()?.parse::<SocketAddr>().ok()?.port();
        let token = json["url"].as_str()?.rsplit('/').next()?.to_string();
        if token.len() != 32 || !token.bytes().all(|b| b.is_ascii_hexdigit()) {
            return None;
        }

        Some(Self { port, token })
    }
}

/// The origin of an address for the browser: `0.0.0.0` and `::` are `localhost`.
fn origin(addr: SocketAddr) -> String {
    match addr.ip() {
        ip if ip.is_unspecified() => format!("http://localhost:{}", addr.port()),
        IpAddr::V6(ip) => format!("http://[{ip}]:{}", addr.port()),
        IpAddr::V4(ip) => format!("http://{ip}:{}", addr.port()),
    }
}

/// Random hex digits, from the random keys of the standard library (no crate).
fn random_hex(bytes: usize) -> String {
    let mut hex = String::new();
    while hex.len() < bytes * 2 {
        let mut hasher = RandomState::new().build_hasher();
        hasher.write_u128(std::time::SystemTime::now().duration_since(std::time::UNIX_EPOCH).map_or(0, |d| d.as_nanos()));
        hex.push_str(&format!("{:016x}", hasher.finish()));
    }

    hex.truncate(bytes * 2);

    hex
}

fn accept(listener: TcpListener, path: &str, run: &str, shared: &Arc<Mutex<Shared>>) {
    for stream in listener.incoming().flatten() {
        let (path, run, shared) = (path.to_string(), run.to_string(), Arc::clone(shared));
        std::thread::spawn(move || {
            let _ = serve(stream, &path, &run, &shared);
        });
    }
}

/// Answers one connection: the stream for the path of the token, a 404 for another path. The
/// thread of a stream then writes its messages until the client leaves.
fn serve(mut stream: TcpStream, path: &str, run: &str, shared: &Arc<Mutex<Shared>>) -> std::io::Result<()> {
    stream.set_read_timeout(Some(TIMEOUT))?;
    stream.set_write_timeout(Some(TIMEOUT))?;

    let mut reader = BufReader::new(stream.try_clone()?);
    let mut line = String::new();
    reader.read_line(&mut line)?;
    let mut parts = line.split_whitespace();
    let (method, target) = (parts.next().unwrap_or(""), parts.next().unwrap_or(""));

    // The headers: none of them changes the answer.
    loop {
        let mut header = String::new();
        if reader.read_line(&mut header)? == 0 || header.trim().is_empty() {
            break;
        }
    }

    if method == "OPTIONS" {
        return stream.write_all(b"HTTP/1.1 204 No Content\r\nAccess-Control-Allow-Origin: *\r\nAccess-Control-Allow-Headers: *\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
    }

    if method != "GET" || target.split('?').next() != Some(path) {
        return stream.write_all(b"HTTP/1.1 404 Not Found\r\nAccess-Control-Allow-Origin: *\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
    }

    // The hello goes under the lock: no message of a build comes before it.
    let (tx, rx) = mpsc::channel::<Arc<str>>();
    {
        let mut shared = shared.lock().unwrap();
        let hello = serde_json::json!({ "type": "hello", "run": run, "id": shared.id });
        stream.write_all(format!("HTTP/1.1 200 OK\r\nContent-Type: text/event-stream\r\nCache-Control: no-store\r\nAccess-Control-Allow-Origin: *\r\nConnection: keep-alive\r\n\r\nretry: {RETRY}\n\ndata: {hello}\n\n").as_bytes())?;
        shared.clients.push(tx);
    }

    // A failed write ends the thread: the next message drops the client.
    for event in rx {
        stream.write_all(event.as_bytes())?;
    }

    Ok(())
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::io::Read;

    fn temp(name: &str) -> PathBuf {
        let dir = std::env::temp_dir().join(format!("phemc-hot-{name}-{}", std::process::id()));
        let _ = std::fs::remove_dir_all(&dir);
        std::fs::create_dir_all(&dir).unwrap();

        dir
    }

    fn file(out: &Path) -> serde_json::Value {
        serde_json::from_str(&std::fs::read_to_string(out.join(FILE)).unwrap()).unwrap()
    }

    /// Connects to the stream of `url` with a path, and returns the connection.
    fn connect(server: &HotServer, path: &str) -> TcpStream {
        let mut stream = TcpStream::connect(server.listen).unwrap();
        stream.set_read_timeout(Some(Duration::from_secs(5))).unwrap();
        write!(stream, "GET {path} HTTP/1.1\r\nHost: localhost\r\nAccept: text/event-stream\r\n\r\n").unwrap();

        stream
    }

    /// Reads from a connection until it has `text`.
    fn read_until(stream: &mut TcpStream, text: &str) -> String {
        let mut got = String::new();
        let mut buf = [0u8; 1024];
        while !got.contains(text) {
            let n = stream.read(&mut buf).unwrap();
            assert!(n > 0, "the connection closed before {text:?}: {got:?}");
            got.push_str(&String::from_utf8_lossy(&buf[..n]));
        }

        got
    }

    fn token(server: &HotServer) -> String {
        server.url().rsplit('/').next().unwrap().to_string()
    }

    #[test]
    fn a_page_gets_the_hello_then_each_message() {
        let out = temp("stream");
        let server = HotServer::start("127.0.0.1:0", None, &out).unwrap();
        let path = format!("/{}", token(&server));

        let mut first = connect(&server, &path);
        let head = read_until(&mut first, "\"hello\"");
        assert!(head.starts_with("HTTP/1.1 200 OK\r\n"));
        assert!(head.contains("Content-Type: text/event-stream\r\n"));
        assert!(head.contains("Cache-Control: no-store\r\n"));
        assert!(head.contains("Access-Control-Allow-Origin: *\r\n"));
        assert!(head.contains("retry: 2000\n\n"));
        assert!(head.contains(&format!(r#"data: {{"id":0,"run":"{}","type":"hello"}}"#, server.run)));

        let mut second = connect(&server, &format!("{path}?t=1"));
        read_until(&mut second, "\"hello\"");

        assert_eq!(server.broadcast(&Message::Build { ok: true, errors: 0, warnings: 1 }).unwrap(), 2);
        for stream in [&mut first, &mut second] {
            assert!(read_until(stream, "\n\n").contains(&format!(r#"data: {{"errors":0,"id":1,"ok":true,"run":"{}","type":"build","warnings":1}}"#, server.run)));
        }

        // The file has the id of the last message: a page that renders now knows it.
        server.broadcast(&Message::Assets).unwrap();
        assert!(read_until(&mut first, "\"assets\"").contains(r#""id":2"#));
        assert_eq!(file(&out)["id"], 2);

        // A page that connects later gets the id of the last message in its hello.
        let mut third = connect(&server, &path);
        assert!(read_until(&mut third, "\"hello\"").contains(r#""id":2"#));

        std::fs::remove_dir_all(out).unwrap();
    }

    #[test]
    fn another_path_gets_a_404() {
        let out = temp("404");
        let server = HotServer::start("127.0.0.1:0", None, &out).unwrap();

        let mut stream = connect(&server, "/0123456789abcdef0123456789abcdef");
        assert!(read_until(&mut stream, "\r\n\r\n").starts_with("HTTP/1.1 404 Not Found\r\n"));
        assert_eq!(server.broadcast(&Message::Code).unwrap(), 0);

        std::fs::remove_dir_all(out).unwrap();
    }

    #[test]
    fn a_page_that_left_is_dropped() {
        let out = temp("left");
        let server = HotServer::start("127.0.0.1:0", None, &out).unwrap();
        let mut stream = connect(&server, &format!("/{}", token(&server)));
        read_until(&mut stream, "\"hello\"");
        drop(stream);

        // The first write after the close can still succeed: the next ones fail.
        let mut sent = usize::MAX;
        for _ in 0..50 {
            sent = server.broadcast(&Message::Code).unwrap();
            if sent == 0 {
                break;
            }

            std::thread::sleep(Duration::from_millis(20));
        }

        assert_eq!(sent, 0);

        std::fs::remove_dir_all(out).unwrap();
    }

    #[test]
    fn the_file_gives_the_url_and_a_restart_keeps_it() {
        let out = temp("file");
        let server = HotServer::start("127.0.0.1:0", None, &out).unwrap();
        let json = file(&out);
        assert_eq!(json["url"], server.url());
        assert_eq!(json["listen"], server.listen.to_string());
        assert_eq!(json["run"], server.run.as_str());
        assert_eq!(json["id"], 0);
        assert!(server.url().starts_with(&format!("http://127.0.0.1:{}/", server.listen.port())));
        assert_eq!(token(&server).len(), 32);

        // A restart: the old port is still taken here, so the new server takes another port, but
        // keeps the token. A new run id tells the pages that the watcher restarted.
        let again = HotServer::start("127.0.0.1:0", None, &out).unwrap();
        assert_eq!(token(&again), token(&server));
        assert_ne!(again.run, server.run);

        // When the port of the last run is free, the restart takes it.
        let port = TcpListener::bind("127.0.0.1:0").unwrap().local_addr().unwrap().port();
        let token = "0123456789abcdef0123456789abcdef";
        std::fs::write(out.join(FILE), format!(r#"{{"url": "http://127.0.0.1:{port}/{token}", "listen": "127.0.0.1:{port}", "run": "x", "id": 7}}"#)).unwrap();
        let third = HotServer::start("127.0.0.1:0", None, &out).unwrap();
        assert_eq!(third.listen.port(), port);
        assert_eq!(third.url(), format!("http://127.0.0.1:{port}/{token}"));

        std::fs::remove_dir_all(out).unwrap();
    }

    #[test]
    fn the_url_of_an_open_address_is_localhost_or_the_public_origin() {
        assert_eq!(origin("0.0.0.0:35729".parse().unwrap()), "http://localhost:35729");
        assert_eq!(origin("[::]:35729".parse().unwrap()), "http://localhost:35729");
        assert_eq!(origin("[::1]:35729".parse().unwrap()), "http://[::1]:35729");
        assert_eq!(origin("127.0.0.1:35729".parse().unwrap()), "http://127.0.0.1:35729");

        let out = temp("public");
        let server = HotServer::start("0.0.0.0:0", Some("http://localhost:35729/"), &out).unwrap();
        assert_eq!(server.url(), format!("http://localhost:35729/{}", token(&server)));
        // Phem connects to the local address to check that the watcher runs.
        assert_eq!(file(&out)["listen"], format!("127.0.0.1:{}", server.listen.port()));

        std::fs::remove_dir_all(out).unwrap();
    }

    #[test]
    fn a_wrong_file_of_a_last_run_is_ignored() {
        let out = temp("wrong");
        std::fs::write(out.join(FILE), r#"{"url": "http://127.0.0.1:1/not-a-token", "listen": "127.0.0.1:1"}"#).unwrap();

        let server = HotServer::start("127.0.0.1:0", None, &out).unwrap();
        assert_ne!(token(&server), "not-a-token");
        assert!(HotServer::start("nowhere", None, &out).is_err());

        std::fs::remove_dir_all(out).unwrap();
    }
}
