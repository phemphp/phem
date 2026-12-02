//! The translation messages of the app: the files of the translation directory (`translations/`,
//! or `framework.translator.default_path`) in the formats of the Symfony translator: YAML, XLIFF,
//! PHP and JSON. The name of a file gives its domain and its locale: `messages.en.yaml`,
//! `admin+intl-icu.fr.xlf`. The server cannot run `bin/console`, so the messages of the bundles
//! (`validators`, `security`) are not there.

use crate::php_value::{list, string, Reader, Value};
use crate::yaml;
use regex::Regex;
use std::cell::RefCell;
use std::collections::BTreeMap;
use std::path::{Path, PathBuf};
use std::rc::Rc;
use std::sync::LazyLock;
use std::time::SystemTime;
use walkdir::WalkDir;

/// The config files that can set the default locale and the translation directory.
const CONFIG: &[&str] = &["config/packages/translation.yaml", "config/packages/framework.yaml"];

/// A translation key of a domain, with its text in each locale. The default locale comes first,
/// then the other locales in alphabetical order.
#[derive(Debug, PartialEq)]
pub struct Message {
    pub domain: String,
    pub key: String,
    pub texts: Vec<Text>,
}

#[derive(Debug, PartialEq)]
pub struct Text {
    pub locale: String,
    pub text: String,
    pub file: PathBuf,
}

impl Message {
    /// The text of the default locale, or of the first locale that has the key.
    pub fn text(&self) -> &Text {
        &self.texts[0]
    }
}

/// The messages of the app, sorted by domain and key.
#[derive(Debug, Default)]
pub struct Catalog {
    pub messages: Vec<Message>,
}

type Stamp = (PathBuf, SystemTime, u64);

/// The messages of the translation files. The cache keeps them until a file, or a config file,
/// changes, is added or is removed.
#[derive(Default)]
pub struct Translations {
    root: PathBuf,
    cache: RefCell<Option<(Vec<Stamp>, Rc<Catalog>)>>,
}

impl Translations {
    pub fn new(root: &Path) -> Self {
        Translations { root: root.to_path_buf(), cache: RefCell::new(None) }
    }

    pub fn catalog(&self) -> Rc<Catalog> {
        let config: Vec<(String, String)> = CONFIG.iter().filter_map(|f| std::fs::read_to_string(self.root.join(f)).ok()).flat_map(|text| yaml::flatten(&text)).collect();
        let setting = |key: &str| config.iter().find(|(k, _)| k == key).map(|(_, v)| v.as_str());
        let locale = setting("framework.default_locale").unwrap_or("en").to_string();
        let dir = setting("framework.translator.default_path").map_or_else(|| self.root.join("translations"), |p| self.path(p));

        let files = files(&dir);
        let stamps: Vec<Stamp> = CONFIG.iter().map(|f| self.root.join(f)).chain(files.iter().map(|f| f.path.clone())).filter_map(|p| stamp(&p)).collect();
        if let Some((s, catalog)) = self.cache.borrow().as_ref() {
            if *s == stamps {
                return catalog.clone();
            }
        }

        let catalog = Rc::new(build(&files, &locale));
        *self.cache.borrow_mut() = Some((stamps, catalog.clone()));

        catalog
    }

    /// A path of the config: `%kernel.project_dir%` is the root of the project.
    fn path(&self, value: &str) -> PathBuf {
        let value = value.replace("%kernel.project_dir%", &self.root.to_string_lossy());

        self.root.join(value)
    }
}

fn stamp(path: &Path) -> Option<Stamp> {
    let meta = std::fs::metadata(path).ok()?;

    Some((path.to_path_buf(), meta.modified().ok()?, meta.len()))
}

/// A translation file.
#[derive(Debug, PartialEq)]
struct File {
    path: PathBuf,
    domain: String,
    locale: String,
}

/// The translation files of a directory and of its subdirectories, sorted by path.
fn files(dir: &Path) -> Vec<File> {
    let mut files: Vec<File> = WalkDir::new(dir)
        .follow_links(true)
        .into_iter()
        .filter_map(Result::ok)
        .filter(|e| e.file_type().is_file())
        .filter_map(|e| {
            let (domain, locale) = name_parts(e.file_name().to_str()?)?;
            Some(File { path: e.into_path(), domain, locale })
        })
        .collect();

    files.sort_by(|a, b| a.path.cmp(&b.path));

    files
}

