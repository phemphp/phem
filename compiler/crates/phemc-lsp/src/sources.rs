//! The source roots of the projects (see `phemc_sources`). The check runs on each change, so the
//! server keeps the roots of a project, and the text of the files of its installed packages: it
//! reads `installed.json`, the real directories of the linked packages, and the package files one
//! time. A Composer change, or a change of a root on disk, reads them again.
//!
//! A project can have more than one source dir of the app (one for each kernel, see
//! `phemc_sources::AppDirs`). Each one is a build of its own, with the packages: a file uses only
//! the components of its dir, as in `phemc build <dir>`.

use phemc_sources::{AppDirs, SourceRoot};
use std::collections::HashMap;
use std::path::{Path, PathBuf};

/// The build of one source dir of the app.
#[derive(Default)]
pub struct Build {
    /// The source dir of the app, then the roots of the packages.
    pub roots: Vec<SourceRoot>,
    /// The lex, the scan and the emit diagnostics of the files of the last check: a change lexes
    /// and emits only the files whose input changed.
    pub checked: phemc_codegen::CheckCache,
}

/// The roots of one project.
#[derive(Default)]
pub struct Roots {
    /// One build for each source dir of the app.
    pub builds: Vec<Build>,
    /// Why the server could not read the packages (a wrong `extra.phem.source`, a broken
    /// `installed.json`). The builds then have only the source dir of the app.
    pub error: Option<String>,
    /// The text of the files of the installed packages, by file (the path in the root dir).
    pub texts: HashMap<PathBuf, String>,
    /// The source dirs of `composer.json`, when the server has no `sourceDir`.
    app: Option<AppDirs>,
}

impl Roots {
    /// The builds of the source dir (`sourceDir`), or of the dirs of `autoload.psr-4` with
    /// `.phem` files. A project with no source dir and no package root has no builds, and no
    /// error: it is not a project of Phem.
    fn load(project: &Path, source_dir: Option<&str>) -> Self {
        let app = source_dir.is_none().then(|| AppDirs::read(project));
        let dirs = app.as_ref().map_or_else(|| source_dir.into_iter().map(PathBuf::from).collect(), |app| app.with_phem(project));

        let mut loaded = Roots { app, ..Default::default() };
        for dir in dirs {
            let Ok((roots, error)) = phemc_sources::roots_or_app(project, &dir) else {
                continue;
            };

            loaded.error = loaded.error.or(error.map(|e| e.to_string()));
            loaded.builds.push(Build { roots, ..Default::default() });
        }

        loaded
    }

    /// The roots of all the builds. Each build has the roots of the packages.
    pub fn all(&self) -> impl Iterator<Item = &SourceRoot> {
        self.builds.iter().flat_map(|b| &b.roots)
    }

    /// The root of the root package (the project is a package), not installed.
    fn own(&self) -> Option<&SourceRoot> {
        self.all().find(|r| r.package.is_some() && !r.installed)
    }
}

/// Whether a root has a file: in its dir, or in the real dir of a linked root.
fn has(root: &SourceRoot, file: &Path) -> bool {
    file.starts_with(&root.dir) || root.real_dir.as_ref().is_some_and(|d| file.starts_with(d))
}

pub struct Sources {
    /// The source directory of the `.phem` files, relative to the project root. With none, the
    /// dirs of `autoload.psr-4` in `composer.json` (see `phemc_sources::AppDirs`).
    source_dir: Option<String>,
    projects: HashMap<PathBuf, Roots>,
}

impl Sources {
    pub fn new(source_dir: Option<String>) -> Self {
        Sources { source_dir, projects: HashMap::new() }
    }

    /// The roots of a project, read on the first use.
    pub fn of(&mut self, project: &Path) -> &mut Roots {
        let source_dir = self.source_dir.as_deref();
        self.projects.entry(project.to_path_buf()).or_insert_with(|| Roots::load(project, source_dir))
    }

