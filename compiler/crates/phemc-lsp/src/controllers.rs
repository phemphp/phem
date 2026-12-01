//! The built-in Stimulus controllers of Phem (`assets/dist/phem_*_controller.js`), for the
//! completion and the hover: the names, the parts (the Stimulus targets) and the values. The
//! table has no default values: the docs have them, and the hover links to the docs.
//!
//! A test compares the table with the files of the client, so the table changes with them.

/// The website of the docs: `docs/controllers.md` is `https://phem.dev/controllers`.
const DOCS_URL: &str = "https://phem.dev";

/// A built-in controller.
pub struct Controller {
    /// The identifier in `data-controller`: `phem-dialog`.
    pub name: &'static str,
    /// What the controller does: the words after its name in the first sentence of its docs.
    pub summary: &'static str,
    /// The doc and its heading: `controllers#open-a-modal-dialog`.
    pub doc: &'static str,
    /// The names of the parts: the values of `data-phem-dialog-target`.
    pub targets: &'static [&'static str],
    /// The values: the name in the attribute (`swipe-direction` of
    /// `data-phem-dialog-swipe-direction-value`), and the Stimulus type.
    pub values: &'static [(&'static str, &'static str)],
}

impl Controller {
    /// `data-phem-dialog-target`.
    pub fn target_attribute(&self) -> String {
        format!("data-{}-target", self.name)
    }

    /// `data-phem-dialog-open-value`.
    pub fn value_attribute(&self, value: &str) -> String {
        format!("data-{}-{value}-value", self.name)
    }

    fn link(&self) -> String {
        format!("[{DOCS_URL}/{doc}]({DOCS_URL}/{doc})", doc = self.doc)
    }
}

/// What an attribute of a controller is.
#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum Part {
    /// `data-phem-dialog-target`.
    Target,
    /// `data-phem-dialog-dismiss-value`: the name and the Stimulus type of the value.
    Value(&'static str, &'static str),
}

