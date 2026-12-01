//! The folding ranges of a `.phem` file: the elements, the components and the slot tags, the Twig
//! blocks (`{% for %}` to `{% endfor %}`), the classes, the methods and the functions, the `use`
//! imports, the block comments, and the regions of the PHP code (`// region` to
//! `// endregion`, or `#region`).
//!
//! A range has lines only. The last line of an element, a block or a body (`</ul>`,
//! `{% endfor %}`, `}`) stays visible: the range ends on the line before it. A range on one line
//! does not fold.

use crate::data::TAGS;
use crate::decl::Parsed;
use crate::scanner::Scan;

/// What a range folds.
#[derive(Clone, Copy, Debug, PartialEq)]
pub enum FoldKind {
    /// An element, a Twig block or a body.
    Region,
    Imports,
    Comment,
    /// A region of the PHP code, with its `// endregion` line.
    Marker,
}

/// A range of lines (from 0) to fold.
#[derive(Clone, Copy, Debug, PartialEq)]
pub struct Fold {
    pub start: u32,
    pub end: u32,
    pub kind: FoldKind,
}

/// The folding ranges of a text, in the order of their start lines.
pub fn folding_ranges(text: &str, parsed: &Parsed, scan: &Scan) -> Vec<Fold> {
    let lines = Lines::new(text);

    let mut spans: Vec<(usize, usize, FoldKind)> = Vec::new();

    // The elements: from the open tag to the line before the closing tag.
    spans.extend(scan.pairs.iter().map(|p| (p.open.0, p.close.0, FoldKind::Region)));
    spans.extend(twig_blocks(text, &scan.delimiters).into_iter().map(|(start, end)| (start, end, FoldKind::Region)));
    spans.extend(bodies(text, parsed).into_iter().map(|(start, end)| (start, end, FoldKind::Region)));

    let mut folds: Vec<Fold> = spans
        .into_iter()
        .map(|(start, close, kind)| Fold { start: lines.of(start), end: lines.of(close).saturating_sub(1), kind })
        .collect();

    // The imports and the comments: their last line folds too.
    let imports = imports(text, parsed).into_iter().map(|r| (r, FoldKind::Imports));
    let comments = scan.comments.iter().map(|&r| (r, FoldKind::Comment));
    let whole = imports.chain(comments).chain(markers(text).into_iter().map(|r| (r, FoldKind::Marker)));
    folds.extend(whole.map(|((start, end), kind)| Fold { start: lines.of(start), end: lines.of(end.saturating_sub(1)), kind }));

    folds.retain(|f| f.end > f.start);
    folds.sort_by_key(|f| (f.start, std::cmp::Reverse(f.end)));
    folds.dedup_by_key(|f| (f.start, f.end));
    folds
}

/// The Twig blocks: the offset of the `{%` of the open tag and of the `{%` of its end tag. An end
/// tag closes the last open tag with this end tag, and the open tags after it have no end.
fn twig_blocks(text: &str, delimiters: &[(usize, usize)]) -> Vec<(usize, usize)> {
    let mut open: Vec<(&str, usize)> = Vec::new();
    let mut blocks = Vec::new();
    for &(start, end) in delimiters {
        if !text[start..].starts_with("{%") {
            continue;
        }

        let name = tag_name(&text[end..]);
        if let Some(&(_, _, _, Some(end_tag))) = TAGS.iter().find(|t| t.0 == name) {
            if !is_short_block(name, &text[end..]) {
                open.push((end_tag, start));
            }

            continue;
        }

        if let Some(i) = open.iter().rposition(|(end_tag, _)| *end_tag == name) {
            blocks.push((open[i].1, start));
            open.truncate(i);
        }
    }

    blocks
}

/// True for the short form of a block, which has no end tag: `{% block title 'Home' %}`. `rest`
/// is the text after the `{%`.
fn is_short_block(name: &str, rest: &str) -> bool {
    if name != "block" {
        return false;
    }

    let args = rest.trim_start_matches(['-', '~']).trim_start()[name.len()..].trim_start();
    let args = &args[..args.find("%}").unwrap_or(args.len())];
    let after_name = args.trim_start_matches(|c: char| c.is_ascii_alphanumeric() || c == '_');

    !after_name.trim().trim_end_matches(['-', '~']).trim().is_empty()
}