    /// The known projects that compile a file. A project that installs the package of the file
    /// (in `vendor/`, or through a link) comes first: then the package does not check itself, and
    /// only the project publishes the diagnostics of the file. Else, the projects with the file
    /// in the source dir of their app, or in their own package root.
    pub fn compiling(&self, file: &Path) -> Vec<PathBuf> {
        let installing: Vec<PathBuf> = self.projects.iter().filter(|(_, p)| p.all().any(|r| r.installed && has(r, file))).map(|(project, _)| project.clone()).collect();
        if !installing.is_empty() {
            return installing;
        }

        self.projects.iter().filter(|(_, p)| p.all().any(|r| has(r, file))).map(|(project, _)| project.clone()).collect()
    }

    /// Whether another known project installs the own root of a package project: then that project
    /// checks the files of the package, and the package does not check itself.
    pub fn installed_elsewhere(&self, project: &Path) -> bool {
        let Some(own) = self.projects.get(project).and_then(Roots::own) else {
            return false;
        };

        self.projects.iter().any(|(other, p)| other != project && p.all().any(|r| r.installed && (has(r, &own.dir) || own.real_dir.as_ref().is_some_and(|d| has(r, d)))))
    }

    /// A `.phem` file changed on disk. The kept text of the file goes away. The roots of a project
    /// are read again when one of its root dirs no longer exists, when they had an error (the fix
    /// can be a new dir), or when no known root has the file and the project can have it (a new
    /// source dir or package root): `candidates`.
    pub fn changed(&mut self, file: &Path, candidates: &[PathBuf]) {
        for p in self.projects.values_mut() {
            for root in p.builds.iter().flat_map(|b| &b.roots).filter(|r| r.installed && has(r, file)) {
                let inner = root.real_dir.as_ref().and_then(|d| file.strip_prefix(d).ok());
                p.texts.remove(&inner.map_or_else(|| file.to_path_buf(), |inner| root.dir.join(inner)));
            }
        }

        self.projects.retain(|_, p| p.error.is_none() && p.all().all(|r| r.dir.is_dir()));

        if self.compiling(file).is_empty() {
            for c in candidates {
                self.projects.remove(c);
            }
        }
    }

    /// The key of a file in the build of a project (`Ui/Counter.phem`, see `SourceInput::rel`) and
    /// its path from the project root (`src/Ui/Counter.phem`, see `SourceInput::path`), or `None`
    /// when no root of the project has the file. The innermost root has the file: the build skips
    /// the dirs of the other roots.
    pub fn key(&mut self, project: &Path, file: &Path) -> Option<(String, String)> {
        let (root, inner) = self
            .of(project)
            .all()
            .filter_map(|root| {
                let inner = file.strip_prefix(&root.dir).ok().or_else(|| root.real_dir.as_ref().and_then(|d| file.strip_prefix(d).ok()))?;

                Some((root, inner))
            })
            .min_by_key(|(_, inner)| inner.components().count())?;

        let inner = inner.to_string_lossy().replace('\\', "/");
        // A root at the project root has an empty path.
        let path = if root.path.is_empty() { inner.clone() } else { format!("{}/{inner}", root.path) };

        Some((format!("{}{inner}", root.prefix), path))
    }

    /// Adds the build of the source dir of `composer.json` that has a file, when no root of the
    /// project has the file: the first `.phem` file of a dir (a dir with no `.phem` file has no
    /// build), before it is on disk.
    pub fn reach(&mut self, project: &Path, file: &Path) {
        let roots = self.of(project);
        if roots.all().any(|r| has(r, file)) {
            return;
        }

        let Some(dir) = roots.app.as_ref().and_then(|app| app.holding(project, file)).map(Path::to_path_buf) else {
            return;
        };

        if let Ok((build, _)) = phemc_sources::roots_or_app(project, &dir) {
            roots.builds.push(Build { roots: build, ..Default::default() });
        }
    }

    /// Forgets the roots: after a Composer change.
    pub fn clear(&mut self) {
        self.projects.clear();
    }
}