/// The controllers of `assets/package.json`, in the order of their names, without the `phem`
/// controller of the pages.
pub const CONTROLLERS: &[Controller] = &[
    Controller {
        name: "phem-accordion",
        summary: "shows a list of items that open and close",
        doc: "controllers#open-one-item-of-an-accordion-at-a-time",
        targets: &["item", "header", "trigger", "panel"],
        values: &[("open", "Array"), ("multiple", "Boolean"), ("orientation", "String"), ("loop-focus", "Boolean"), ("roving-focus", "Boolean"), ("hidden-until-found", "Boolean")],
    },
    Controller {
        name: "phem-autofocus",
        summary: "focuses its element when the element connects",
        doc: "controllers#focus-a-field-after-an-event",
        targets: &["focus"],
        values: &[],
    },
    Controller {
        name: "phem-avatar",
        summary: "shows the image of a user when it loads, else a fallback",
        doc: "controllers#show-an-avatar-with-a-fallback",
        targets: &["image", "fallback"],
        values: &[("delay", "Number")],
    },
    Controller {
        name: "phem-button",
        summary: "gives the keyboard of a button to an element that is not a `<button>`",
        doc: "controllers#give-an-element-the-keyboard-of-a-button",
        targets: &[],
        values: &[],
    },
    Controller {
        name: "phem-checkbox-group",
        summary: "gives one state to a group of checkboxes, and adds a parent checkbox that checks and unchecks the items",
        doc: "controllers#select-all-the-rows",
        targets: &["parent", "item"],
        values: &[("value", "Array"), ("all-values", "Array")],
    },
    Controller {
        name: "phem-clipboard",
        summary: "copies text to the clipboard and shows brief feedback",
        doc: "controllers#copy-text-to-the-clipboard",
        targets: &["source", "feedback"],
        values: &[("text", "String"), ("label", "String"), ("duration", "Number")],
    },
    Controller {
        name: "phem-collapsible",
        summary: "shows and hides its panels in place",
        doc: "controllers#show-and-hide-a-section",
        targets: &["trigger", "panel"],
        values: &[("open", "Boolean"), ("hidden-until-found", "Boolean"), ("persist", "String")],
    },
    Controller {
        name: "phem-combobox",
        summary: "adds a list of suggestions to a text field",
        doc: "controllers#suggest-values-while-the-user-types",
        targets: &["input", "inputGroup", "value", "trigger", "clear", "popup", "list", "row", "item", "group", "groupLabel", "empty", "status", "chips", "chip", "chipRemove", "chipTemplate", "highlight"],
        values: &[("auto-highlight", "String"), ("keep-highlight", "Boolean"), ("highlight-item-on-hover", "Boolean"), ("grid", "Boolean"), ("insert-into", "String"), ("multiple", "Boolean"), ("loop-focus", "Boolean"), ("filter", "String"), ("mode", "String"), ("limit", "Number"), ("locale", "String"), ("selection-mode", "String"), ("open-on-input-click", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    Controller {
        name: "phem-confirm",
        summary: "asks the user to confirm before an event goes to the server",
        doc: "controllers#ask-for-confirmation-before-an-event",
        targets: &[],
        values: &[("message", "String"), ("accept", "String"), ("dialog", "String")],
    },
    Controller {
        name: "phem-context-menu",
        summary: "is a `phem-menu` that opens at the point of the pointer, in place of the menu of the browser",
        doc: "controllers#open-a-menu-on-a-right-click",
        targets: &["trigger", "popup", "arrow", "item", "group", "groupLabel", "separator", "viewport", "input", "list", "empty", "clear"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("filter", "Boolean"), ("auto-highlight", "String"), ("open-on-hover", "Boolean"), ("delay", "Number"), ("close-delay", "Number"), ("loop-focus", "Boolean"), ("orientation", "String"), ("highlight-item-on-hover", "Boolean"), ("modal", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    Controller {
        name: "phem-count",
        summary: "shows the number of characters of a text field while the user types",
        doc: "controllers#count-the-characters-of-a-field",
        targets: &["field", "output"],
        values: &[("max", "Number")],
    },
    Controller {
        name: "phem-depends",
        summary: "shows a panel when a field has a value, with no round trip",
        doc: "controllers#show-a-section-from-the-value-of-a-field",
        targets: &["field", "panel"],
        values: &[],
    },
    Controller {
        name: "phem-dialog",
        summary: "opens a native `<dialog>` as a modal",
        doc: "controllers#open-a-modal-dialog",
        targets: &["trigger", "popup", "viewport", "backdrop", "close", "title", "description", "content", "payload", "swipeArea"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("confirm-close", "String"), ("final-focus", "String"), ("dismiss", "Boolean"), ("disable-pointer-dismissal", "Boolean"), ("modal", "String"), ("swipe-direction", "String"), ("snap-points", "Array"), ("snap-point", "String"), ("snap-to-sequential-points", "Boolean"), ("virtual-keyboard", "Boolean")],
    },
    Controller {
        name: "phem-drawer-provider",
        summary: "makes the page smaller while a drawer in it is open",
        doc: "controllers#indent-the-page-behind-a-drawer",
        targets: &["indent", "background"],
        values: &[],
    },
    Controller {
        name: "phem-field",
        summary: "gives a form control a label, a description and errors, with the constraint validation of the browser",
        doc: "controllers#validate-a-field-in-the-browser",
        targets: &["label", "control", "description", "error"],
        values: &[("validation-mode", "String"), ("validation-debounce-time", "Number"), ("disabled", "Boolean")],
    },
    Controller {
        name: "phem-form",
        summary: "validates all the fields of a form before its submit",
        doc: "controllers#validate-a-field-in-the-browser",
        targets: &[],
        values: &[("validation-mode", "String")],
    },
    Controller {
        name: "phem-image-input",
        summary: "shows the images of a file input before the upload, and makes the large images smaller in the browser",
        doc: "controllers#select-images-with-a-preview",
        targets: &["input", "preview"],
        values: &[("max-width", "Number"), ("max-height", "Number"), ("quality", "Number"), ("type", "String")],
    },
    Controller {
        name: "phem-install",
        summary: "shows a button that installs the application, when the browser can install it (`phem.pwa`)",
        doc: "pwa#add-an-install-button",
        targets: &[],
        values: &[],
    },
    Controller {
        name: "phem-menu",
        summary: "shows a list of actions in a popup, with the keyboard of a menu",
        doc: "controllers#build-a-menu-of-actions",
        targets: &["trigger", "popup", "arrow", "item", "group", "groupLabel", "separator", "viewport", "input", "list", "empty", "clear"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("filter", "Boolean"), ("auto-highlight", "String"), ("open-on-hover", "Boolean"), ("delay", "Number"), ("close-delay", "Number"), ("loop-focus", "Boolean"), ("orientation", "String"), ("highlight-item-on-hover", "Boolean"), ("modal", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    Controller {
        name: "phem-menubar",
        summary: "is a bar of menus, as the menu bar of an application",
        doc: "controllers#build-a-menu-bar",
        targets: &[],
        values: &[("orientation", "String"), ("loop-focus", "Boolean"), ("modal", "Boolean"), ("disabled", "Boolean")],
    },
    Controller {
        name: "phem-navigation-menu",
        summary: "shows the links of a site, with a panel of links under some items",
        doc: "controllers#build-a-navigation-menu",
        targets: &["list", "item", "trigger", "icon", "content", "link", "backdrop", "positioner", "popup", "arrow", "viewport"],
        values: &[("value", "String"), ("delay", "Number"), ("close-delay", "Number"), ("orientation", "String"), ("loop-focus", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    Controller {
        name: "phem-number-field",
        summary: "is a text input for a number, with increment and decrement buttons",
        doc: "controllers#edit-a-number-with-steps",
        targets: &["group", "input", "increment", "decrement", "scrubArea", "scrubAreaCursor", "hiddenInput"],
        values: &[("value", "String"), ("min", "Number"), ("max", "Number"), ("step", "Number"), ("small-step", "Number"), ("large-step", "Number"), ("allow-out-of-range", "Boolean"), ("snap-on-step", "Boolean"), ("allow-wheel-scrub", "Boolean"), ("format", "Object"), ("locale", "String"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean"), ("pixel-sensitivity", "Number"), ("direction", "String"), ("teleport-distance", "Number")],
    },
    Controller {
        name: "phem-optimistic",
        summary: "changes the page right away, before the server answers",
        doc: "client-side#update-the-page-before-the-server-answers",
        targets: &[],
        values: &[("class", "String")],
    },
    Controller {
        name: "phem-otp-field",
        summary: "shows a code with one input for each character, or one input for the whole code",
        doc: "controllers#enter-a-one-time-code",
        targets: &["input", "codeInput", "slot", "hiddenInput", "separator"],
        values: &[("value", "String"), ("length", "Number"), ("validation-type", "String"), ("input-mode", "String"), ("mask", "Boolean"), ("auto-submit", "Boolean"), ("autocomplete", "String"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean"), ("normalize", "String")],
    },
    Controller {
        name: "phem-palette",
        summary: "keeps the choice of the user between named palettes",
        doc: "controllers#let-the-user-pick-a-palette",
        targets: &["option"],
        values: &[],
    },
    Controller {
        name: "phem-popover",
        summary: "shows a popup next to its trigger",
        doc: "controllers#show-a-popover",
        targets: &["trigger", "popup", "arrow", "close", "title", "description", "viewport"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("dismiss", "Boolean"), ("open-on-hover", "Boolean"), ("delay", "Number"), ("close-delay", "Number"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    Controller {
        name: "phem-radio-group",
        summary: "makes a group of radio buttons from elements that are not native inputs",
        doc: "controllers#choose-one-option-in-a-radio-group",
        targets: &["radio", "indicator", "input"],
        values: &[("value", "String"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean")],
    },
    Controller {
        name: "phem-reveal",
        summary: "shows and hides the text of a password field",
        doc: "controllers#show-the-text-of-a-password",
        targets: &["field", "trigger"],
        values: &[("revealed", "Boolean")],
    },
    Controller {
        name: "phem-scroll-area",
        summary: "puts custom scrollbars over a native scroll container",
        doc: "controllers#show-custom-scrollbars",
        targets: &["viewport", "content", "scrollbar", "thumb", "corner"],
        values: &[("overflow-edge-threshold", "String")],
    },
    Controller {
        name: "phem-scrollspy",
        summary: "marks the link of the section in view, for a table of contents",
        doc: "controllers#mark-the-section-in-view",
        targets: &["link"],
        values: &[],
    },
    Controller {
        name: "phem-select",
        summary: "is a button that opens a list of options, as a native `<select>` that you can style",
        doc: "controllers#select-a-value-from-a-list",
        targets: &["trigger", "label", "value", "icon", "popup", "list", "item", "itemText", "itemIndicator", "group", "groupLabel", "separator", "scrollUpArrow", "scrollDownArrow", "arrow", "backdrop", "input"],
        values: &[("value", "String"), ("open", "Boolean"), ("multiple", "Boolean"), ("align-item-with-trigger", "Boolean"), ("modal", "Boolean"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean"), ("loop-focus", "Boolean"), ("highlight-item-on-hover", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    Controller {
        name: "phem-slider",
        summary: "moves one thumb, or more thumbs for a range, on a track, with the pointer and the keys",
        doc: "controllers#select-a-value-on-a-slider",
        targets: &["control", "track", "indicator", "thumb", "value", "label"],
        values: &[("value", "String"), ("min", "Number"), ("max", "Number"), ("step", "Number"), ("large-step", "Number"), ("min-steps-between-values", "Number"), ("orientation", "String"), ("disabled", "Boolean"), ("thumb-alignment", "String"), ("thumb-collision-behavior", "String"), ("format", "Object"), ("locale", "String")],
    },
    Controller {
        name: "phem-sortable",
        summary: "moves the items of a list with the pointer (mouse, touch and pen) and with the keyboard",
        doc: "controllers#sort-a-list-with-drag-and-drop",
        targets: &["item", "handle"],
        values: &[("group", "String"), ("list", "String"), ("orientation", "String"), ("picked-up-message", "String"), ("moved-message", "String"), ("dropped-message", "String"), ("cancelled-message", "String")],
    },
    Controller {
        name: "phem-tabs",
        summary: "shows the panel of the selected tab",
        doc: "controllers#switch-between-tabs",
        targets: &["list", "tab", "panel", "indicator"],
        values: &[("active", "String"), ("orientation", "String"), ("activate-on-focus", "Boolean"), ("loop-focus", "Boolean"), ("hidden-until-found", "Boolean")],
    },
    Controller {
        name: "phem-theme",
        summary: "keeps the choice of the user between a light and a dark theme",
        doc: "controllers#switch-between-a-light-and-a-dark-theme",
        targets: &["option"],
        values: &[],
    },
    Controller {
        name: "phem-time",
        summary: "shows the `datetime` of a `<time>` element in the time zone and the language of the browser",
        doc: "controllers#show-a-time-in-the-time-zone-of-the-user",
        targets: &[],
        values: &[("format", "String"), ("date-style", "String"), ("time-style", "String")],
    },
    Controller {
        name: "phem-toast",
        summary: "shows short messages that disappear after a few seconds",
        doc: "controllers#show-toast-messages",
        targets: &["template"],
        values: &[("duration", "Number"), ("limit", "Number"), ("error-message", "String"), ("rate-limited-message", "String"), ("close-label", "String"), ("label", "String"), ("swipe-direction", "String"), ("name", "String"), ("side", "String"), ("side-offset", "Number")],
    },
    Controller {
        name: "phem-toggle",
        summary: "gives a pressed or checked state to a toggle button, a switch or a checkbox",
        doc: "controllers#toggle-a-button-a-switch-or-a-checkbox",
        targets: &["indicator", "input"],
        values: &[("checked", "Boolean"), ("indeterminate", "Boolean"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean"), ("name", "String"), ("value", "String"), ("unchecked-value", "String"), ("form", "String"), ("keep-mounted", "Boolean")],
    },
    Controller {
        name: "phem-toggle-group",
        summary: "gives one state to a group of toggle buttons",
        doc: "controllers#press-one-button-of-a-group",
        targets: &["item"],
        values: &[("value", "Array"), ("multiple", "Boolean"), ("orientation", "String"), ("loop-focus", "Boolean"), ("disabled", "Boolean")],
    },
    Controller {
        name: "phem-toolbar",
        summary: "gives a row of controls one tab stop",
        doc: "controllers#group-controls-in-a-toolbar",
        targets: &["item", "group", "separator"],
        values: &[("orientation", "String"), ("loop-focus", "Boolean"), ("disabled", "Boolean")],
    },
    Controller {
        name: "phem-tooltip",
        summary: "shows a short text next to an element, on hover and on the focus of the keyboard",
        doc: "controllers#show-a-tooltip",
        targets: &["trigger", "popup", "arrow", "viewport"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("delay", "Number"), ("close-delay", "Number"), ("close-on-click", "Boolean"), ("hoverable", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
];

pub fn find(name: &str) -> Option<&'static Controller> {
    CONTROLLERS.iter().find(|c| c.name == name)
}

/// The controller and the part of an attribute: `data-phem-dialog-target`,
/// `data-phem-dialog-dismiss-value`. The name of a controller can start the name of another one
/// (`phem-menu` and `phem-menubar`, `phem-toggle` and `phem-toggle-group`), so each controller
/// reads the attribute.
pub fn attribute(name: &str) -> Option<(&'static Controller, Part)> {
    let rest = name.strip_prefix("data-")?;

    CONTROLLERS.iter().find_map(|controller| {
        let part = rest.strip_prefix(controller.name)?.strip_prefix('-')?;
        if part == "target" {
            return (!controller.targets.is_empty()).then_some((controller, Part::Target));
        }

        let value = part.strip_suffix("-value")?;

        controller.values.iter().find(|(name, _)| *name == value).map(|(name, ty)| (controller, Part::Value(name, ty)))
    })
}

/// The Markdown of the hover of a controller name (no `part`), of a `-target` attribute or one
/// of its parts (`target`), or of a `-value` attribute.
pub fn hover(controller: &Controller, part: Option<&Part>, target: Option<&str>) -> String {
    let name = controller.name;
    let text = match (part, target) {
        (None, _) => format!("`{name}` {}.\n\nEnable it in `assets/controllers.json`.", controller.summary),
        (Some(Part::Target), Some(target)) => format!("```html\n{}=\"{target}\"\n```\n\nPart (target) of `{name}`", controller.target_attribute()),
        (Some(Part::Target), None) => {
            let parts = controller.targets.iter().map(|t| format!("`{t}`")).collect::<Vec<_>>().join(", ");

            format!("```html\n{}\n```\n\nPart (target) of `{name}`: {parts}", controller.target_attribute())
        }
        (Some(Part::Value(value, ty)), _) => format!("```html\n{}\n```\n\n`{value}` value of `{name}` ({ty})", controller.value_attribute(value)),
    };

    format!("{text}\n\n{}", controller.link())
}

#[cfg(test)]
mod tests {
    use super::*;
    use regex::Regex;
    use std::path::{Path, PathBuf};

    /// The root of the repository: the table follows `assets/` and `docs/`.
    fn repository() -> PathBuf {
        Path::new(env!("CARGO_MANIFEST_DIR")).join("../../..")
    }

    fn read(file: &Path) -> String {
        std::fs::read_to_string(file).unwrap_or_else(|e| panic!("{}: {e}", file.display()))
    }

    /// The text of the block that starts at the `{` at `open`, without its braces.
    fn block(src: &str, open: usize) -> &str {
        let mut depth = 0;
        for (i, c) in src[open..].char_indices() {
            match c {
                '{' => depth += 1,
                '}' => {
                    depth -= 1;
                    if depth == 0 {
                        return &src[open + 1..open + i];
                    }
                }
                _ => {}
            }
        }

        panic!("a block with no end");
    }

    /// The entries of an object literal: its text, split at the commas of the top level.
    fn entries(body: &str) -> Vec<String> {
        let mut list = vec![String::new()];
        let mut depth = 0;
        let mut quote = None;
        for c in body.chars() {
            match (quote, c) {
                (Some(q), _) if c == q => quote = None,
                (Some(_), _) => {}
                (None, '"' | '\'') => quote = Some(c),
                (None, '(' | '{' | '[') => depth += 1,
                (None, ')' | '}' | ']') => depth -= 1,
                (None, ',') if depth == 0 => {
                    list.push(String::new());
                    continue;
                }
                _ => {}
            }

            list.last_mut().unwrap().push(c);
        }

        list.into_iter().map(|e| e.trim().to_string()).filter(|e| !e.is_empty()).collect()
    }

    /// `swipeDirection` → `swipe-direction`, as Stimulus names the attribute of a value.
    fn kebab(name: &str) -> String {
        let mut out = String::new();
        for c in name.chars() {
            if c.is_ascii_uppercase() {
                out.push('-');
            }

            out.push(c.to_ascii_lowercase());
        }

        out
    }

    /// The values of the text of a `static values` object: the name (in kebab case) and the type.
    /// `...positionValues(` adds the values of `positionValues()` of `phem_position.js`.
    fn values_of(dist: &Path, file: &Path, body: &str) -> Vec<(String, String)> {
        let plain = Regex::new(r"^(\w+):\s*(String|Boolean|Number|Array|Object)$").unwrap();
        let typed = Regex::new(r"(?s)^(\w+):\s*\{\s*type:\s*(String|Boolean|Number|Array|Object)\b.*\}$").unwrap();

        let mut list = Vec::new();
        for entry in entries(body) {
            if entry.starts_with("...positionValues(") {
                let position = dist.join("phem_position.js");
                let src = read(&position);
                let function = src.find("export function positionValues(").expect("no positionValues()");
                let object = function + src[function..].find("return {").expect("no object in positionValues()") + "return ".len();
                list.extend(values_of(dist, &position, block(&src, object)));
                continue;
            }

            let Some(m) = plain.captures(&entry).or_else(|| typed.captures(&entry)) else {
                panic!("an unknown form in the `static values` of {}: `{entry}`. Update the test `the_table_has_the_controllers_of_the_client` to read it.", file.display());
            };

            list.push((kebab(&m[1]), m[2].to_string()));
        }

        list
    }

    /// The targets and the values of a controller file. A controller that extends another one
    /// adds the statics of its parent, as Stimulus does.
    fn statics(dist: &Path, file: &Path) -> (Vec<String>, Vec<(String, String)>) {
        let src = read(file);
        let class = Regex::new(r"export default class \w* ?extends (\w+)").unwrap().captures(&src).unwrap_or_else(|| panic!("no controller class in {}", file.display()));
        let (mut targets, mut values) = match &class[1] {
            "Controller" => (Vec::new(), Vec::new()),
            parent => {
                let import = Regex::new(&format!(r#"import {parent} from "\./(\w+\.js)""#)).unwrap().captures(&src).unwrap_or_else(|| panic!("no import of {parent} in {}", file.display()));

                statics(dist, &dist.join(&import[1]))
            }
        };

        if let Some(list) = Regex::new(r"static targets = \[([^\]]*)\]").unwrap().captures(&src) {
            for target in Regex::new(r#""(\w+)""#).unwrap().captures_iter(&list[1]) {
                if !targets.contains(&target[1].to_string()) {
                    targets.push(target[1].to_string());
                }
            }
        }

        if let Some(at) = src.find("static values = {") {
            for (name, ty) in values_of(dist, file, block(&src, at + "static values = ".len())) {
                values.retain(|(n, _)| *n != name);
                values.push((name, ty));
            }
        }

        (targets, values)
    }

    #[test]
    fn the_table_has_the_controllers_of_the_client() {
        let assets = repository().join("assets");
        let package: serde_json::Value = serde_json::from_str(&read(&assets.join("package.json"))).unwrap();
        let controllers = package["symfony"]["controllers"].as_object().expect("no `symfony.controllers` in assets/package.json");

        let mut names = Vec::new();
        for (key, controller) in controllers.iter().filter(|(key, _)| *key != "phem") {
            let name = controller["name"].as_str().unwrap();
            let (targets, values) = statics(&assets.join("dist"), &assets.join(controller["main"].as_str().unwrap()));
            let row = find(name).unwrap_or_else(|| panic!("the table has no `{name}` (`{key}` in assets/package.json): add it to CONTROLLERS"));
            assert_eq!(row.targets, targets, "the targets of `{name}`");

            let row_values: Vec<(String, String)> = row.values.iter().map(|(n, t)| (n.to_string(), t.to_string())).collect();
            assert_eq!(row_values, values, "the values of `{name}`");
            names.push(name);
        }

        // In the order of the names, and no other controller.
        names.sort();
        assert_eq!(CONTROLLERS.iter().map(|c| c.name).collect::<Vec<_>>(), names);
        assert_eq!(CONTROLLERS.len(), 41);
    }

    /// The anchor of a heading, as the website makes it: lowercase letters and digits, with `-`
    /// for a space.
    fn anchor(heading: &str) -> String {
        heading.trim().to_lowercase().chars().filter(|c| c.is_alphanumeric() || matches!(c, ' ' | '-' | '_')).map(|c| if c == ' ' { '-' } else { c }).collect()
    }

    #[test]
    fn each_doc_is_a_heading_of_the_docs() {
        for controller in CONTROLLERS {
            let (doc, heading) = controller.doc.split_once('#').unwrap_or_else(|| panic!("`{}` has no heading", controller.doc));
            let text = read(&repository().join("docs").join(format!("{doc}.md")));

            // The section: from its heading to the next heading of the same level, or of a
            // level above.
            let mut section: Option<(usize, String)> = None;
            let mut in_code = false;
            for line in text.lines() {
                in_code ^= line.starts_with("```");
                let level = if in_code { 0 } else { line.bytes().take_while(|c| *c == b'#').count() };
                let is_heading = level > 0 && line[level..].starts_with(' ');
                match &mut section {
                    None if is_heading && anchor(&line[level..]) == heading => section = Some((level, String::new())),
                    Some((start, _)) if is_heading && level <= *start => break,
                    Some((_, body)) => body.push_str(line),
                    None => {}
                }
            }

            let (_, body) = section.unwrap_or_else(|| panic!("docs/{doc}.md has no heading `{heading}` (the doc of `{}`)", controller.name));
            assert!(body.contains(&format!("`{}`", controller.name)), "the section `{}` does not name `{}`", controller.doc, controller.name);
            assert!(!controller.summary.ends_with('.') && !controller.summary.starts_with(char::is_uppercase), "the summary of `{}` follows its name in a sentence", controller.name);
        }
    }

    #[test]
    fn reads_the_attributes() {
        let read = |name: &str| attribute(name).map(|(controller, part)| (controller.name, part));
        assert_eq!(read("data-phem-toggle-group-target"), Some(("phem-toggle-group", Part::Target)));
        assert_eq!(read("data-phem-toggle-target"), Some(("phem-toggle", Part::Target)));
        assert_eq!(read("data-phem-dialog-swipe-direction-value"), Some(("phem-dialog", Part::Value("swipe-direction", "String"))));
        assert_eq!(read("data-phem-dialog-dismiss-value"), Some(("phem-dialog", Part::Value("dismiss", "Boolean"))));
        assert_eq!(read("data-phem-menu-target"), Some(("phem-menu", Part::Target)));
        assert_eq!(read("data-phem-menubar-orientation-value"), Some(("phem-menubar", Part::Value("orientation", "String"))));

        assert_eq!(read("data-phem-dialog-color-value"), None, "an unknown value");
        assert_eq!(read("data-phem-missing-target"), None, "an unknown controller");
        assert_eq!(read("data-phem-confirm-target"), None, "a controller with no part");
        assert_eq!(read("data-phem-dialog"), None);
        assert_eq!(read("phem-dialog-target"), None);
        assert_eq!(read("data-controller"), None);
    }

    #[test]
    fn each_attribute_reads_as_its_controller() {
        for controller in CONTROLLERS {
            if !controller.targets.is_empty() {
                assert_eq!(attribute(&controller.target_attribute()).map(|(c, p)| (c.name, p)), Some((controller.name, Part::Target)));
            }

            for (value, ty) in controller.values {
                let name = controller.value_attribute(value);
                assert_eq!(attribute(&name).map(|(c, p)| (c.name, p)), Some((controller.name, Part::Value(value, ty))), "{name}");
            }
        }
    }

    #[test]
    fn the_hover_has_the_summary_and_the_link_to_the_docs() {
        let dialog = find("phem-dialog").unwrap();
        assert_eq!(
            hover(dialog, None, None),
            "`phem-dialog` opens a native `<dialog>` as a modal.\n\nEnable it in `assets/controllers.json`.\n\n[https://phem.dev/controllers#open-a-modal-dialog](https://phem.dev/controllers#open-a-modal-dialog)"
        );
        assert!(hover(dialog, Some(&Part::Target), Some("popup")).starts_with("```html\ndata-phem-dialog-target=\"popup\"\n```\n\nPart (target) of `phem-dialog`\n\n[https://phem.dev/controllers#open-a-modal-dialog]"));
        assert!(hover(dialog, Some(&Part::Target), None).contains("Part (target) of `phem-dialog`: `trigger`, `popup`, "));
        assert!(hover(dialog, Some(&Part::Value("dismiss", "Boolean")), None).contains("`dismiss` value of `phem-dialog` (Boolean)\n\n[https://phem.dev/controllers#open-a-modal-dialog]"));
        assert!(hover(find("phem-optimistic").unwrap(), None, None).ends_with("(https://phem.dev/client-side#update-the-page-before-the-server-answers)"));
    }
}