/// The name of a Twig tag, after its `{%`: `for` in `{%- for item in items %}`.
fn tag_name(rest: &str) -> &str {
    let rest = rest.trim_start_matches(['-', '~']).trim_start();
    let len = rest.find(|c: char| !(c.is_ascii_alphanumeric() || c == '_')).unwrap_or(rest.len());

    &rest[..len]
}

/// The closed bodies of the classes, the methods and the functions: the offset of the `{` and of
/// the `}`.
fn bodies(text: &str, parsed: &Parsed) -> Vec<(usize, usize)> {
    let classes = parsed.classes.iter().filter_map(|c| Some((c.body_start?, c.end)));
    let methods = parsed.classes.iter().flat_map(|c| &c.methods).filter_map(|m| m.body);
    let functions = parsed.functions.iter().filter_map(|f| f.body);

    classes.chain(methods).chain(functions).filter(|&(_, end)| text[..end].ends_with('}')).map(|(start, end)| (start, end - 1)).collect()
}

/// The regions of the PHP code: from a `// region` or `#region` line to its `// endregion` or
/// `#endregion` line, as in the PHP language of the editors.
fn markers(text: &str) -> Vec<(usize, usize)> {
    let mut open: Vec<usize> = Vec::new();
    let mut regions = Vec::new();
    let mut start = 0;
    for line in text.split_inclusive('\n') {
        let comment = line.trim_start();
        let word = comment.strip_prefix("//").or_else(|| comment.strip_prefix('#')).map(|w| w.trim_start());
        let name = word.map(|w| &w[..w.find(|c: char| !c.is_ascii_alphanumeric()).unwrap_or(w.len())]);
        match name {
            Some("region") => open.push(start),
            Some("endregion") => regions.extend(open.pop().map(|s| (s, start + line.trim_end().len()))),
            _ => {}
        }

        start += line.len();
    }

    regions
}

/// The groups of `use` imports, each with only blank space between two imports.
fn imports(text: &str, parsed: &Parsed) -> Vec<(usize, usize)> {
    let mut groups: Vec<(usize, usize)> = Vec::new();
    for u in &parsed.uses {
        match groups.last_mut() {
            Some(last) if text[last.1..u.start].trim().is_empty() => last.1 = u.end,
            _ => groups.push((u.start, u.end)),
        }
    }

    groups
}

/// The offsets of the starts of the lines of a text.
struct Lines(Vec<usize>);

impl Lines {
    fn new(text: &str) -> Self {
        Lines(std::iter::once(0).chain(text.match_indices('\n').map(|(i, _)| i + 1)).collect())
    }

    /// The line (from 0) of an offset.
    fn of(&self, offset: usize) -> u32 {
        (self.0.partition_point(|&start| start <= offset) - 1) as u32
    }
}

#[cfg(test)]
mod tests {
    use super::{folding_ranges, FoldKind};
    use crate::decl::parse;
    use crate::scanner::scan;

    /// The folds of a text, as `start-end` (lines from 1), with the kind of a fold that is not a
    /// region.
    fn folds(text: &str) -> Vec<String> {
        folding_ranges(text, &parse(text), &scan(text))
            .iter()
            .map(|f| {
                let kind = match f.kind {
                    FoldKind::Region => "",
                    FoldKind::Imports => " imports",
                    FoldKind::Comment => " comment",
                    FoldKind::Marker => " region",
                };

                format!("{}-{}{kind}", f.start + 1, f.end + 1)
            })
            .collect()
    }

    const PAGE: &str = r"<?phem
namespace App\Ui;

use Phem\Attribute\{Page, State};
use function App\Ui\Common\Layout;

/**
 * The team page.
 */
#[Page('/team')]
final class TeamPage
{
    public function render(): Node
    {
        return (
            <Layout>
                <ul>
                    {% for member in members %}
                        <li>{{ member.name }}</li>
                    {% endfor %}
                </ul>
            </Layout>
        );
    }
}
";

