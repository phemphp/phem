//! The Stimulus controllers of a project, as StimulusBundle finds them: the files of
//! `assets/controllers/` (`*_controller.js`, `*-controller.ts`), and the controllers of the
//! packages that `assets/controllers.json` enables. The controllers of `@phem/phem` are the
//! built-in controllers (see `controllers.rs`).
//!
//! The list is read when a request needs it, and it is kept until the server tells it that a file
//! changed (see `changed()`).

use crate::complete::rel;
use crate::controllers::{self, Controller, Controllers, Member};
use crate::resolve::Location;
use crate::stimulus;
use std::cell::RefCell;
use std::path::{Component, Path, PathBuf};
use std::rc::Rc;

/// The package of the built-in controllers.
const PHEM_PACKAGE: &str = "@phem/phem";

/// The suffixes of a controller file, as StimulusBundle reads them.
const SUFFIXES: [&str; 4] = ["_controller.js", "-controller.js", "_controller.ts", "-controller.ts"];

/// A limit for the files of `assets/controllers/`, and for the depth of the parents.
const MAX_FILES: usize = 1000;
const MAX_PARENTS: usize = 8;

#[derive(Default)]
pub struct AppControllers {
    root: PathBuf,
    vendor: PathBuf,
    cache: RefCell<Option<Rc<Controllers>>>,
}

impl AppControllers {
    pub fn new(root: &Path, vendor: &Path) -> Self {
        AppControllers { root: root.to_path_buf(), vendor: vendor.to_path_buf(), cache: RefCell::default() }
    }

    /// Whether a changed file can change the controllers: a file of `assets/controllers/`, or
    /// `assets/controllers.json`.
    pub fn watches(&self, file: &Path) -> bool {
        let assets = self.root.join("assets");

        file.starts_with(assets.join("controllers")) || file == assets.join("controllers.json")
    }

    /// A file changed: the next request reads the controllers again.
    pub fn changed(&self) {
        self.cache.borrow_mut().take();
    }

    /// The built-in controllers, then the controllers of the app and of its packages. A name that
    /// is in the list already does not count again.
    pub fn controllers(&self) -> Rc<Controllers> {
        if let Some(list) = self.cache.borrow().as_ref() {
            return list.clone();
        }

        let mut list = controllers::built_in().to_vec();
        for controller in self.app().into_iter().chain(self.packages()) {
            if !list.iter().any(|c| c.name == controller.name) {
                list.push(controller);
            }
        }

        let list = Rc::new(Controllers::new(list));
        *self.cache.borrow_mut() = Some(list.clone());

        list
    }

    /// The controllers of `assets/controllers/`, in the order of their names.
    fn app(&self) -> Vec<Controller> {
        let dir = self.root.join("assets/controllers");

        let mut files = Vec::new();
        for entry in walkdir::WalkDir::new(&dir).follow_links(true).into_iter().filter_map(Result::ok).take(MAX_FILES) {
            let Ok(inner) = entry.path().strip_prefix(&dir) else { continue };
            let Some(name) = app_name(inner) else { continue };

            files.push((name, entry.path().to_path_buf()));
        }

        files.sort();

        files.into_iter().filter_map(|(name, file)| self.read(name, &file, "controller of the app", "is a controller of the app.")).collect()
    }

    /// The controllers of the packages that `assets/controllers.json` enables, as
    /// `ControllersMapGenerator` of StimulusBundle names them.
    fn packages(&self) -> Vec<Controller> {
        let Some(config) = json(&self.root.join("assets/controllers.json")) else { return vec![] };
        let Some(packages) = config.get("controllers").and_then(|c| c.as_object()) else { return vec![] };

        let mut list = Vec::new();
        for (package, local) in packages.iter().filter(|(package, _)| *package != PHEM_PACKAGE) {
            let Some(local) = local.as_object() else { continue };
            let Some((dir, metadata)) = self.package_json(package) else { continue };

            for (key, local) in local.iter().filter(|(_, c)| c.get("enabled").and_then(|e| e.as_bool()) == Some(true)) {
                let Some(config) = metadata.pointer(&format!("/symfony/controllers/{key}")) else { continue };
                let Some(main) = config.get("main").and_then(|m| m.as_str()) else { continue };

                let given = local.get("name").or_else(|| config.get("name")).and_then(|n| n.as_str());
                let name = match given {
                    Some(name) => name.replace('/', "--"),
                    None => format!("{}/{key}", package.trim_start_matches('@')).replace('_', "-").replace('/', "--"),
                };

                let about = format!("is a controller of the package `{package}`.");
                list.extend(self.read(name, &dir.join(main), &format!("controller of {package}"), &about));
            }
        }

        list
    }

