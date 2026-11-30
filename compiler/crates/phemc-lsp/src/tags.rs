//! The tag editing: the linked edit of the names of a tag pair, and the closing tag to add after
//! the user types the `>` of an open tag.

use crate::scanner::{scan, Context};
use phemc_syntax::markup::{is_component_name, VOID_ELEMENTS};

/// The characters of a tag name, for the linked edit. A fragment (`<>`) has no name.
pub const TAG_NAME_PATTERN: &str = r"[A-Za-z_][\w.:\\-]*";

/// The byte ranges of the names of the open tag and of the closing tag at `offset`: the cursor is
/// in one of the two names, or at their start or end. `None` for a self-closing tag, a tag with no
/// closing tag, or two different names.
pub fn linked_names(text: &str, offset: usize) -> Option<[(usize, usize); 2]> {
    let within = |(start, end): (usize, usize)| start <= offset && offset <= end;

    scan(text).pairs.into_iter().find(|p| within(p.open) || within(p.close)).map(|p| [p.open, p.close])
}

/// The closing tag to add at `offset`, when the text before `offset` ends with the `>` of an open
/// tag: `</div>` after `<div>`, `</Card.footer>` after `<Card.footer>`, `</>` after `<>`. A void
/// element (`<br>`) has no closing tag: it must be self-closed.
pub fn closing_tag(text: &str, offset: usize) -> Option<String> {
    let scanned = scan(text.get(..offset)?);
    if !matches!(scanned.context, Some(Context::Text | Context::Raw)) {
        return None;
    }

    let element = scanned.elements.last().filter(|e| e.end == Some(offset))?;
    if !is_component_name(&element.name) && VOID_ELEMENTS.contains(&element.name.to_lowercase().as_str()) {
        return None;
    }

    Some(format!("</{}>", element.name))
}

#[cfg(test)]
mod tests {
    use super::*;

    /// The text without the `|`, and the offset of the `|`.
    fn at(text: &str) -> (String, usize) {
        let offset = text.find('|').unwrap();

        (text.replacen('|', "", 1), offset)
    }

    fn linked(text: &str) -> Option<[String; 2]> {
        let (text, offset) = at(text);

        linked_names(&text, offset).map(|ranges| ranges.map(|(s, e)| format!("{}@{s}", &text[s..e])))
    }

    fn closing(text: &str) -> Option<String> {
        let (text, offset) = at(text);

        closing_tag(&text, offset)
    }

    #[test]
    fn links_the_names_of_a_tag_pair() {
        let page = "<?phem\nreturn <div><p>a</p><|p>b</p></div>;";
        assert_eq!(linked(page), Some(["p@28".into(), "p@33".into()]));
        assert_eq!(linked("<?phem\nreturn <di|v><p>a</p></div>;"), Some(["div@15".into(), "div@29".into()]));
        assert_eq!(linked("<?phem\nreturn <div><p>a</p></div|>;"), Some(["div@15".into(), "div@29".into()]));

        // A component, a slot, and a nested markup literal in Twig code.
        assert_eq!(linked("<?phem\nreturn <Card><Card.foo|ter>a</Card.footer></Card>;"), Some(["Card.footer@21".into(), "Card.footer@36".into()]));
        assert_eq!(linked("<?phem\nreturn <ul>{{ ok ? <l|i>a</li> : '' }}</ul>;"), Some(["li@27".into(), "li@33".into()]));

        // The tag of a raw element.
        assert_eq!(linked("<?phem\nreturn <sty|le>a > b {}</style>;"), Some(["style@15".into(), "style@31".into()]));
    }

    #[test]
    fn links_no_names_out_of_a_tag_pair() {
        assert_eq!(linked("<?phem\nreturn <div>a|</div>;"), None);
        assert_eq!(linked("<?phem\nreturn <div><br| /></div>;"), None);
        assert_eq!(linked("<?phem\nreturn <div>{{ a| }}</div>;"), None);
        assert_eq!(linked("<?phem\nreturn <div><|p>a</div>;"), None);
        assert_eq!(linked("<?phem\nreturn <|>a</>;"), None);
        assert_eq!(linked("<?phem\n$a = $b <| $c;"), None);
    }

    #[test]
    fn closes_the_open_tag_that_the_user_typed() {
        assert_eq!(closing("<?phem\nreturn <div>|"), Some("</div>".into()));
        assert_eq!(closing("<?phem\nreturn <div className=\"a\">|\n"), Some("</div>".into()));
        assert_eq!(closing("<?phem\nreturn <Card>|"), Some("</Card>".into()));
        assert_eq!(closing("<?phem\nreturn <Card><Card.footer>|</Card>;"), Some("</Card.footer>".into()));
        assert_eq!(closing("<?phem\nreturn <>|"), Some("</>".into()));
        assert_eq!(closing("<?phem\nreturn <div a={{ b }} c=\"d > e\">|"), Some("</div>".into()));
        assert_eq!(closing("<?phem\nreturn <ul>{% for i in items %}<li>|"), Some("</li>".into()));
        assert_eq!(closing("<?phem\nreturn <script>|"), Some("</script>".into()));
    }

    #[test]
    fn adds_no_closing_tag_out_of_an_open_tag() {
        assert_eq!(closing("<?phem\n$a->|"), None);
        assert_eq!(closing("<?phem\nif ($a >| $b) {}"), None);
        assert_eq!(closing("<?phem\nreturn <br />|"), None);
        assert_eq!(closing("<?phem\nreturn <div><input type=\"text\">|"), None);
        assert_eq!(closing("<?phem\nreturn <div></div>|"), None);
        assert_eq!(closing("<?phem\nreturn <div a=\"b >|\""), None);
        assert_eq!(closing("<?phem\nreturn <div a={{ b >| 1 }}"), None);
        assert_eq!(closing("<?phem\nreturn <div>{{ b >| 1 }}"), None);
        assert_eq!(closing("<?phem\nreturn <div><!-- a >|"), None);
        assert_eq!(closing("<?phem\nreturn <script>if (a >| b)"), None);
        assert_eq!(closing("<?phem\n// <div>|"), None);
        assert_eq!(closing("<?phem\n$a = '<div>|"), None);
        assert_eq!(closing("<?phem\nreturn <div>a|"), None);
    }
}