/// The domain and the locale of a file name `domain.locale.format`. A domain of the ICU format
/// ends with `+intl-icu`.
fn name_parts(name: &str) -> Option<(String, String)> {
    let parts: Vec<&str> = name.split('.').collect();
    let [domain, locale, format] = parts[..] else { return None };
    if domain.is_empty() || locale.is_empty() || !matches!(format, "yaml" | "yml" | "xlf" | "xliff" | "php" | "json") {
        return None;
    }

    Some((domain.strip_suffix("+intl-icu").unwrap_or(domain).to_string(), locale.to_string()))
}

fn build(files: &[File], locale: &str) -> Catalog {
    let mut messages: BTreeMap<(String, String), Vec<Text>> = BTreeMap::new();
    for file in files {
        let Ok(content) = std::fs::read_to_string(&file.path) else { continue };

        for (key, text) in pairs(&file.path, &content) {
            let texts = messages.entry((file.domain.clone(), key)).or_default();
            if !texts.iter().any(|t| t.locale == file.locale) {
                texts.push(Text { locale: file.locale.clone(), text, file: file.path.clone() });
            }
        }
    }

    let messages = messages
        .into_iter()
        .map(|((domain, key), mut texts)| {
            texts.sort_by(|a, b| (a.locale != locale, &a.locale).cmp(&(b.locale != locale, &b.locale)));
            Message { domain, key, texts }
        })
        .collect();

    Catalog { messages }
}

/// The keys and the texts of the content of a translation file.
fn pairs(path: &Path, content: &str) -> Vec<(String, String)> {
    match path.extension().and_then(|e| e.to_str()) {
        Some("yaml" | "yml") => yaml::flatten(content),
        Some("xlf" | "xliff") => xliff(content),
        Some("php") => php(content),
        Some("json") => json(content),
        _ => vec![],
    }
}

macro_rules! re {
    ($name:ident, $re:expr) => {
        static $name: LazyLock<Regex> = LazyLock::new(|| Regex::new($re).unwrap());
    };
}

