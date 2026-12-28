use crate::Span;

#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum Severity {
    Error,
    Warning,
    /// A suggestion that only the editors show (the language server). `phemc build` and
    /// `phemc check` leave it out.
    Hint,
}

/// A change of the source that solves a diagnostic: the quick fix of an editor.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct Fix {
    pub title: String,
    /// The text that replaces each span, in source order.
    pub edits: Vec<(Span, String)>,
    /// The symbols that the fix imports. The compiler names the symbol, and the editor makes the
    /// edit: it knows where a `use` statement goes.
    pub imports: Vec<Import>,
}

/// A symbol that a fix imports with a `use` statement.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct Import {
    pub kind: ImportKind,
    pub fqn: String,
}

#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum ImportKind {
    /// `use App\Ui\Card;`
    Class,
    /// `use function App\Ui\Card;`
    Function,
}

/// A compiler message attached to a source span.
#[derive(Clone, Debug)]
pub struct Diagnostic {
    pub severity: Severity,
    pub code: &'static str,
    pub message: String,
    pub span: Span,
    pub label: Option<String>,
    pub help: Option<String>,
    /// The quick fixes: more than one when the compiler finds more than one solution (two
    /// components with the name of an unknown tag).
    pub fixes: Vec<Fix>,
    /// The span is code that does nothing: the editors fade it.
    pub unnecessary: bool,
}

impl Diagnostic {
    pub fn error(code: &'static str, message: impl Into<String>, span: Span) -> Self {
        Self { severity: Severity::Error, code, message: message.into(), span, label: None, help: None, fixes: vec![], unnecessary: false }
    }

    pub fn warning(code: &'static str, message: impl Into<String>, span: Span) -> Self {
        Self { severity: Severity::Warning, code, message: message.into(), span, label: None, help: None, fixes: vec![], unnecessary: false }
    }

    pub fn hint(code: &'static str, message: impl Into<String>, span: Span) -> Self {
        Self { severity: Severity::Hint, code, message: message.into(), span, label: None, help: None, fixes: vec![], unnecessary: false }
    }

    pub fn with_label(mut self, label: impl Into<String>) -> Self {
        self.label = Some(label.into());
        self
    }

    pub fn with_help(mut self, help: impl Into<String>) -> Self {
        self.help = Some(help.into());
        self
    }

    /// Adds a quick fix.
    pub fn with_fix(mut self, fix: Fix) -> Self {
        self.fixes.push(fix);
        self
    }

    pub fn unnecessary(mut self) -> Self {
        self.unnecessary = true;
        self
    }

    pub fn is_error(&self) -> bool {
        self.severity == Severity::Error
    }

    pub fn is_hint(&self) -> bool {
        self.severity == Severity::Hint
    }
}

/// Diagnostic codes, so tests and docs can refer to them.
pub mod codes {
    pub const SYNTAX: &str = "E001";
    pub const UNCLOSED: &str = "E002";
    pub const MISMATCHED_CLOSE: &str = "E003";
    pub const VOID_NOT_CLOSED: &str = "E004";
    pub const MULTIPLE_ROOTS: &str = "E005";
    pub const PLAIN_OPEN_TAG: &str = "E006";
    pub const UNKNOWN_COMPONENT: &str = "E010";
    pub const UNKNOWN_PROP: &str = "E011";
    pub const NO_CHILDREN: &str = "E012";
    pub const UNKNOWN_SLOT: &str = "E013";
    pub const DUPLICATE_COMPONENT: &str = "E014";
    pub const MISSING_CONTEXT: &str = "E015";
    pub const REPLACEMENT_MISMATCH: &str = "E016";
    pub const INVALID_REPLACEMENT: &str = "E017";
    pub const UNKNOWN_ENUM_VALUE: &str = "E018";
    pub const HOOK_REMOVED: &str = "E020";
    pub const UNDEFINED_VARIABLE: &str = "E030";
    pub const MARKUP_IN_EXPRESSION: &str = "E031";
    pub const BAD_ATTRIBUTE: &str = "E032";
    pub const INVALID_BIND: &str = "E033";
    pub const CLASS_WITHOUT_RENDER: &str = "E040";
    pub const READONLY_STATE: &str = "E041";
    pub const INVALID_PROP: &str = "E042";
    pub const INVALID_REST_PROP: &str = "E043";
    pub const INVALID_CONTEXT: &str = "E044";
    pub const ABSTRACT_COMPONENT: &str = "E045";
    pub const RESERVED_HANDLER: &str = "E046";
    pub const INVALID_HANDLER_CALL: &str = "E047";
    pub const EXPORT_DEFAULT: &str = "E050";
    pub const ROUTE_NOT_COMPONENT: &str = "E052";
    pub const BROADCAST_NOT_COMPONENT: &str = "E053";
    pub const PAGE_AS_TAG: &str = "E056";
    pub const INVALID_BROADCAST_KEY: &str = "E057";
    pub const INVALID_VALIDATED: &str = "E058";
    pub const ERROR_PAGE_NOT_FUNCTION: &str = "E059";
    pub const ERROR_PAGE_IN_PACKAGE: &str = "E060";
    pub const INVALID_ERROR: &str = "E061";
    pub const UNKNOWN_CLASS_MEMBER: &str = "E062";
    pub const NOT_A_PAGE: &str = "E063";
    pub const CLASS_IN_MARKUP: &str = "E064";
    pub const INVALID_FEED: &str = "E065";
    pub const FEED_CONTENT: &str = "E066";
    pub const PRIVATE_METHOD_CALL: &str = "E067";
    pub const RESERVED_NAME: &str = "E068";
    pub const HEAD_CONTENT: &str = "E069";
    pub const SHARED_PAGE_CACHE: &str = "E070";
    pub const MIXED_PAGE_CACHE: &str = "E071";
    pub const TOO_DEEP: &str = "E072";
    pub const ATTRIBUTE_ON_PARAMETER: &str = "E073";
    pub const INVALID_ASYNC: &str = "E074";
    pub const ASYNC_STATE_CHANGE: &str = "E075";
    pub const MISSING_KEY: &str = "W002";
    pub const UNKNOWN_EVENT: &str = "W003";
    pub const FOREIGN_ATTRIBUTE: &str = "W004";
    pub const TITLE_IN_MARKUP: &str = "W005";
    pub const MODIFIER_WITHOUT_HANDLER: &str = "W006";
    pub const LIVE_WITHOUT_BIND: &str = "W007";
    pub const IMPURE_RENDER: &str = "W008";
    pub const COPIED_PROPERTY: &str = "H001";
    pub const UNUSED_IMPORT: &str = "H002";
}
