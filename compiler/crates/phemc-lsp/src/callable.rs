//! The signature of a function, a method or a Twig function: its label and the place of each
//! parameter in the label, for the signature help.

use crate::classes::Member;
use crate::decl::param_text;

/// A parameter of a [`Callable`].
#[derive(Clone, Debug, PartialEq)]
pub struct CallParam {
    /// The byte range of the parameter in the label.
    pub range: (usize, usize),
    /// The name, for a named argument (`force: true`).
    pub name: String,
    pub variadic: bool,
}

#[derive(Clone, Debug, PartialEq)]
pub struct Callable {
    /// `remove(int $id, bool $force = false): void`.
    pub label: String,
    pub params: Vec<CallParam>,
    /// Markdown.
    pub doc: String,
}

impl Callable {
    /// `name(params)suffix`. Each parameter is a text: `int $id = 0`, `name`, `...values`.
    pub fn new(name: &str, params: &[String], suffix: &str, doc: &str) -> Self {
        let mut label = format!("{name}(");
        let mut list = Vec::new();
        for (i, text) in params.iter().enumerate() {
            if i > 0 {
                label += ", ";
            }

            let start = label.len();
            label += text;
            list.push(CallParam { range: (start, label.len()), name: param_name(text), variadic: text.contains("...") });
        }

        label += ")";
        label += suffix;

        Callable { label, params: list, doc: doc.to_string() }
    }

    /// A signature as text: `path(name, parameters = [], relative = false)`. `None` without
    /// parentheses (a filter without arguments: `upper`).
    pub fn parse(signature: &str, doc: &str) -> Option<Self> {
        let open = signature.find('(')?;
        let close = signature.rfind(')').filter(|&c| c > open)?;

        Some(Self::new(&signature[..open], &split_params(&signature[open + 1..close]), &signature[close + 1..], doc))
    }

    /// The signature of a method. `name` is the name in the label (the class name for a
    /// constructor).
    pub fn method(name: &str, m: &Member) -> Self {
        let params = match &m.params {
            Some(ps) => ps.iter().map(param_text).collect(),
            None => split_params(&m.params_text),
        };
        let suffix = if m.type_text.is_empty() || name != m.name { String::new() } else { format!(": {}", m.type_text) };

        Self::new(name, &params, &suffix, &m.doc)
    }

    /// The index of the parameter of an argument: the parameter with the name of a named
    /// argument, else the parameter at `position`. A variadic parameter takes the arguments after
    /// it. `None` when no parameter takes the argument.
    pub fn active(&self, position: usize, named: Option<&str>) -> Option<usize> {
        if let Some(name) = named {
            return self.params.iter().position(|p| p.name == name);
        }

        match self.params.iter().position(|p| p.variadic) {
            Some(v) if position >= v => Some(v),
            _ => (position < self.params.len()).then_some(position),
        }
    }
}

/// The name of a parameter text: `?Html $children = null` → `children`, `...values` → `values`.
fn param_name(text: &str) -> String {
    let head = text.split_once('=').map_or(text, |(h, _)| h).trim();
    let last = head.rsplit(char::is_whitespace).next().unwrap_or(head);

    last.trim_start_matches(['&', '.', '$']).to_string()
}

/// The parameters of a list: the commas inside brackets and strings do not split it.
pub fn split_params(text: &str) -> Vec<String> {
    let bytes = text.as_bytes();
    let (mut depth, mut quote, mut start, mut i) = (0usize, None, 0, 0);

    let mut list = Vec::new();
    while i < bytes.len() {
        let c = bytes[i];
        match quote {
            Some(_) if c == b'\\' => i += 1,
            Some(q) if c == q => quote = None,
            Some(_) => {}
            None => match c {
                b'\'' | b'"' => quote = Some(c),
                b'(' | b'[' | b'{' => depth += 1,
                b')' | b']' | b'}' => depth = depth.saturating_sub(1),
                b',' if depth == 0 => {
                    list.push(text[start..i].trim().to_string());
                    start = i + 1;
                }
                _ => {}
            },
        }

        i += 1;
    }

    let last = text[start..].trim();
    if !last.is_empty() || !list.is_empty() {
        list.push(last.to_string());
    }

    list
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn splits_the_parameters() {
        assert_eq!(split_params(""), Vec::<String>::new());
        assert_eq!(split_params("a, b = [1, 2], c = ','"), ["a", "b = [1, 2]", "c = ','"]);
    }

    #[test]
    fn parses_a_signature() {
        let c = Callable::parse("path(name, parameters = [], relative = false)", "The URL").unwrap();
        let labels: Vec<_> = c.params.iter().map(|p| &c.label[p.range.0..p.range.1]).collect();
        assert_eq!(labels, ["name", "parameters = []", "relative = false"]);
        assert_eq!(c.params.iter().map(|p| p.name.as_str()).collect::<Vec<_>>(), ["name", "parameters", "relative"]);
        assert!(Callable::parse("upper", "").is_none());
        assert!(Callable::parse("parent()", "").unwrap().params.is_empty());
    }

    #[test]
    fn finds_the_active_parameter() {
        let c = Callable::new("f", &["int $a".into(), "?Html $b = null".into()], "", "");
        assert_eq!((c.active(0, None), c.active(1, None), c.active(2, None)), (Some(0), Some(1), None));
        assert_eq!((c.active(0, Some("b")), c.active(0, Some("x"))), (Some(1), None));

        let v = Callable::parse("max(first, ...values)", "").unwrap();
        assert_eq!((v.active(1, None), v.active(5, None), v.active(0, Some("values"))), (Some(1), Some(1), Some(1)));
    }
}