// A unit with its text, or a self-closing unit (its attributes end with `/`).
re!(TRANS_UNIT, r"(?s)<(trans-unit|unit)\b((?:[^>/]|/[^>])*)>(.*?)</(?:trans-unit|unit)>|<(?:trans-unit|unit)\b[^>]*/>");
re!(XML_ATTR, r#"([\w:-]+)\s*=\s*(?:"([^"]*)"|'([^']*)')"#);
re!(SOURCE, r"(?s)<source\b[^>]*>(.*?)</source>");
re!(TARGET, r"(?s)<target\b[^>]*>(.*?)</target>");
re!(CDATA, r"(?s)<!\[CDATA\[(.*?)\]\]>");
re!(PHP_RETURN, r"\breturn\b");
re!(CHAR_REF, r"&#(?:x([0-9A-Fa-f]+)|([0-9]+));");

/// The units of an XLIFF 1.2 file (`<trans-unit resname="key">`) or of an XLIFF 2.0 file
/// (`<unit name="key">`). A unit with no name has its source as the key. The text is the target,
/// or the source.
fn xliff(content: &str) -> Vec<(String, String)> {
    TRANS_UNIT
        .captures_iter(content)
        .filter_map(|c| {
            // A self-closing unit has no text.
            c.get(1)?;

            let name_attr = if &c[1] == "trans-unit" { "resname" } else { "name" };
            let name = XML_ATTR.captures_iter(&c[2]).find(|a| &a[1] == name_attr).and_then(|a| a.get(2).or(a.get(3))).map(|v| xml_text(v.as_str()));
            let source = SOURCE.captures(&c[3]).map(|s| xml_text(&s[1]));
            let target = TARGET.captures(&c[3]).map(|t| xml_text(&t[1]));

            let key = name.filter(|n| !n.is_empty()).or(source.clone())?;
            let text = target.or(source).unwrap_or_default();

            Some((key, text))
        })
        .collect()
}

/// The text of an XML value: no CDATA section, no character reference (`&#39;`, `&#x27;`) and no
/// entity.
fn xml_text(value: &str) -> String {
    let value = CDATA.replace_all(value, "$1");
    let value = CHAR_REF.replace_all(&value, |c: &regex::Captures| {
        let code = match (c.get(1), c.get(2)) {
            (Some(hex), _) => u32::from_str_radix(hex.as_str(), 16).ok(),
            (_, Some(dec)) => dec.as_str().parse().ok(),
            _ => None,
        };

        code.and_then(char::from_u32).map_or_else(|| c[0].to_string(), String::from)
    });

    value.replace("&lt;", "<").replace("&gt;", ">").replace("&quot;", "\"").replace("&apos;", "'").replace("&amp;", "&").trim().to_string()
}

/// The array that a PHP file returns. The keys of the nested arrays join with `.`. The word
/// `return` can also be in a comment (`@return array`), so the first `return` with an array
/// counts.
fn php(content: &str) -> Vec<(String, String)> {
    let found = PHP_RETURN.find_iter(content).find_map(|m| Reader::new(&content[m.end()..]).value().filter(|v| matches!(v, Value::List(_))));
    let Some(value) = found else { return vec![] };

    let mut out = vec![];
    php_pairs(&value, "", &mut out);

    out
}

fn php_pairs(value: &Value, prefix: &str, out: &mut Vec<(String, String)>) {
    for (key, item) in list(value).unwrap_or_default() {
        let Some(key) = key else { continue };

        let key = if prefix.is_empty() { key.clone() } else { format!("{prefix}.{key}") };

        match item {
            Value::List(_) => php_pairs(item, &key, out),
            _ => out.extend(string(item).map(|text| (key, text.to_string()))),
        }
    }
}

/// The object of a JSON file. The keys of the nested objects join with `.`.
fn json(content: &str) -> Vec<(String, String)> {
    let Ok(value) = serde_json::from_str::<serde_json::Value>(content) else { return vec![] };

    let mut out = vec![];
    json_pairs(&value, "", &mut out);

    out
}

fn json_pairs(value: &serde_json::Value, prefix: &str, out: &mut Vec<(String, String)>) {
    let Some(object) = value.as_object() else { return };

    for (key, item) in object {
        let key = if prefix.is_empty() { key.clone() } else { format!("{prefix}.{key}") };

        match item {
            serde_json::Value::Object(_) => json_pairs(item, &key, out),
            serde_json::Value::String(text) => out.push((key, text.clone())),
            _ => {}
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::tests::temp_dir;

    fn p(k: &str, v: &str) -> (String, String) {
        (k.to_string(), v.to_string())
    }

    fn write(root: &Path, name: &str, content: &str) {
        let path = root.join(name);
        std::fs::create_dir_all(path.parent().unwrap()).unwrap();
        std::fs::write(path, content).unwrap();
    }

    #[test]
    fn name_parts_give_the_domain_and_the_locale() {
        assert_eq!(name_parts("messages.en.yaml"), Some(("messages".into(), "en".into())));
        assert_eq!(name_parts("admin+intl-icu.fr_FR.xlf"), Some(("admin".into(), "fr_FR".into())));
        assert_eq!(name_parts("messages.yaml"), None);
        assert_eq!(name_parts("messages.en.txt"), None);
        assert_eq!(name_parts("a.b.en.yaml"), None);
    }

    #[test]
    fn xliff_reads_the_units_of_both_versions() {
        let v12 = r#"<?xml version="1.0"?>
<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">
  <file source-language="en" datatype="plaintext" original="file.ext">
    <body>
      <trans-unit id="1" resname="cart.empty">
        <source>cart.empty</source>
        <target>Your cart is &lt;b&gt;empty&lt;/b&gt;</target>
      </trans-unit>
      <trans-unit id="2">
        <source>Hello</source>
        <target><![CDATA[Bonjour & bienvenue]]></target>
      </trans-unit>
    </body>
  </file>
</xliff>"#;
        assert_eq!(xliff(v12), [p("cart.empty", "Your cart is <b>empty</b>"), p("Hello", "Bonjour & bienvenue")]);

        let v20 = r#"<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en">
  <file id="messages.en">
    <unit id="a1" name='user.name'>
      <segment><source>user.name</source><target>Name</target></segment>
    </unit>
    <unit id="a2"><segment><source>Only source</source></segment></unit>
  </file>
</xliff>"#;
        assert_eq!(xliff(v20), [p("user.name", "Name"), p("Only source", "Only source")]);
    }

    #[test]
    fn xliff_decodes_the_character_references() {
        let unit = "<trans-unit id=\"1\"><source>It&#39;s &#x263A; &amp;#39;</source></trans-unit>";
        assert_eq!(xliff(unit), [p("It's ☺ &#39;", "It's ☺ &#39;")]);
    }

    #[test]
    fn xliff_skips_a_self_closing_unit() {
        let units = "<trans-unit id=\"1\" resname=\"a\"/>\n<trans-unit id=\"2\" resname=\"b\"><source>b</source><target>B</target></trans-unit>";
        assert_eq!(xliff(units), [p("b", "B")]);
    }

    #[test]
    fn php_reads_the_nested_arrays() {
        let code = "<?php\n\n// The messages.\nreturn [\n    'cart' => ['empty' => 'Empty', 'total' => \"Total\"],\n    'flat.key' => 'Flat',\n    0 => 'skipped',\n];\n";
        assert_eq!(php(code), [p("cart.empty", "Empty"), p("cart.total", "Total"), p("flat.key", "Flat")]);
        assert_eq!(php("<?php\nreturn array('a' => array('b' => 'B'));\n"), [p("a.b", "B")]);
        assert!(php("<?php\n$x = 1;\n").is_empty());
        assert_eq!(php("<?php\n\n/**\n * @return array<string, string>\n */\n// We return the messages.\nreturn ['a' => 'A'];\n"), [p("a", "A")], "`return` in a comment");
    }

    #[test]
    fn json_reads_the_nested_objects() {
        assert_eq!(json(r#"{"cart": {"empty": "Empty"}, "n": 1, "flat": "Flat"}"#), [p("cart.empty", "Empty"), p("flat", "Flat")]);
        assert!(json("not json").is_empty());
    }

    #[test]
    fn catalog_merges_the_locales_with_the_default_locale_first() {
        let root = temp_dir();
        write(&root, "config/packages/translation.yaml", "framework:\n    default_locale: fr\n    translator:\n        default_path: '%kernel.project_dir%/i18n'\n");
        write(&root, "i18n/messages.en.yaml", "cart:\n    empty: Empty\nonly_en: English\n");
        write(&root, "i18n/messages+intl-icu.fr.yaml", "cart:\n    empty: Vide\n");
        write(&root, "i18n/admin/admin.en.json", r#"{"title": "Admin"}"#);
        write(&root, "translations/messages.en.yaml", "ignored: The default path is not used\n");

        let catalog = Translations::new(&root).catalog();
        let keys: Vec<_> = catalog.messages.iter().map(|m| (m.domain.as_str(), m.key.as_str(), m.text().locale.as_str(), m.text().text.as_str())).collect();
        assert_eq!(keys, [("admin", "title", "en", "Admin"), ("messages", "cart.empty", "fr", "Vide"), ("messages", "only_en", "en", "English")]);
        assert_eq!(catalog.messages[1].texts[1].text, "Empty");
        assert_eq!(catalog.messages[1].text().file, root.join("i18n/messages+intl-icu.fr.yaml"));
    }

    #[test]
    fn catalog_reads_the_files_again_after_a_change() {
        let root = temp_dir();
        write(&root, "translations/messages.en.yaml", "one: One\n");
        let translations = Translations::new(&root);
        let keys = |t: &Translations| t.catalog().messages.iter().map(|m| m.key.clone()).collect::<Vec<_>>();
        assert_eq!(keys(&translations), ["one"]);

        write(&root, "translations/messages.de.yaml", "two: Zwei\n");
        assert_eq!(keys(&translations), ["one", "two"], "a new file");

        std::fs::remove_file(root.join("translations/messages.en.yaml")).unwrap();
        assert_eq!(keys(&translations), ["two"], "a removed file");
    }
}
