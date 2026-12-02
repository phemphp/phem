//! A reader of the literal PHP values of a generated or a simple PHP file: strings, arrays
//! (`[...]` and `array(...)`), and scalars. The router cache and the PHP translation files use it.

/// A PHP value.
pub(crate) enum Value {
    Str(String),
    /// The items of an array: the key (`None` for a plain item and an integer key) and the value.
    List(Vec<(Option<String>, Value)>),
    /// `true`, `false`, `null`, a number.
    Other,
}

pub(crate) fn string(value: &Value) -> Option<&str> {
    match value {
        Value::Str(s) => Some(s),
        _ => None,
    }
}

pub(crate) fn list(value: &Value) -> Option<&[(Option<String>, Value)]> {
    match value {
        Value::List(l) => Some(l),
        _ => None,
    }
}

/// Reads the PHP values of a text.
pub(crate) struct Reader<'a> {
    s: &'a [u8],
    i: usize,
}

impl<'a> Reader<'a> {
    pub(crate) fn new(text: &'a str) -> Self {
        Reader { s: text.as_bytes(), i: 0 }
    }

    /// Moves past the whitespace and the comments (`//`, `#` and `/* */`).
    pub(crate) fn ws(&mut self) {
        loop {
            while self.s.get(self.i).is_some_and(|c| c.is_ascii_whitespace()) {
                self.i += 1;
            }

            let rest = &self.s[self.i..];
            if rest.starts_with(b"//") || (rest.starts_with(b"#") && !rest.starts_with(b"#[")) {
                self.i += rest.iter().position(|&c| c == b'\n').unwrap_or(rest.len());
            } else if rest.starts_with(b"/*") {
                self.i += rest.windows(2).position(|w| w == b"*/").map_or(rest.len(), |p| p + 2);
            } else {
                return;
            }
        }
    }

    pub(crate) fn eat(&mut self, token: &str) -> bool {
        if !self.s[self.i..].starts_with(token.as_bytes()) {
            return false;
        }

        self.i += token.len();

        true
    }

    pub(crate) fn value(&mut self) -> Option<Value> {
        self.ws();

        match *self.s.get(self.i)? {
            b'\'' | b'"' => self.strings().map(Value::Str),
            b'[' => {
                self.i += 1;
                self.list(b']').map(Value::List)
            }
            _ if self.array_call() => self.list(b')').map(Value::List),
            _ => self.scalar(),
        }
    }

    /// `array(`, in any case.
    fn array_call(&mut self) -> bool {
        let start = self.i;
        let word = self.s[start..].iter().take_while(|c| c.is_ascii_alphabetic()).count();
        if !self.s[start..start + word].eq_ignore_ascii_case(b"array") {
            return false;
        }

        self.i += word;
        self.ws();
        if self.eat("(") {
            return true;
        }

        self.i = start;

        false
    }

    /// A string, or strings joined with `.`: `var_export()` writes a line break and a NUL byte as
    /// `'a'."\n".'b'` and `'' . "\0" . ''`.
    fn strings(&mut self) -> Option<String> {
        let mut text = self.string()?;
        loop {
            let at = self.i;
            self.ws();
            if !self.eat(".") {
                self.i = at;
                return Some(text);
            }

            self.ws();
            if !matches!(self.s.get(self.i), Some(b'\'' | b'"')) {
                return None;
            }

            text += &self.string()?;
        }
    }

    /// A single-quoted or a double-quoted string.
    fn string(&mut self) -> Option<String> {
        if self.s[self.i] == b'"' { self.double_quoted() } else { self.single_quoted() }
    }

    /// A single-quoted string: `\\` is `\`, and `\'` is `'`.
    fn single_quoted(&mut self) -> Option<String> {
        self.i += 1;

        let mut bytes = Vec::new();
        loop {
            match *self.s.get(self.i)? {
                b'\'' => break,
                b'\\' if matches!(self.s.get(self.i + 1), Some(b'\\' | b'\'')) => {
                    bytes.push(self.s[self.i + 1]);
                    self.i += 2;
                }
                c => {
                    bytes.push(c);
                    self.i += 1;
                }
            }
        }

        self.i += 1;

        String::from_utf8(bytes).ok()
    }

    /// A double-quoted string with no variable: the escapes of `var_export()` and of the dumper
    /// (`\n`, `\r`, `\t`, `\0`, `\\`, `\"`, `\$`).
    fn double_quoted(&mut self) -> Option<String> {
        self.i += 1;

        let mut bytes = Vec::new();
        loop {
            match *self.s.get(self.i)? {
                b'"' => break,
                b'\\' => {
                    let escaped = match *self.s.get(self.i + 1)? {
                        b'n' => b'\n',
                        b'r' => b'\r',
                        b't' => b'\t',
                        b'0' => 0,
                        c @ (b'\\' | b'"' | b'$') => c,
                        _ => {
                            bytes.push(b'\\');
                            self.i += 1;
                            continue;
                        }
                    };
                    bytes.push(escaped);
                    self.i += 2;
                }
                c => {
                    bytes.push(c);
                    self.i += 1;
                }
            }
        }

        self.i += 1;

        String::from_utf8(bytes).ok()
    }

    /// The plain items and the `key => value` items of an array, after its open bracket, up to
    /// the `close` bracket.
    fn list(&mut self, close: u8) -> Option<Vec<(Option<String>, Value)>> {
        let mut items = Vec::new();
        loop {
            self.ws();
            if self.s.get(self.i) == Some(&close) {
                self.i += 1;
                return Some(items);
            }

            let mut value = self.value()?;
            let mut key = None;
            self.ws();
            if self.eat("=>") {
                key = string(&value).map(str::to_string);
                value = self.value()?;
                self.ws();
            }

            items.push((key, value));
            if !self.eat(",") && self.s.get(self.i) != Some(&close) {
                return None;
            }
        }
    }

    /// A scalar that is not a string: its text ends at `,`, a bracket, a quote or a space.
    fn scalar(&mut self) -> Option<Value> {
        let start = self.i;
        while self.s.get(self.i).is_some_and(|c| !matches!(c, b',' | b']' | b'[' | b'(' | b')' | b'\'' | b'"') && !c.is_ascii_whitespace()) {
            self.i += 1;
        }

        (self.i > start).then_some(Value::Other)
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    fn keys(code: &str) -> Vec<(Option<String>, Option<String>)> {
        let value = Reader::new(code).value().unwrap();
        list(&value).unwrap().iter().map(|(k, v)| (k.clone(), string(v).map(str::to_string))).collect()
    }

    #[test]
    fn value_reads_an_array_call_with_comments() {
        let code = "array(\n    // A comment.\n    'a' => 'x', # Another one.\n    /* A block. */ 'b' => array(), 2 => \"y\",\n)";
        assert_eq!(keys(code), [(Some("a".into()), Some("x".into())), (Some("b".into()), None), (None, Some("y".into()))]);
    }

    #[test]
    fn value_reads_a_short_array_with_a_trailing_comma() {
        assert_eq!(keys("['a' => 'x',]"), [(Some("a".into()), Some("x".into()))]);
        assert!(Reader::new("['a' => 'x'").value().is_none(), "an open array");
    }
}