    /// The directory and the `package.json` of a package: `@symfony/ux-chartjs` is
    /// `vendor/symfony/ux-chartjs/assets/package.json`, as `UxPackageReader` reads it.
    fn package_json(&self, package: &str) -> Option<(PathBuf, serde_json::Value)> {
        let dir = self.vendor.join(package.strip_prefix('@')?);

        ["assets", "Resources/assets"].iter().find_map(|assets| {
            let dir = dir.join(assets);

            Some((dir.clone(), json(&dir.join("package.json"))?))
        })
    }

    /// The controller of a file, with the parts and the values of its parents.
    fn read(&self, name: String, file: &Path, detail: &str, about: &str) -> Option<Controller> {
        let src = std::fs::read_to_string(file).ok()?;
        let statics = stimulus::read(&src);

        let mut about = about.to_string();
        if !statics.doc.is_empty() {
            about = format!("{about}\n\n{}", statics.doc);
        }

        let mut controller = Controller {
            name,
            detail: detail.to_string(),
            about,
            link: format!("Defined in `{}`", rel(&self.root, file)),
            targets: vec![],
            values: vec![],
            location: Some(Location { file: file.to_path_buf(), offset: statics.class.unwrap_or(0) }),
        };

        self.add_statics(&mut controller, file, statics, 0);

        Some(controller)
    }

    /// Adds the parts and the values of a file and of its parents. The parent comes first, and a
    /// value of the child replaces the value of the parent, as Stimulus does.
    fn add_statics(&self, controller: &mut Controller, file: &Path, statics: stimulus::Statics, depth: usize) {
        if let Some(parent) = statics.parent.as_deref().and_then(built_in) {
            controller.targets.extend(parent.targets.iter().cloned());
            controller.values.extend(parent.values.iter().cloned());
        } else if let Some(parent) = statics.parent.as_deref().filter(|_| depth < MAX_PARENTS).and_then(|import| self.module(file, import)) {
            if let Ok(src) = std::fs::read_to_string(&parent) {
                self.add_statics(controller, &parent, stimulus::read(&src), depth + 1);
            }
        }

        let location = |offset| Some(Location { file: file.to_path_buf(), offset });
        for (name, offset) in statics.targets {
            if controller.target(&name).is_none() {
                controller.targets.push(Member { name, ty: String::new(), location: location(offset) });
            }
        }

        for (name, ty, offset) in statics.values {
            controller.values.retain(|v| v.name != name);
            controller.values.push(Member { name, ty, location: location(offset) });
        }
    }

    /// The file of an import: a path relative to the file (`./menu_controller.js`), or a module of a
    /// package (`@acme/charts/dist/chart_controller.js` is in
    /// `vendor/acme/charts/assets/dist/`). The extension can be missing.
    fn module(&self, file: &Path, import: &str) -> Option<PathBuf> {
        let base = if import.starts_with('.') {
            file.parent()?.join(import)
        } else {
            let mut parts = import.strip_prefix('@')?.splitn(3, '/');
            let (scope, package, rest) = (parts.next()?, parts.next()?, parts.next()?);

            self.vendor.join(scope).join(package).join("assets").join(rest)
        };

        let base = normalize(&base);

        [base.clone(), base.with_extension("js"), base.with_extension("ts")].into_iter().find(|f| f.is_file())
    }
}