    #[test]
    fn folds_the_imports_the_comments_the_bodies_the_elements_and_the_twig_blocks() {
        assert_eq!(folds(PAGE), ["4-5 imports", "7-9 comment", "12-24", "14-23", "16-21", "17-20", "18-19"]);
    }

    #[test]
    fn folds_a_function_component_and_its_slot_tags() {
        let text = "<?phem\nfunction Card(): Node\n{\n    return (\n        <Layout>\n            <Layout.footer>\n                <p>a</p>\n            </Layout.footer>\n        </Layout>\n    );\n}\n";
        assert_eq!(folds(text), ["3-10", "5-8", "6-7"]);
    }

    #[test]
    fn a_range_on_one_line_or_two_lines_without_content_does_not_fold() {
        // `<p>` closes on its line, and `<ul>` closes on the next line: no line to hide.
        let text = "<?phem\nfunction A(): Node\n{\n    return <div><p>a</p><ul>\n    </ul></div>;\n}\n";
        assert_eq!(folds(text), ["3-5"]);
    }

    #[test]
    fn folds_the_twig_blocks_with_whitespace_control_and_else() {
        let text = "<?phem\nfunction A(): Node\n{\n    return <div>\n        {%- if a -%}\n            <p>a</p>\n        {%~ else %}\n            <p>b</p>\n        {%- endif -%}\n    </div>;\n}\n";
        assert_eq!(folds(text), ["3-10", "4-9", "5-8"]);
    }

    #[test]
    fn a_twig_tag_without_its_end_tag_does_not_fold() {
        // `{% block title 'x' %}` has no end tag, and `{% set %}` has none.
        let text = "<?phem\nfunction A(): Node\n{\n    return <div>\n        {% for a in b %}\n            {% block title 'x' %}\n            {% set c = 1 %}\n            <p>{{ c }}</p>\n        {% endfor %}\n    </div>;\n}\n";
        assert_eq!(folds(text), ["3-10", "4-9", "5-8"]);
    }

    #[test]
    fn a_short_block_does_not_take_the_end_tag_of_its_block() {
        let text = "<?phem\nfunction A(): Node\n{\n    return <div>\n        {% block body -%}\n            {% block title 'x' %}\n            <p>a</p>\n        {%- endblock %}\n    </div>;\n}\n";
        assert_eq!(folds(text), ["3-9", "4-8", "5-7"]);
    }

    #[test]
    fn folds_the_markup_and_the_php_comments() {
        let text = "<?phem\n/* a\n   b */\nfunction A(): Node\n{\n    // c\n    // d\n    return <div>\n        {# e\n           f #}\n        <!-- g\n             h -->\n    </div>;\n}\n";
        assert_eq!(folds(text), ["2-3 comment", "5-13", "8-12", "9-10 comment", "11-12 comment"]);
    }

    #[test]
    fn the_imports_with_code_between_them_are_two_groups() {
        let text = "<?phem\nnamespace App;\n\nuse A\\B;\nuse A\\C;\n\nuse A\\D;\nconst X = 1;\nuse A\\E;\nuse A\\{F,\n    G};\n";
        assert_eq!(folds(text), ["4-7 imports", "9-11 imports"]);
    }

    #[test]
    fn an_incomplete_file_folds_only_its_closed_parts() {
        let text = "<?phem\nfunction A(): Node\n{\n    return <div>\n        <ul>\n            <li>a</li>\n        </ul>\n        {% for a in b %}\n            <p>\n";
        assert_eq!(folds(text), ["5-6"]);
    }

    #[test]
    fn folds_the_regions_of_the_php_code() {
        // `#[Page]` is an attribute, and `// regions` is not a marker.
        let text = "<?phem\nfinal class A\n{\n    // region Props\n    #region State\n    public int $a = 0;\n    #endregion\n    // regions\n    public int $b = 0;\n    //endregion\n}\n#[Page('/a')]\n";
        assert_eq!(folds(text), ["3-10", "4-10 region", "5-7 region"]);
    }
}
