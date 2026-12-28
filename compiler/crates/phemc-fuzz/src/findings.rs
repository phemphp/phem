//! The problems of a run, with one broken file for each kind.

use anyhow::{Context, Result};
use std::collections::BTreeMap;
use std::path::{Path, PathBuf};
use std::sync::Mutex;

/// The files of a run, in the root of the repository.
const DIR: &str = "var/fuzz";

struct Finding {
    count: usize,
    /// The shortest broken file that shows the problem.
    text: String,
}

pub struct Findings {
    dir: PathBuf,
    kinds: Mutex<BTreeMap<String, Finding>>,
}

impl Findings {
    /// Removes the files of the last run.
    pub fn new(root: &Path) -> Result<Self> {
        let dir = root.join(DIR);
        if dir.exists() {
            std::fs::remove_dir_all(&dir).with_context(|| format!("cannot empty {}", dir.display()))?;
        }

        std::fs::create_dir_all(&dir).with_context(|| format!("cannot create {}", dir.display()))?;

        Ok(Self { dir, kinds: Mutex::default() })
    }

    /// The file for the input that a worker tests now. A stack overflow stops the process, and an
    /// endless loop never ends: only this file shows the input then.
    pub fn running(&self, worker: usize) -> PathBuf {
        self.dir.join(format!("running-{worker}.phem"))
    }

    pub fn add(&self, kind: String, text: &str) {
        let mut kinds = self.kinds.lock().unwrap();
        let finding = kinds.entry(kind).or_insert_with(|| Finding { count: 0, text: text.to_string() });
        finding.count += 1;

        if text.len() < finding.text.len() {
            finding.text = text.to_string();
        }
    }

    /// Prints the problems and writes their files. True when the run found some.
    pub fn report(&self) -> Result<bool> {
        let kinds = self.kinds.lock().unwrap();
        println!("{} kinds of problems", kinds.len());

        for (i, (kind, finding)) in kinds.iter().enumerate() {
            let name = format!("problem-{}.phem", i + 1);
            std::fs::write(self.dir.join(&name), &finding.text)?;
            println!("{:6} x {kind}\n         {DIR}/{name}", finding.count);
        }

        Ok(!kinds.is_empty())
    }
}