/// The built-in controller of an import: `@phem/phem/dist/phem_menu_controller.js` is `phem-menu`.
/// Its file is minified, so the table of the built-in controllers has its parts and its values.
fn built_in(import: &str) -> Option<&'static Controller> {
    let file = import.strip_prefix(PHEM_PACKAGE)?.strip_prefix("/dist/")?;
    let name = file.strip_suffix(".js").unwrap_or(file).strip_suffix("_controller")?.replace('_', "-");

    controllers::built_in().iter().find(|c| c.name == name)
}

/// The name of a controller file of `assets/controllers/`: `admin/user_card_controller.js` is
/// `admin--user-card`. `None` for another file.
fn app_name(inner: &Path) -> Option<String> {
    let path = inner.to_str()?.replace('\\', "/");
    let stem = SUFFIXES.iter().find_map(|suffix| path.strip_suffix(suffix))?;

    (!stem.is_empty() && !stem.ends_with('/')).then(|| stem.replace('_', "-").replace('/', "--"))
}

/// The path without its `.` and `..` parts: `controllers/admin/../hello.js` is
/// `controllers/hello.js`.
fn normalize(path: &Path) -> PathBuf {
    let mut out = PathBuf::new();
    for part in path.components() {
        match part {
            Component::CurDir => {}
            Component::ParentDir => {
                out.pop();
            }
            _ => out.push(part),
        }
    }

    out
}

