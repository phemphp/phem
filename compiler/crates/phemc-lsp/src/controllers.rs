//! The Stimulus controllers that the completion and the hover know: the built-in controllers of
//! Phem (`assets/src/phem_*_controller.js`), and the controllers of the app and of its packages
//! (see `app_controllers.rs`). Each one has its name, its parts (the Stimulus targets) and its
//! values.
//!
//! The table of the built-in controllers has no default values: the docs have them, and the
//! hover links to the docs. A test compares the table with the files of the client, so the table
//! changes with them.

use crate::resolve::Location;
use std::sync::LazyLock;

/// The website of the docs: `docs/controllers.md` is `https://phem.dev/controllers`.
const DOCS_URL: &str = "https://phem.dev";

/// A row of the table of the built-in controllers.
pub struct BuiltIn {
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

impl BuiltIn {
    fn controller(&self) -> Controller {
        let member = |name: &str, ty: &str| Member { name: name.to_string(), ty: ty.to_string(), location: None };

        Controller {
            name: self.name.to_string(),
            detail: self.summary.to_string(),
            about: format!("{}.\n\nEnable it in `assets/controllers.json`.", self.summary),
            link: format!("[{DOCS_URL}/{doc}]({DOCS_URL}/{doc})", doc = self.doc),
            targets: self.targets.iter().map(|t| member(t, "")).collect(),
            values: self.values.iter().map(|(n, t)| member(n, t)).collect(),
            location: None,
        }
    }
}

/// A Stimulus controller: a built-in controller, or a controller of the app or of a package.
#[derive(Clone, Debug, PartialEq)]
pub struct Controller {
    /// The identifier in `data-controller`: `phem-dialog`.
    pub name: String,
    /// The detail of the completion item: `opens a native `<dialog>` as a modal`.
    pub detail: String,
    /// The Markdown after the name in the hover of the name: `opens a native ... modal.`
    pub about: String,
    /// The Markdown at the end of each hover: the link to the docs, or the file.
    pub link: String,
    /// The parts: the values of `data-phem-dialog-target`. A part has no type.
    pub targets: Vec<Member>,
    /// The values: the name in the attribute (`swipe-direction` of
    /// `data-phem-dialog-swipe-direction-value`), and the Stimulus type.
    pub values: Vec<Member>,
    /// The class of the controller file. A built-in controller has none.
    pub location: Option<Location>,
}

/// A part or a value of a controller.
#[derive(Clone, Debug, PartialEq)]
pub struct Member {
    pub name: String,
    /// The Stimulus type of a value: `Boolean`. Empty for a part.
    pub ty: String,
    pub location: Option<Location>,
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

    pub fn target(&self, name: &str) -> Option<&Member> {
        self.targets.iter().find(|t| t.name == name)
    }
}

/// What an attribute of a controller is.
#[derive(Clone, Copy, Debug, PartialEq)]
pub enum Part<'a> {
    /// `data-phem-dialog-target`.
    Target,
    /// `data-phem-dialog-dismiss-value`.
    Value(&'a Member),
}

/// The built-in controllers, as controllers.
pub fn built_in() -> &'static [Controller] {
    static LIST: LazyLock<Vec<Controller>> = LazyLock::new(|| BUILT_IN.iter().map(BuiltIn::controller).collect());

    &LIST
}

/// The controllers of a project: the built-in controllers first, then those of the app and of
/// its packages.
#[derive(Debug, Default, PartialEq)]
pub struct Controllers {
    list: Vec<Controller>,
}

impl Controllers {
    pub fn new(list: Vec<Controller>) -> Self {
        Controllers { list }
    }

    pub fn iter(&self) -> impl Iterator<Item = &Controller> {
        self.list.iter()
    }

    pub fn find(&self, name: &str) -> Option<&Controller> {
        self.list.iter().find(|c| c.name == name)
    }

    /// The controllers of a `data-controller` value: a list of names with spaces.
    pub fn of_value(&self, value: &str) -> Vec<&Controller> {
        value.split_whitespace().filter_map(|name| self.find(name)).collect()
    }

