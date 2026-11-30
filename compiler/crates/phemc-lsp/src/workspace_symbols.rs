//! The symbols of the workspace (`workspace/symbol`): the components and the pages of the `.phem`
//! files, and the paths of the pages. A query finds a page by its name or by its path.

use crate::decl::{ComponentKind, Parsed};
use crate::project::routes_of;
use std::path::{Path, PathBuf};

#[derive(Clone, Copy, Debug, PartialEq, Eq, PartialOrd, Ord)]
pub enum WorkspaceKind {
    Class,
    Function,
    /// The path of a page.
    Route,
}

#[derive(Clone, Debug, PartialEq, Eq)]
pub struct WorkspaceSymbol {
    pub name: String,
    pub kind: WorkspaceKind,
    /// The paths of a page, the namespace of a component, or the name of the page of a path.
    pub container: String,
    pub file: PathBuf,
    /// The declaration, in bytes of the file.
    pub range: (usize, usize),
}

/// The symbols of the `.phem` files that match the query. An empty query matches all.
pub fn workspace_symbols<'a>(files: impl IntoIterator<Item = (&'a Path, &'a Parsed)>, query: &str) -> Vec<WorkspaceSymbol> {
    let mut list = Vec::new();
    for (file, parsed) in files {
        let routes = routes_of(parsed, file);
        for component in &parsed.components {
            let Some(offset) = component.offset else { continue };

            let range = component.span.unwrap_or((offset, offset + component.name.len()));
            let paths: Vec<&str> = routes.iter().filter(|r| r.fqn == component.fqn && !r.path.is_empty()).map(|r| r.path.as_str()).collect();
            let kind = match component.kind {
                ComponentKind::Class => WorkspaceKind::Class,
                ComponentKind::Function => WorkspaceKind::Function,
            };

            if matches(&component.name, query) {
                let container = if paths.is_empty() { namespace(&component.fqn) } else { paths.join(", ") };
                list.push(WorkspaceSymbol { name: component.name.clone(), kind, container, file: file.to_path_buf(), range });
            }

            for path in paths.into_iter().filter(|p| matches(p, query)) {
                list.push(WorkspaceSymbol { name: path.to_string(), kind: WorkspaceKind::Route, container: component.name.clone(), file: file.to_path_buf(), range });
            }
        }
    }

    list
}

fn namespace(fqn: &str) -> String {
    fqn.rsplit_once('\\').map_or(String::new(), |(ns, _)| ns.to_string())
}

/// The characters of the query are in the name, in their order, with no case (`tp` matches
/// `TeamPage`).
fn matches(name: &str, query: &str) -> bool {
    let mut chars = name.chars().flat_map(char::to_lowercase);

    query.chars().filter(|c| !c.is_whitespace()).flat_map(char::to_lowercase).all(|q| chars.any(|c| c == q))
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::decl::parse;

    const TEAM: &str = r"<?phem
namespace App\Ui;

use Phem\Attribute\Page;

#[Page('/team')]
#[Page('/about/team', name: 'about_team')]
class TeamPage
{
    public function render()
    {
        return <h1>Team</h1>;
    }
}
";

    const CARD: &str = r"<?phem
namespace App\Ui\Common;

use Phem\Attribute\Component;

#[Component]
function TeamCard(string $name)
{
    return <p>{{ name }}</p>;
}

function helper(): string
{
    return '';
}
";

    fn find(query: &str) -> Vec<(String, WorkspaceKind, String)> {
        let (team, card) = (parse(TEAM), parse(CARD));
        let files = [(Path::new("/app/src/Ui/TeamPage.phem"), &team), (Path::new("/app/src/Ui/Common/TeamCard.phem"), &card)];

        workspace_symbols(files, query).into_iter().map(|s| (s.name, s.kind, s.container)).collect()
    }

    fn found(name: &str, kind: WorkspaceKind, container: &str) -> (String, WorkspaceKind, String) {
        (name.to_string(), kind, container.to_string())
    }

    #[test]
    fn a_query_finds_the_components_and_the_pages_by_their_name() {
        assert_eq!(
            find("team"),
            [
                found("TeamPage", WorkspaceKind::Class, "/team, /about/team"),
                found("/team", WorkspaceKind::Route, "TeamPage"),
                found("/about/team", WorkspaceKind::Route, "TeamPage"),
                found("TeamCard", WorkspaceKind::Function, "App\\Ui\\Common"),
            ]
        );
        assert_eq!(find("TP"), [found("TeamPage", WorkspaceKind::Class, "/team, /about/team")]);
    }

    #[test]
    fn a_query_finds_a_page_by_its_path() {
        assert_eq!(find("/team"), [found("/team", WorkspaceKind::Route, "TeamPage"), found("/about/team", WorkspaceKind::Route, "TeamPage")]);
        assert_eq!(find("/about"), [found("/about/team", WorkspaceKind::Route, "TeamPage")]);
    }

    #[test]
    fn an_empty_query_finds_all_the_components_and_no_other_function() {
        let names: Vec<String> = find("").into_iter().map(|(n, _, _)| n).collect();

        assert_eq!(names, ["TeamPage", "/team", "/about/team", "TeamCard"]);
        assert!(find("helper").is_empty());
    }

    #[test]
    fn the_range_is_the_declaration() {
        let parsed = parse(CARD);
        let symbols = workspace_symbols([(Path::new("/app/src/Ui/Common/TeamCard.phem"), &parsed)], "card");
        let (start, end) = symbols[0].range;

        assert!(CARD[start..end].starts_with("function TeamCard(string $name)"), "{}", &CARD[start..end]);
    }
}
