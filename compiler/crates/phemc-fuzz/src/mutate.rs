//! Breaks a valid file: it removes, repeats and inserts parts at random places.

use std::path::PathBuf;

/// The parts of the syntax where a parser changes its state.
const TOKENS: &[&str] = &[
    "<", ">", "</", "/>", "{{", "}}", "{%", "%}", "{#", "#}", "\"", "'", "`", "{", "}", "(", ")", "[", "]", "=", "?", "...", "é", "😀", "\0",
    "\r\n", "\\", "/*", "*/", "//", "<<<X\n", "return (", "#[", "<?phem", "?>", "{{ ...", "phem:", "<Foo.Bar", "{% for", "{% endfor %}",
    "<!--", "-->", "&", "$", "->", "::", "~", "|", "$this->", "onClick={{ ", "data-controller=\"",
];

/// The files that the run breaks.
pub struct Corpus {
    pub files: Vec<(PathBuf, String)>,
}

impl Corpus {
    pub fn new(files: Vec<(PathBuf, String)>) -> Self {
        Self { files }
    }

    /// A file of the corpus, and its text with up to 4 random changes.
    pub fn broken(&self, rng: &mut Rng) -> (&PathBuf, String) {
        let (path, text) = &self.files[rng.below(self.files.len())];

        (path, self.mutate(text, rng))
    }

    fn mutate(&self, source: &str, rng: &mut Rng) -> String {
        let mut text = source.to_string();

        for _ in 0..1 + rng.below(4) {
            let max = if rng.below(4) == 0 { 2000 } else { 30 };
            let (start, end) = part(&text, max, rng);

            match rng.below(6) {
                0 => text.replace_range(start..end, ""),
                1 | 2 => text.insert_str(start, TOKENS[rng.below(TOKENS.len())]),
                3 => {
                    let copy = text[start..end].to_string();
                    let (at, _) = part(&text, 1, rng);
                    text.insert_str(at, &copy);
                }
                4 => text.truncate(start),
                _ => {
                    let other = &self.files[rng.below(self.files.len())].1;
                    let (from, to) = part(other, 200, rng);
                    text.insert_str(start, &other[from..to]);
                }
            }
        }

        text
    }
}

/// A random part of a text, with fewer than `max` bytes, between two characters.
fn part(text: &str, max: usize, rng: &mut Rng) -> (usize, usize) {
    let start = floor(text, rng.below(text.len() + 1));
    let end = floor(text, start + rng.below(max));

    (start, end)
}

/// The start of the character at an offset.
pub fn floor(text: &str, offset: usize) -> usize {
    let mut offset = offset.min(text.len());
    while !text.is_char_boundary(offset) {
        offset -= 1;
    }

    offset
}

/// A small xorshift generator: the changes need no good random numbers, only the same ones for
/// the same seed.
pub struct Rng(u64);

impl Rng {
    /// Each worker has its own numbers.
    pub fn new(seed: u64, worker: usize) -> Self {
        let mixed = (seed ^ 0x9E37_79B9_7F4A_7C15).wrapping_add(worker as u64 + 1).wrapping_mul(0xD134_2543_DE82_EF95);

        // The generator stays at 0 when it starts there.
        Self(mixed.max(1))
    }

    /// A number from 0 to `max` - 1.
    pub fn below(&mut self, max: usize) -> usize {
        self.0 ^= self.0 << 13;
        self.0 ^= self.0 >> 7;
        self.0 ^= self.0 << 17;

        (self.0 % max.max(1) as u64) as usize
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    fn corpus() -> Corpus {
        let text = "<?phem\n\nreturn <p class=\"é\">{{ name }} 😀</p>;\n";

        Corpus::new(vec![("A.phem".into(), text.into()), ("B.phem".into(), "<?phem\n".into())])
    }

    #[test]
    fn the_same_seed_breaks_the_files_in_the_same_way() {
        let corpus = corpus();
        let broken = |seed, worker| {
            let mut rng = Rng::new(seed, worker);

            (0..500).map(|_| corpus.broken(&mut rng).1).collect::<Vec<_>>()
        };

        assert_eq!(broken(7, 0), broken(7, 0));
        assert_ne!(broken(7, 0), broken(8, 0));
        assert_ne!(broken(7, 0), broken(7, 1));
    }

    #[test]
    fn floor_does_not_split_a_character() {
        assert_eq!(floor("aé", 2), 1);
        assert_eq!(floor("aé", 9), 3);
    }
}
