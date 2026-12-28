//! The `#[Async]` handlers (see `Phem\Attribute\Async`). E074: `#[Async]` marks a method of a class
//! component that the page can call. E075: the page does not keep the state of an `#[Async]`
//! handler, because another event can change it while the handler runs. The server throws for a
//! change that this check does not see (a call of another method, an object that changes in place).

use crate::scan::{AsyncAttr, Class, FileInfo, Func};
use phemc_syntax::diag::codes;
use phemc_syntax::php::{Lexed, TokKind, Token};
use phemc_syntax::{Diagnostic, Span};

/// The methods that Phem or PHP calls, not the page (lower case).
const NOT_HANDLERS: &[&str] = &["__construct", "mount", "render"];

const ASSIGNMENTS: &[&str] = &["=", "+=", "-=", "*=", "/=", ".=", "%=", "**=", "??=", "&=", "|=", "^=", "<<=", ">>=", "++", "--"];

pub fn check(file: &FileInfo, src: &str, lexed: &Lexed) -> Vec<Diagnostic> {
    let mut diags = Vec::new();
    for f in &file.functions {
        if let Some(attr) = f.async_attr {
            diags.push(
                Diagnostic::error(codes::INVALID_ASYNC, format!("`#[Async]` must mark a handler of a class component, and `{}` is a function", f.fqn), attr.span)
                    .with_help("move the handler into a class component, as a method that is not static"),
            );
        }
    }

    for c in &file.classes {
        for m in &c.methods {
            let Some(attr) = m.async_attr else { continue };

            diags.extend(check_target(m, attr));
            check_state(c, m, src, lexed, &mut diags);
        }
    }

    diags
}

fn check_target(m: &Func, attr: AsyncAttr) -> Option<Diagnostic> {
    let name = m.name.to_ascii_lowercase();
    let (reason, help) = if NOT_HANDLERS.contains(&name.as_str()) {
        ("the page does not call it".to_string(), "put it on the handler of an event, such as `generate()` of `onClick={{ generate }}`")
    } else if attr.is_static {
        ("it is static".to_string(), "remove `static`: the page calls a method of the component instance")
    } else {
        let help = match attr.conflict? {
            "On" => "a listener runs in the event that it hears: call the slow method from it with `$reply->then()`",
            "Validated" => "the errors go in the state: validate in a normal handler, and call the slow method from it with `$reply->then()`",
            _ => "keep one of them: an `#[Async]` handler cannot stream yet",
        };
        (format!("it has `#[{}]`", attr.conflict?), help)
    };

    Some(Diagnostic::error(codes::INVALID_ASYNC, format!("`{}()` cannot be `#[Async]`: {reason}", m.fqn), attr.span).with_help(help))
}

/// The changes of a `#[State]` property in the body of the method: `$this->rows[] = $row`.
fn check_state(c: &Class, m: &Func, src: &str, lexed: &Lexed, diags: &mut Vec<Diagnostic>) {
    let toks: Vec<Token> = lexed.tokens.iter().copied().filter(|t| !t.is_trivia() && t.span.start >= m.body.start && t.span.end <= m.body.end).collect();
    let is_op = |i: usize, op: &str| toks.get(i).is_some_and(|t| t.kind == TokKind::Op && t.text(src) == op);
    for (i, t) in toks.iter().enumerate() {
        if t.kind != TokKind::Var || t.text(src) != "$this" || !is_op(i + 1, "->") {
            continue;
        }

        let Some(name) = toks.get(i + 2).filter(|n| n.kind == TokKind::Ident).map(|n| n.text(src)) else { continue };
        if !c.all_props().any(|p| p.is_state && p.name == name) {
            continue;
        }

        // The keys of an array: `$this->rows[$id]['name'] = …`.
        let mut next = i + 3;
        while is_op(next, "[") {
            let mut depth = 0;
            while next < toks.len() {
                depth += i32::from(is_op(next, "[")) - i32::from(is_op(next, "]"));
                next += 1;
                if depth == 0 {
                    break;
                }
            }
        }

        let assigned = ASSIGNMENTS.iter().any(|op| is_op(next, op)) || (i > 0 && (is_op(i - 1, "++") || is_op(i - 1, "--")));
        if assigned {
            diags.push(
                Diagnostic::error(codes::ASYNC_STATE_CHANGE, format!("the `#[Async]` handler `{}()` changes `${name}`, and the page does not keep the change", m.fqn), Span::new(t.span.start, toks[i + 2].span.end))
                    .with_label("another event can change it while the handler runs")
                    .with_help(format!("give the value to a method, and change `${name}` there: `$reply->then($this->show(...), $value)`, with a `Reply $reply` parameter")),
            );
        }
    }
}

#[cfg(test)]
mod tests {
    use crate::scan::scan;
    use phemc_syntax::php::lex;

    fn messages(members: &str) -> Vec<String> {
        let src = format!(
            "<?phem\nuse Phem\\Attribute\\{{Async, Component, On, State, Streamed, Validated}};\n#[Component]\nfinal class A {{\n#[State] public int $n = 0;\n#[State] public array $rows = [];\nprivate int $local = 0;\n{members}\n}}\n"
        );
        let lexed = lex(&src).unwrap();
        let info = scan("a.phem", &src, &lexed);
        super::check(&info, &src, &lexed).into_iter().map(|d| format!("{} {}", d.code, d.message)).collect()
    }

    #[test]
    fn a_change_of_the_state_is_reported() {
        for change in ["$this->n = 1;", "$this->n++;", "--$this->n;", "$this->n .= 'x';", "$this->n ??= 2;", "$f = fn () => $this->n = 1;"] {
            assert_eq!(messages(&format!("#[Async] public function slow(): void {{ {change} }}")), ["E075 the `#[Async]` handler `A::slow()` changes `$n`, and the page does not keep the change"], "{change}");
        }

        for change in ["$this->rows[] = 1;", "$this->rows[$this->n]['a'] = 1;", "$this->rows[1]++;"] {
            assert_eq!(messages(&format!("#[Async] public function slow(): void {{ {change} }}")), ["E075 the `#[Async]` handler `A::slow()` changes `$rows`, and the page does not keep the change"], "{change}");
        }
    }

    #[test]
    fn a_read_of_the_state_is_fine() {
        let reads = "$n = $this->n; $this->local = $this->n; if ($this->n === 1 || $this->rows[0] == 2) { $reply->then($this->show(...), $this->rows[1] + 1); } $o->n = 1;";
        assert!(messages(&format!("#[Async] private function slow(Reply $reply): void {{ {reads} }}\npublic function show(int $n): void {{ $this->n = $n; }}")).is_empty());
    }

    #[test]
    fn only_a_handler_can_be_async() {
        assert_eq!(messages("#[Async] public function mount(): void {}"), ["E074 `A::mount()` cannot be `#[Async]`: the page does not call it"]);
        assert_eq!(messages("#[Async] public static function slow(): void {}"), ["E074 `A::slow()` cannot be `#[Async]`: it is static"]);
        assert_eq!(messages("#[Async, On('x')] public function slow(): void {}"), ["E074 `A::slow()` cannot be `#[Async]`: it has `#[On]`"]);
        assert_eq!(messages("#[Async]\n#[Validated]\npublic function slow(): void {}"), ["E074 `A::slow()` cannot be `#[Async]`: it has `#[Validated]`"]);
        assert_eq!(messages("#[Streamed, Async] public function slow(): void {}"), ["E074 `A::slow()` cannot be `#[Async]`: it has `#[Streamed]`"]);
    }
}