    /// The controller and the part of an attribute: `data-phem-dialog-target`,
    /// `data-phem-dialog-dismiss-value`. The name of a controller can start the name of another
    /// one (`phem-menu` and `phem-menubar`, `phem-toggle` and `phem-toggle-group`), so each
    /// controller reads the attribute.
    pub fn attribute(&self, name: &str) -> Option<(&Controller, Part<'_>)> {
        let rest = name.strip_prefix("data-")?;

        self.list.iter().find_map(|controller| {
            let part = rest.strip_prefix(controller.name.as_str())?.strip_prefix('-')?;
            if part == "target" {
                return (!controller.targets.is_empty()).then_some((controller, Part::Target));
            }

            let value = part.strip_suffix("-value")?;

            controller.values.iter().find(|v| v.name == value).map(|v| (controller, Part::Value(v)))
        })
    }
}

/// The controllers of `assets/package.json`, in the order of their names, without the `phem`
/// controller of the pages.
pub const BUILT_IN: &[BuiltIn] = &[
    BuiltIn {
        name: "phem-accordion",
        summary: "shows a list of items that open and close",
        doc: "controllers#open-one-item-of-an-accordion-at-a-time",
        targets: &["item", "header", "trigger", "panel"],
        values: &[("open", "Array"), ("multiple", "Boolean"), ("orientation", "String"), ("loop-focus", "Boolean"), ("roving-focus", "Boolean"), ("hidden-until-found", "Boolean")],
    },
    BuiltIn {
        name: "phem-autofocus",
        summary: "focuses its element when the element connects",
        doc: "controllers#focus-a-field-after-an-event",
        targets: &["focus"],
        values: &[],
    },
    BuiltIn {
        name: "phem-avatar",
        summary: "shows the image of a user when it loads, else a fallback",
        doc: "controllers#show-an-avatar-with-a-fallback",
        targets: &["image", "fallback"],
        values: &[("delay", "Number")],
    },
    BuiltIn {
        name: "phem-button",
        summary: "gives the keyboard of a button to an element that is not a `<button>`",
        doc: "controllers#give-an-element-the-keyboard-of-a-button",
        targets: &[],
        values: &[],
    },
    BuiltIn {
        name: "phem-calendar",
        summary: "selects a day or a range of days in a grid of days, shows the other months in the browser, and moves between the days with the arrow keys",
        doc: "controllers#select-days-in-a-calendar",
        targets: &["day", "hiddenInput", "from", "to", "month", "weeks", "weekNumber", "title", "grid", "previous", "next", "monthSelect", "yearSelect", "monthName", "yearName"],
        values: &[("selected", "String"), ("mode", "String"), ("required", "Boolean"), ("optimistic", "Boolean"), ("min", "String"), ("max", "String"), ("week-starts-on", "Number"), ("month", "String"), ("fixed-weeks", "Boolean"), ("outside-days", "Boolean"), ("today", "String"), ("disabled", "Array"), ("modifiers", "Object"), ("locale", "String")],
    },
    BuiltIn {
        name: "phem-carousel",
        summary: "scrolls a row of slides one snap at a time, with buttons, the arrow keys, a drag of the mouse and an autoplay",
        doc: "controllers#scroll-through-slides-in-a-carousel",
        targets: &["viewport", "item", "previous", "next", "current", "count"],
        values: &[("index", "Number"), ("orientation", "String"), ("align", "String"), ("loop", "Boolean"), ("autoplay", "Number")],
    },
    BuiltIn {
        name: "phem-chart",
        summary: "shows the numbers of a chart at the pointer and with the arrow keys",
        doc: "controllers#show-the-numbers-of-a-chart",
        targets: &["plot", "row", "mark", "popup", "cursor", "dot", "label", "item", "value", "status"],
        values: &[("index", "Number"), ("axis", "String")],
    },
    BuiltIn {
        name: "phem-checkbox-group",
        summary: "gives one state to a group of checkboxes, and adds a parent checkbox that checks and unchecks the items",
        doc: "controllers#select-all-the-rows",
        targets: &["parent", "item", "input"],
        values: &[("value", "Array"), ("all-values", "Array")],
    },
    BuiltIn {
        name: "phem-clipboard",
        summary: "copies text to the clipboard and shows brief feedback",
        doc: "controllers#copy-text-to-the-clipboard",
        targets: &["source", "feedback"],
        values: &[("text", "String"), ("label", "String"), ("duration", "Number")],
    },
    BuiltIn {
        name: "phem-collapsible",
        summary: "shows and hides its panels in place",
        doc: "controllers#show-and-hide-a-section",
        targets: &["trigger", "panel"],
        values: &[("open", "Boolean"), ("hidden-until-found", "Boolean"), ("persist", "String")],
    },
    BuiltIn {
        name: "phem-combobox",
        summary: "adds a list of suggestions to a text field",
        doc: "controllers#suggest-values-while-the-user-types",
        targets: &["input", "inputGroup", "value", "trigger", "clear", "popup", "list", "row", "item", "group", "groupLabel", "separator", "empty", "status", "chips", "chip", "chipRemove", "chipTemplate", "highlight"],
        values: &[("auto-highlight", "String"), ("keep-highlight", "Boolean"), ("highlight-item-on-hover", "Boolean"), ("grid", "Boolean"), ("insert-into", "String"), ("keep-text", "Boolean"), ("multiple", "Boolean"), ("loop-focus", "Boolean"), ("filter", "String"), ("mode", "String"), ("limit", "Number"), ("locale", "String"), ("selection-mode", "String"), ("open-on-input-click", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    BuiltIn {
        name: "phem-confirm",
        summary: "asks the user to confirm before an event goes to the server",
        doc: "controllers#ask-for-confirmation-before-an-event",
        targets: &[],
        values: &[("message", "String"), ("accept", "String"), ("dialog", "String")],
    },
    BuiltIn {
        name: "phem-context-menu",
        summary: "is a `phem-menu` that opens at the point of the pointer, in place of the menu of the browser",
        doc: "controllers#open-a-menu-on-a-right-click",
        targets: &["trigger", "popup", "arrow", "item", "group", "groupLabel", "separator", "viewport", "input", "list", "empty", "clear"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("filter", "Boolean"), ("auto-highlight", "String"), ("open-on-hover", "Boolean"), ("delay", "Number"), ("close-delay", "Number"), ("loop-focus", "Boolean"), ("orientation", "String"), ("highlight-item-on-hover", "Boolean"), ("modal", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    BuiltIn {
        name: "phem-count",
        summary: "shows the number of characters of a text field while the user types",
        doc: "controllers#count-the-characters-of-a-field",
        targets: &["field", "output"],
        values: &[("max", "Number")],
    },
    BuiltIn {
        name: "phem-depends",
        summary: "shows a panel when a field has a value, with no round trip",
        doc: "controllers#show-a-section-from-the-value-of-a-field",
        targets: &["field", "panel"],
        values: &[],
    },
    BuiltIn {
        name: "phem-dialog",
        summary: "opens a native `<dialog>` as a modal",
        doc: "controllers#open-a-modal-dialog",
        targets: &["trigger", "popup", "viewport", "backdrop", "close", "title", "description", "content", "payload", "swipeArea"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("confirm-close", "String"), ("final-focus", "String"), ("dismiss", "Boolean"), ("disable-pointer-dismissal", "Boolean"), ("modal", "String"), ("swipe-direction", "String"), ("snap-points", "Array"), ("snap-point", "String"), ("snap-to-sequential-points", "Boolean"), ("virtual-keyboard", "Boolean")],
    },
    BuiltIn {
        name: "phem-drawer-provider",
        summary: "makes the page smaller while a drawer in it is open",
        doc: "controllers#indent-the-page-behind-a-drawer",
        targets: &["indent", "background"],
        values: &[],
    },
    BuiltIn {
        name: "phem-field",
        summary: "gives a form control a label, a description and errors, with the constraint validation of the browser",
        doc: "controllers#validate-a-field-in-the-browser",
        targets: &["label", "control", "description", "error"],
        values: &[("validation-mode", "String"), ("validation-debounce-time", "Number"), ("disabled", "Boolean")],
    },
    BuiltIn {
        name: "phem-form",
        summary: "validates all the fields of a form before its submit",
        doc: "controllers#validate-a-field-in-the-browser",
        targets: &[],
        values: &[("validation-mode", "String")],
    },
    BuiltIn {
        name: "phem-image-input",
        summary: "shows the images of a file input before the upload, and makes the large images smaller in the browser",
        doc: "controllers#select-images-with-a-preview",
        targets: &["input", "preview"],
        values: &[("max-width", "Number"), ("max-height", "Number"), ("quality", "Number"), ("type", "String")],
    },
    BuiltIn {
        name: "phem-install",
        summary: "shows a button that installs the application, when the browser can install it (`phem.pwa`)",
        doc: "pwa#add-an-install-button",
        targets: &[],
        values: &[],
    },
    BuiltIn {
        name: "phem-menu",
        summary: "shows a list of actions in a popup, with the keyboard of a menu",
        doc: "controllers#build-a-menu-of-actions",
        targets: &["trigger", "popup", "arrow", "item", "group", "groupLabel", "separator", "viewport", "input", "list", "empty", "clear"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("filter", "Boolean"), ("auto-highlight", "String"), ("open-on-hover", "Boolean"), ("delay", "Number"), ("close-delay", "Number"), ("loop-focus", "Boolean"), ("orientation", "String"), ("highlight-item-on-hover", "Boolean"), ("modal", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    BuiltIn {
        name: "phem-menubar",
        summary: "is a bar of menus, as the menu bar of an application",
        doc: "controllers#build-a-menu-bar",
        targets: &[],
        values: &[("orientation", "String"), ("loop-focus", "Boolean"), ("modal", "Boolean"), ("disabled", "Boolean")],
    },
    BuiltIn {
        name: "phem-message-scroller",
        summary: "follows the new messages of a conversation, and keeps the place of a user who reads an old one",
        doc: "controllers#scroll-a-conversation",
        targets: &["viewport", "content", "item", "start", "end"],
        values: &[("auto-scroll", "Boolean"), ("default-scroll-position", "String")],
    },
    BuiltIn {
        name: "phem-navigation-menu",
        summary: "shows the links of a site, with a panel of links under some items",
        doc: "controllers#build-a-navigation-menu",
        targets: &["list", "item", "trigger", "icon", "content", "link", "backdrop", "positioner", "popup", "arrow", "viewport"],
        values: &[("value", "String"), ("delay", "Number"), ("close-delay", "Number"), ("orientation", "String"), ("loop-focus", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    BuiltIn {
        name: "phem-number-field",
        summary: "is a text input for a number, with increment and decrement buttons",
        doc: "controllers#edit-a-number-with-steps",
        targets: &["group", "input", "increment", "decrement", "scrubArea", "scrubAreaCursor", "hiddenInput"],
        values: &[("value", "String"), ("min", "Number"), ("max", "Number"), ("step", "Number"), ("small-step", "Number"), ("large-step", "Number"), ("allow-out-of-range", "Boolean"), ("snap-on-step", "Boolean"), ("allow-wheel-scrub", "Boolean"), ("format", "Object"), ("locale", "String"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean"), ("pixel-sensitivity", "Number"), ("direction", "String"), ("teleport-distance", "Number")],
    },
    BuiltIn {
        name: "phem-optimistic",
        summary: "changes the page right away, before the server answers",
        doc: "client-side#update-the-page-before-the-server-answers",
        targets: &[],
        values: &[("class", "String")],
    },
    BuiltIn {
        name: "phem-otp-field",
        summary: "shows a code with one input for each character, or one input for the whole code",
        doc: "controllers#enter-a-one-time-code",
        targets: &["input", "codeInput", "slot", "hiddenInput", "separator"],
        values: &[("value", "String"), ("length", "Number"), ("validation-type", "String"), ("input-mode", "String"), ("mask", "Boolean"), ("auto-submit", "Boolean"), ("autocomplete", "String"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean"), ("normalize", "String")],
    },
    BuiltIn {
        name: "phem-palette",
        summary: "keeps the choice of the user between named palettes",
        doc: "controllers#let-the-user-pick-a-palette",
        targets: &["option"],
        values: &[],
    },
    BuiltIn {
        name: "phem-popover",
        summary: "shows a popup next to its trigger",
        doc: "controllers#show-a-popover",
        targets: &["trigger", "popup", "arrow", "close", "title", "description", "viewport"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("dismiss", "Boolean"), ("open-on-hover", "Boolean"), ("delay", "Number"), ("close-delay", "Number"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    BuiltIn {
        name: "phem-questionnaire",
        summary: "shows a form one question at a time",
        doc: "controllers#ask-one-question-at-a-time",
        targets: &["item", "title", "description", "choice", "shortcut", "input", "error", "previous", "skip", "next", "submit", "progress", "current", "count"],
        values: &[("item", "String"), ("shortcuts", "String")],
    },
    BuiltIn {
        name: "phem-radio-group",
        summary: "makes a group of radio buttons from elements that are not native inputs",
        doc: "controllers#choose-one-option-in-a-radio-group",
        targets: &["radio", "indicator", "input"],
        values: &[("value", "String"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean")],
    },
    BuiltIn {
        name: "phem-resizable",
        summary: "changes the sizes of the panels of a row or a column, with a handle between two panels",
        doc: "controllers#resize-panels",
        targets: &["panel", "handle"],
        values: &[("orientation", "String"), ("sizes", "String"), ("step", "Number"), ("cookie", "String")],
    },
    BuiltIn {
        name: "phem-reveal",
        summary: "shows and hides the text of a password field",
        doc: "controllers#show-the-text-of-a-password",
        targets: &["field", "trigger"],
        values: &[("revealed", "Boolean")],
    },
    BuiltIn {
        name: "phem-scroll-area",
        summary: "puts custom scrollbars over a native scroll container",
        doc: "controllers#show-custom-scrollbars",
        targets: &["viewport", "content", "scrollbar", "thumb", "corner"],
        values: &[("overflow-edge-threshold", "String")],
    },
    BuiltIn {
        name: "phem-scrollspy",
        summary: "marks the link of the section in view, for a table of contents",
        doc: "controllers#mark-the-section-in-view",
        targets: &["link"],
        values: &[],
    },
    BuiltIn {
        name: "phem-select",
        summary: "is a button that opens a list of options, as a native `<select>` that you can style",
        doc: "controllers#select-a-value-from-a-list",
        targets: &["trigger", "label", "value", "icon", "popup", "list", "item", "itemText", "itemIndicator", "group", "groupLabel", "separator", "scrollUpArrow", "scrollDownArrow", "arrow", "backdrop", "input"],
        values: &[("value", "String"), ("open", "Boolean"), ("multiple", "Boolean"), ("align-item-with-trigger", "Boolean"), ("modal", "Boolean"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean"), ("loop-focus", "Boolean"), ("highlight-item-on-hover", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
    BuiltIn {
        name: "phem-sidebar",
        summary: "collapses the side navigation of a layout, and opens it as a drawer on a small screen",
        doc: "controllers#collapse-a-sidebar",
        targets: &["trigger", "panel", "dialog"],
        values: &[("open", "Boolean"), ("cookie", "String")],
    },
    BuiltIn {
        name: "phem-slider",
        summary: "moves one thumb, or more thumbs for a range, on a track, with the pointer and the keys",
        doc: "controllers#select-a-value-on-a-slider",
        targets: &["control", "track", "indicator", "thumb", "value", "label", "hiddenInput"],
        values: &[("value", "String"), ("min", "Number"), ("max", "Number"), ("step", "Number"), ("large-step", "Number"), ("min-steps-between-values", "Number"), ("orientation", "String"), ("disabled", "Boolean"), ("thumb-alignment", "String"), ("thumb-collision-behavior", "String"), ("format", "Object"), ("locale", "String")],
    },
    BuiltIn {
        name: "phem-sortable",
        summary: "moves the items of a list with the pointer (mouse, touch and pen) and with the keyboard",
        doc: "controllers#sort-a-list-with-drag-and-drop",
        targets: &["item", "handle"],
        values: &[("group", "String"), ("list", "String"), ("orientation", "String"), ("marker", "String"), ("picked-up-message", "String"), ("moved-message", "String"), ("dropped-message", "String"), ("cancelled-message", "String")],
    },
    BuiltIn {
        name: "phem-tabs",
        summary: "shows the panel of the selected tab",
        doc: "controllers#switch-between-tabs",
        targets: &["list", "tab", "panel", "indicator"],
        values: &[("active", "String"), ("orientation", "String"), ("activate-on-focus", "Boolean"), ("loop-focus", "Boolean"), ("hidden-until-found", "Boolean")],
    },
    BuiltIn {
        name: "phem-theme",
        summary: "keeps the choice of the user between a light and a dark theme",
        doc: "controllers#switch-between-a-light-and-a-dark-theme",
        targets: &["option", "switch"],
        values: &[],
    },
    BuiltIn {
        name: "phem-time",
        summary: "shows the `datetime` of a `<time>` element in the time zone and the language of the browser",
        doc: "controllers#show-a-time-in-the-time-zone-of-the-user",
        targets: &[],
        values: &[("format", "String"), ("date-style", "String"), ("time-style", "String")],
    },
    BuiltIn {
        name: "phem-toast",
        summary: "shows short messages that disappear after a few seconds",
        doc: "controllers#show-toast-messages",
        targets: &["template"],
        values: &[("duration", "Number"), ("limit", "Number"), ("error-message", "String"), ("rate-limited-message", "String"), ("close-label", "String"), ("label", "String"), ("swipe-direction", "String"), ("name", "String"), ("side", "String"), ("side-offset", "Number")],
    },
    BuiltIn {
        name: "phem-toggle",
        summary: "gives a pressed or checked state to a toggle button, a switch or a checkbox",
        doc: "controllers#toggle-a-button-a-switch-or-a-checkbox",
        targets: &["indicator", "input"],
        values: &[("checked", "Boolean"), ("indeterminate", "Boolean"), ("disabled", "Boolean"), ("read-only", "Boolean"), ("required", "Boolean"), ("name", "String"), ("value", "String"), ("unchecked-value", "String"), ("form", "String"), ("keep-mounted", "Boolean")],
    },
    BuiltIn {
        name: "phem-toggle-group",
        summary: "gives one state to a group of toggle buttons",
        doc: "controllers#press-one-button-of-a-group",
        targets: &["item"],
        values: &[("value", "Array"), ("multiple", "Boolean"), ("orientation", "String"), ("loop-focus", "Boolean"), ("disabled", "Boolean")],
    },
    BuiltIn {
        name: "phem-toolbar",
        summary: "gives a row of controls one tab stop",
        doc: "controllers#group-controls-in-a-toolbar",
        targets: &["item", "group", "separator"],
        values: &[("orientation", "String"), ("loop-focus", "Boolean"), ("disabled", "Boolean")],
    },
    BuiltIn {
        name: "phem-tooltip",
        summary: "shows a short text next to an element, on hover and on the focus of the keyboard",
        doc: "controllers#show-a-tooltip",
        targets: &["trigger", "popup", "arrow", "viewport"],
        values: &[("open", "Boolean"), ("trigger-id", "String"), ("delay", "Number"), ("close-delay", "Number"), ("close-on-click", "Boolean"), ("hoverable", "Boolean"), ("side", "String"), ("align", "String"), ("side-offset", "Number"), ("align-offset", "Number"), ("collision-padding", "Number"), ("collision-padding-inline", "Number"), ("flip", "Boolean"), ("arrow-padding", "Number")],
    },
];

/// The Markdown of the hover of a controller name (no `part`), of a `-target` attribute or one
/// of its parts (`target`), or of a `-value` attribute.
pub fn hover(controller: &Controller, part: Option<&Part>, target: Option<&str>) -> String {
    let name = &controller.name;
    let text = match (part, target) {
        (None, _) => format!("`{name}` {}", controller.about),
        (Some(Part::Target), Some(target)) => format!("```html\n{}=\"{target}\"\n```\n\nPart (target) of `{name}`", controller.target_attribute()),
        (Some(Part::Target), None) => {
            let parts = controller.targets.iter().map(|t| format!("`{}`", t.name)).collect::<Vec<_>>().join(", ");

            format!("```html\n{}\n```\n\nPart (target) of `{name}`: {parts}", controller.target_attribute())
        }
        (Some(Part::Value(value)), _) => format!("```html\n{}\n```\n\n`{}` value of `{name}` ({})", controller.value_attribute(&value.name), value.name, value.ty),
    };

    format!("{text}\n\n{}", controller.link)
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::stimulus;
    use std::path::{Path, PathBuf};

    fn find(name: &str) -> Option<&'static Controller> {
        built_in().iter().find(|c| c.name == name)
    }

    fn row(name: &str) -> Option<&'static BuiltIn> {
        BUILT_IN.iter().find(|c| c.name == name)
    }

    /// The root of the repository: the table follows `assets/` and `docs/`.
    fn repository() -> PathBuf {
        Path::new(env!("CARGO_MANIFEST_DIR")).join("../../..")
    }

    fn read(file: &Path) -> String {
        std::fs::read_to_string(file).unwrap_or_else(|e| panic!("{}: {e}", file.display()))
    }

    /// The values of a controller file, with the values of `positionValues()` of
    /// `phem_position.js` for `...positionValues(`.
    fn values_of(dir: &Path, file: &Path, statics: stimulus::Statics) -> Vec<(String, String)> {
        let mut list: Vec<(String, String)> = statics.values.into_iter().map(|(n, t, _)| (n, t)).collect();
        for entry in statics.unknown {
            if !entry.starts_with("...positionValues(") {
                panic!("an unknown form in the `static values` of {}: `{entry}`. Update `stimulus::read()` to read it.", file.display());
            }

            let position = dir.join("phem_position.js");
            let src = read(&position);
            let function = src.find("export function positionValues(").expect("no positionValues()");
            let object = function + src[function..].find("return {").expect("no object in positionValues()") + "return ".len();
            let body = format!("static values = {{{}}}", stimulus::block(&src, object));
            list.extend(values_of(dir, &position, stimulus::read(&body)));
        }

        list
    }

    /// The targets and the values of a controller file. A controller that extends another one
    /// adds the statics of its parent, as Stimulus does.
    fn statics(dir: &Path, file: &Path) -> (Vec<String>, Vec<(String, String)>) {
        let own = stimulus::read(&read(file));
        assert!(own.class.is_some(), "no controller class in {}", file.display());

        let (mut targets, mut values) = match &own.parent {
            None => (Vec::new(), Vec::new()),
            Some(import) => statics(dir, &dir.join(import.trim_start_matches("./"))),
        };

        for (target, _) in &own.targets {
            if !targets.contains(target) {
                targets.push(target.clone());
            }
        }

        for (name, ty) in values_of(dir, file, own) {
            values.retain(|(n, _)| *n != name);
            values.push((name, ty));
        }

        (targets, values)
    }

    #[test]
    fn the_table_has_the_controllers_of_the_client() {
        let assets = repository().join("assets");
        let package: serde_json::Value = serde_json::from_str(&read(&assets.join("package.json"))).unwrap();
        let controllers = package["symfony"]["controllers"].as_object().expect("no `symfony.controllers` in assets/package.json");

        // The sources: the files of `main` are minified.
        let dir = assets.join("src");
        let mut names = Vec::new();
        for (key, controller) in controllers.iter().filter(|(key, _)| *key != "phem") {
            let name = controller["name"].as_str().unwrap();
            let file = controller["main"].as_str().unwrap().strip_prefix("dist/").expect("a `main` that is not in dist/");
            let (targets, values) = statics(&dir, &dir.join(file));
            let row = row(name).unwrap_or_else(|| panic!("the table has no `{name}` (`{key}` in assets/package.json): add it to BUILT_IN"));
            assert_eq!(row.targets, targets, "the targets of `{name}`");

            let row_values: Vec<(String, String)> = row.values.iter().map(|(n, t)| (n.to_string(), t.to_string())).collect();
            assert_eq!(row_values, values, "the values of `{name}`");
            names.push(name);
        }

        // In the order of the names, and no other controller.
        names.sort();
        assert_eq!(BUILT_IN.iter().map(|c| c.name).collect::<Vec<_>>(), names);
        assert_eq!(BUILT_IN.len(), 48);
    }

    /// The anchor of a heading, as the website makes it: lowercase letters and digits, with `-`
    /// for a space.
    fn anchor(heading: &str) -> String {
        heading.trim().to_lowercase().chars().filter(|c| c.is_alphanumeric() || matches!(c, ' ' | '-' | '_')).map(|c| if c == ' ' { '-' } else { c }).collect()
    }

    #[test]
    fn each_doc_is_a_heading_of_the_docs() {
        for controller in BUILT_IN {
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
        let controllers = Controllers::new(built_in().to_vec());
        let read = |name: &str| {
            controllers.attribute(name).map(|(controller, part)| {
                let part = match part {
                    Part::Target => "target".to_string(),
                    Part::Value(value) => format!("{} {}", value.name, value.ty),
                };

                (controller.name.clone(), part)
            })
        };
        let pair = |name: &str, part: &str| Some((name.to_string(), part.to_string()));

        assert_eq!(read("data-phem-toggle-group-target"), pair("phem-toggle-group", "target"));
        assert_eq!(read("data-phem-toggle-target"), pair("phem-toggle", "target"));
        assert_eq!(read("data-phem-dialog-swipe-direction-value"), pair("phem-dialog", "swipe-direction String"));
        assert_eq!(read("data-phem-dialog-dismiss-value"), pair("phem-dialog", "dismiss Boolean"));
        assert_eq!(read("data-phem-menu-target"), pair("phem-menu", "target"));
        assert_eq!(read("data-phem-menubar-orientation-value"), pair("phem-menubar", "orientation String"));

        assert_eq!(read("data-phem-dialog-color-value"), None, "an unknown value");
        assert_eq!(read("data-phem-missing-target"), None, "an unknown controller");
        assert_eq!(read("data-phem-confirm-target"), None, "a controller with no part");
        assert_eq!(read("data-phem-dialog"), None);
        assert_eq!(read("phem-dialog-target"), None);
        assert_eq!(read("data-controller"), None);
    }

    #[test]
    fn each_attribute_reads_as_its_controller() {
        let controllers = Controllers::new(built_in().to_vec());
        for controller in built_in() {
            if !controller.targets.is_empty() {
                assert_eq!(controllers.attribute(&controller.target_attribute()), Some((controller, Part::Target)));
            }

            for value in &controller.values {
                let name = controller.value_attribute(&value.name);
                assert_eq!(controllers.attribute(&name), Some((controller, Part::Value(value))), "{name}");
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
        assert!(hover(dialog, Some(&Part::Value(dialog.values.iter().find(|v| v.name == "dismiss").unwrap())), None).contains("`dismiss` value of `phem-dialog` (Boolean)\n\n[https://phem.dev/controllers#open-a-modal-dialog]"));
        assert!(hover(find("phem-optimistic").unwrap(), None, None).ends_with("(https://phem.dev/client-side#update-the-page-before-the-server-answers)"));
    }
}