fn json(file: &Path) -> Option<serde_json::Value> {
    serde_json::from_str(&std::fs::read_to_string(file).ok()?).ok()
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::tests::temp_dir;

    #[test]
    fn names_a_file_as_stimulus_bundle() {
        assert_eq!(app_name(Path::new("clipboard_controller.js")).as_deref(), Some("clipboard"));
        assert_eq!(app_name(Path::new("user_card-controller.ts")).as_deref(), Some("user-card"));
        assert_eq!(app_name(Path::new("admin/user_controller.js")).as_deref(), Some("admin--user"));
        assert_eq!(app_name(Path::new("helpers.js")), None);
        assert_eq!(app_name(Path::new("_controller.js")), None);
        assert_eq!(app_name(Path::new("admin/_controller.js")), None);
    }

    fn write(root: &Path, files: &[(&str, &str)]) {
        for (name, content) in files {
            let path = root.join(name);
            std::fs::create_dir_all(path.parent().unwrap()).unwrap();
            std::fs::write(path, content).unwrap();
        }
    }

    #[test]
    fn reads_the_controllers_of_the_app_and_of_the_packages() {
        let root = temp_dir();
        write(
            &root,
            &[
                ("assets/controllers/hello_controller.js", "/** Says hello. */\nexport default class extends Controller {\n  static targets = ['name', 'output'];\n  static values = { greeting: String };\n}\n"),
                ("assets/controllers/admin/loud_controller.ts", "import Hello from '../hello_controller';\nexport default class extends Hello {\n  static targets = ['output', 'volume'];\n  static values = { greeting: Number };\n}\n"),
                ("assets/controllers/helpers.js", "export function help() {}\n"),
                (
                    "assets/controllers.json",
                    r#"{"controllers": {"@phem/phem": {"dialog": {"enabled": true}}, "@acme/charts": {"chart": {"enabled": true}, "line_chart": {"enabled": true}, "off": {"enabled": false}, "renamed": {"enabled": true, "name": "acme/pie"}}, "@acme/missing": {"x": {"enabled": true}}}}"#,
                ),
                ("vendor/acme/charts/assets/package.json", r#"{"symfony": {"controllers": {"chart": {"main": "dist/chart.js"}, "line_chart": {"main": "dist/chart.js", "name": "acme-line"}, "off": {"main": "dist/chart.js"}, "renamed": {"main": "dist/chart.js"}}}}"#),
                ("vendor/acme/charts/assets/dist/chart.js", "class default_1 extends Controller {}\ndefault_1.targets = ['canvas'];\ndefault_1.values = { view: Object };\n"),
            ],
        );

        let list = AppControllers::new(&root, &root.join("vendor")).controllers();
        let app: Vec<&str> = list.iter().skip(controllers::built_in().len()).map(|c| c.name.as_str()).collect();
        assert_eq!(app, ["admin--loud", "hello", "acme--charts--chart", "acme-line", "acme--pie"]);

        let hello = list.find("hello").unwrap();
        let file = root.join("assets/controllers/hello_controller.js");
        assert_eq!((hello.detail.as_str(), hello.about.as_str(), hello.link.as_str()), ("controller of the app", "is a controller of the app.\n\nSays hello.", "Defined in `assets/controllers/hello_controller.js`"));
        let src = std::fs::read_to_string(&file).unwrap();
        assert_eq!(hello.location, Some(Location { file: file.clone(), offset: src.find("export").unwrap() }));
        assert_eq!(hello.targets[1].location, Some(Location { file, offset: src.find("output").unwrap() }));

        // The parent comes first, and a value of the child replaces the value of the parent.
        let loud = list.find("admin--loud").unwrap();
        assert_eq!(loud.targets.iter().map(|t| t.name.as_str()).collect::<Vec<_>>(), ["name", "output", "volume"]);
        assert_eq!(loud.values.iter().map(|v| (v.name.as_str(), v.ty.as_str())).collect::<Vec<_>>(), [("greeting", "Number")]);
        assert_eq!(loud.targets[0].location.as_ref().unwrap().file, root.join("assets/controllers/hello_controller.js"));

        let chart = list.find("acme--charts--chart").unwrap();
        assert_eq!((chart.detail.as_str(), chart.about.as_str()), ("controller of @acme/charts", "is a controller of the package `@acme/charts`."));
        assert_eq!((chart.targets[0].name.as_str(), chart.values[0].ty.as_str()), ("canvas", "Object"));
        assert_eq!(chart.location.as_ref().unwrap().offset, 0);

        // The list stays until a change.
        let watcher = AppControllers::new(&root, &root.join("vendor"));
        let first = watcher.controllers();
        std::fs::remove_file(root.join("assets/controllers/hello_controller.js")).unwrap();
        assert!(Rc::ptr_eq(&first, &watcher.controllers()));
        assert!(watcher.watches(&root.join("assets/controllers/hello_controller.js")) && watcher.watches(&root.join("assets/controllers.json")));
        assert!(!watcher.watches(&root.join("assets/app.js")));

        watcher.changed();
        assert!(watcher.controllers().find("hello").is_none());
        assert!(watcher.controllers().find("admin--loud").unwrap().targets.iter().all(|t| t.name != "name"), "a missing parent adds nothing");
    }

    #[test]
    fn a_controller_can_extend_a_built_in_controller() {
        let root = temp_dir();
        write(&root, &[("assets/controllers/menu_controller.js", "import Menu from '@phem/phem/dist/phem_context_menu_controller.js';\nexport default class extends Menu {\n  static targets = ['hint'];\n  static values = { modal: String };\n}\n")]);

        let list = AppControllers::new(&root, &root.join("vendor")).controllers();
        let (menu, parent) = (list.find("menu").unwrap(), list.find("phem-context-menu").unwrap());
        assert_eq!(menu.targets.iter().map(|t| t.name.as_str()).collect::<Vec<_>>(), parent.targets.iter().map(|t| t.name.as_str()).chain(["hint"]).collect::<Vec<_>>());
        assert!(menu.values.iter().any(|v| v.name == "side") && parent.values.iter().any(|v| v.name == "side"), "a value of the parent");
        assert_eq!(menu.values.iter().filter(|v| v.name == "modal").map(|v| v.ty.as_str()).collect::<Vec<_>>(), ["String"]);
    }

    #[test]
    fn a_project_with_no_assets_has_the_built_in_controllers() {
        let root = temp_dir();
        assert_eq!(AppControllers::new(&root, &root.join("vendor")).controllers().iter().count(), controllers::built_in().len());
    }
}
