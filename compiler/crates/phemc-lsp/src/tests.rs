//! The tests of the completion, the definition, the hover, and the references, on a fixture
//! project.

use crate::asset_call::unknown_assets;
use crate::classes::{Index, Source};
use crate::complete::{complete, Item, ItemKind};
use crate::highlight::highlights;
use crate::imports::Insert;
use crate::project::Project;
use crate::references::{counted, target_at, Usages};
use crate::resolve::{symbol_at, Symbol};
use crate::semantic_tokens::{semantic_tokens, DEFAULT_LIBRARY, READONLY};
use std::path::{Path, PathBuf};
use std::sync::atomic::{AtomicUsize, Ordering};
use std::sync::OnceLock;

/// A new, empty temporary directory.
pub fn temp_dir() -> PathBuf {
    static COUNTER: AtomicUsize = AtomicUsize::new(0);
    let dir = std::env::temp_dir().join(format!("phem-lsp-{}-{}", std::process::id(), COUNTER.fetch_add(1, Ordering::SeqCst)));
    let _ = std::fs::remove_dir_all(&dir);
    std::fs::create_dir_all(&dir).unwrap();
    dir
}

const FILES: &[(&str, &str)] = &[
    ("composer.json", r#"{"autoload": {"psr-4": {"App\\": "src/"}}, "autoload-dev": {"psr-4": {"App\\Tests\\": "tests/"}}}"#),
    (
        "assets/controllers/clipboard_controller.js",
        "import { Controller } from '@hotwired/stimulus';\n\n/**\n * Copies the text of its source.\n */\nexport default class extends Controller {\n    static targets = ['source', 'feedback'];\n    static values = { duration: Number, label: { type: String, default: 'Copy' } };\n}\n",
    ),
    (
        "vendor/composer/autoload_psr4.php",
        r"<?php
$vendorDir = dirname(__DIR__);
$baseDir = dirname($vendorDir);
return array(
    'Phem\\' => array($vendorDir . '/phem/phem/src'),
    'App\\' => array($baseDir . '/src'),
);
",
    ),
    (
        "vendor/composer/autoload_files.php",
        r"<?php
$vendorDir = dirname(__DIR__);
$baseDir = dirname($vendorDir);
return array(
    'abc' => $vendorDir . '/acme/lib/functions.php',
);
",
    ),
    (
        "vendor/acme/lib/functions.php",
        r"<?php
namespace Acme;

function slugify(string $s): string { return $s; }

const CAP = 5;

/**
 * @template T
 * @param T $value
 * @return T
 */
function pick(mixed $value): mixed { return $value; }
",
    ),
    ("vendor/phem/phem/src/Html.php", "<?php\n"),
    ("vendor/phem/phem/src/Attribute/Component.php", "<?php\n"),
    ("vendor/phem/phem/src/Attribute/Prop.php", "<?php\n"),
    ("vendor/phem/phem/src/Attribute/State.php", "<?php\n"),
    ("vendor/phem/phem/tests/HtmlTest.php", "<?php\n"),
    ("src/Repository/TodoRepository.php", "<?php\n"),
    (
        "src/Controller/ExportController.php",
        r"<?php
namespace App\Controller;

use function App\Ui\Common\Initials;

final class ExportController
{
    public function __invoke(): string
    {
        // Initials of 'Initials'.
        return Initials('Ada') . \App\Ui\Common\Initials('Bob');
    }
}
",
    ),
    (
        "src/Controller/LimitController.php",
        r"<?php
namespace App\Controller;

use const App\Ui\Common\LIMIT;

final class LimitController
{
    public function __invoke(array $items): bool
    {
        return \count($items) > LIMIT;
    }
}
",
    ),
    (
        "src/Model/Draft.php",
        r"<?php
namespace App\Model;

use App\Ui\Editor;

final class Draft extends Editor
{
    public function save(): void
    {
    }
}
",
    ),
    (
        "src/Ui/Common/Layout.phem",
        r"<?phem
namespace App\Ui\Common;

use Phem\Attribute\Component;
use Phem\Html;

#[Component]
function Layout(string $title, ?Html $children = null, ?Html $footer = null)
{
    return <main><h1>{{ title }}</h1>{{ children }}<footer>{{ footer }}</footer></main>;
}

#[Component]
function Avatar(string $name, int $size = 64)
{
    return <img alt={{ name }} width={{ size }} />;
}

// A plain PHP function: it is not a component.
function Initials(string $name): string
{
    return strtoupper($name[0]);
}
",
    ),
    (
        "src/Ui/About/AboutPage.phem",
        r"<?phem
namespace App\Ui\About;

use Phem\Attribute\Page;

#[Page('/about')]
final class AboutPage
{
    public function render()
    {
        return <p>About</p>;
    }
}
",
    ),
    (
        "src/Ui/Common/Counter.phem",
        r"<?phem
namespace App\Ui\Common;

use Phem\Attribute\{Component, Prop, State};

#[Component]
final class Counter
{
    #[Prop] public string $label = 'Clicked';
    #[Prop] public int $max;
    #[State] public int $count = 0;

    public function __construct(private readonly \App\Repository\TodoRepository $todos)
    {
    }

    public function render()
    {
        return <button onClick={{ increment }}>{{ label }} {{ count }}</button>;
    }
}
",
    ),
    (
        "src/Model/Person.php",
        r"<?php
namespace App\Model;

abstract class Person implements Named
{
    use HasSlug;

    protected int $born = 1900;
    private string $hidden = '';

    public function age(): int
    {
        return 2026 - $this->born;
    }
}
",
    ),
    (
        "src/Model/Named.php",
        r"<?php
namespace App\Model;

interface Named
{
    /** The display name. */
    public function displayName(): string;
}
",
    ),
    (
        "src/Model/HasSlug.php",
        r"<?php
namespace App\Model;

trait HasSlug
{
    public function slug(): string
    {
        return $this->slugBase();
    }

    private function slugBase(): string
    {
        return '';
    }
}
",
    ),
    (
        "src/Model/Status.php",
        r"<?php
namespace App\Model;

enum Status: string
{
    case Active = 'active';
    case Gone = 'gone';
}
",
    ),
    (
        "src/Model/Scientist.php",
        r"<?php
namespace App\Model;

/**
 * A scientist.
 *
 * @property string $magic
 */
class Scientist extends Person
{
    public const MAX_LIKES = 10;

    public ?int $id = null;
    public Status $status = Status::Active;
    private string $secret = '';
    public static int $count = 0;

    public function __construct(
        public string $name,
        public string $profession,
        public int $likes = 0,
    ) {
    }

    /** The name and the profession. */
    public function getFullName(): string
    {
        return $this->name . ', ' . $this->profession;
    }

    public function isFamous(): bool
    {
        return $this->likes > 5;
    }

    public function like(int $n = 1): static
    {
        $this->likes += $n;

        return $this;
    }

    public function displayName(): string
    {
        return $this->name;
    }

    public static function create(string $name): self
    {
        return new self($name, '');
    }
}
",
    ),
    (
        "src/Repository/ScientistRepository.php",
        r"<?php
namespace App\Repository;

use App\Model\Scientist;

final class ScientistRepository
{
    /**
     * @return list<Scientist>
     */
    public function all(): array
    {
        return [];
    }

    public function find(int $id): ?Scientist
    {
        return null;
    }

    /**
     * @return ($id is int ? Scientist : list<Scientist>)
     */
    public function load(mixed $id): mixed
    {
        return null;
    }
}
",
    ),
    (
        "src/Repository/ObjectRepository.php",
        r"<?php
namespace App\Repository;

/**
 * @template-covariant T of object
 */
interface ObjectRepository
{
    /**
     * @return object|null
     * @phpstan-return T|null
     */
    public function findOneBy(array $criteria): ?object;
}
",
    ),
    (
        "src/Repository/EntityRepository.php",
        r"<?php
namespace App\Repository;

/**
 * @template T of object
 * @implements ObjectRepository<T>
 */
class EntityRepository implements ObjectRepository
{
    use Paginates;

    /**
     * @return object|null
     * @phpstan-return ?T
     */
    public function find(mixed $id): ?object
    {
        return null;
    }

    /**
     * @return list<T>
     */
    public function findAll(): array
    {
        return [];
    }

    /** @phpstan-return T|null */
    public function findOneBy(array $criteria): ?object
    {
        return null;
    }

    /** @return TUnknown */
    public function unknown(): mixed
    {
        return null;
    }
}
",
    ),
    (
        "src/Repository/Paginates.php",
        r"<?php
namespace App\Repository;

/**
 * @template TItem
 */
trait Paginates
{
    /** @return list<TItem> */
    public function page(int $n): array
    {
        return [];
    }
}
",
    ),
    (
        "src/Repository/ServiceRepository.php",
        r"<?php
namespace App\Repository;

/**
 * @template TEntity of object
 * @extends EntityRepository<TEntity>
 */
class ServiceRepository extends EntityRepository
{
}
",
    ),
    (
        "src/Repository/LabRepository.php",
        r"<?php
namespace App\Repository;

use App\Model\Scientist;

/**
 * @extends ServiceRepository<Scientist>
 */
final class LabRepository extends ServiceRepository
{
}
",
    ),
    (
        "src/Repository/TeamRepository.php",
        r"<?php
namespace App\Repository;

use App\Model\Scientist;

/**
 * @implements ObjectRepository<Scientist>
 */
final class TeamRepository implements ObjectRepository
{
    /** @use Paginates<Scientist> */
    use Paginates;
}
",
    ),
    (
        "src/Model/Box.php",
        r"<?php
namespace App\Model;

/**
 * @template TKey of array-key
 * @template T
 */
class Box
{
    /** @var T */
    public mixed $value;

    /** @return T */
    public function get(): mixed
    {
        return $this->value;
    }
}
",
    ),
    (
        "src/Repository/Registry.php",
        r"<?php
namespace App\Repository;

final class Registry
{
    /**
     * @template T of object
     * @param class-string<T> $className
     * @return EntityRepository<T>
     */
    public function getRepository(string $className): EntityRepository
    {
        return new EntityRepository();
    }
}
",
    ),
    (
        "src/Ui/Gallery/GalleryPage.phem",
        r"<?phem
namespace App\Ui\Gallery;

use Phem\Attribute\Page;

#[Page('/gallery', name: 'gallery')]
#[Page('/scientists/{id}')]
final class GalleryPage
{
    public function render()
    {
        return <p>Gallery</p>;
    }
}
",
    ),
    (
        "src/Ui/Common/Button.phem",
        r"<?phem
namespace App\Ui\Common;

use Phem\Attribute\{Component, Prop};

enum Variant: string
{
    /** The main action. */
    case Primary = 'primary';
    case Outline = 'outline';
}

enum Level: int
{
    case Low = 1;
    case High = 3;
}

enum Computed: string
{
    const P = 'p';

    case A = self::P;
}

enum Size
{
    case Small;
    case Large;
}

#[Component]
function Button(string $label = '', Variant $variant = Variant::Primary, ?Level $level = null, ?Computed $computed = null, ?Size $size = null)
{
    return <button>{{ label }}</button>;
}

#[Component]
final class Badge
{
    #[Prop] public Variant|null $variant = null;

    public function render()
    {
        return <b />;
    }
}
",
    ),
    (
        "src/Enum/Tone.php",
        r"<?php
namespace App\Enum;

enum Tone: string
{
    case Calm = 'calm';
    case Loud = 'loud';
}
",
    ),
    (
        "src/Twig/AppExtension.php",
        r"<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use Twig\Attribute\AsTwigTest;
use Twig\Environment;

final class AppExtension
{
    /**
     * Formats an amount of cents as money.
     */
    #[AsTwigFilter('money')]
    public function formatMoney(int $cents, string $currency = 'EUR'): string
    {
        return number_format($cents / 100, 2).' '.$currency;
    }

    /**
     * The initials of a name.
     */
    #[AsTwigFunction(name: 'initials')]
    public function initials(Environment $env, string $name, int $max = 2): string
    {
        return '';
    }

    #[AsTwigTest('weekend')]
    public function isWeekend(\DateTimeInterface $date): bool
    {
        return $date->format('N') >= 6;
    }

    /**
     * The string in uppercase, with a suffix.
     */
    #[AsTwigFilter('upper')]
    public function shout(string $s, string $suffix = '!'): string
    {
        return strtoupper($s).$suffix;
    }
}
",
    ),
    (
        "src/Twig/LegacyExtension.php",
        r"<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class LegacyExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('stars', [LegacyRuntime::class, 'stars']),
        ];
    }
}
",
    ),
    (
        "src/Twig/LegacyRuntime.php",
        r"<?php

namespace App\Twig;

final class LegacyRuntime
{
    /**
     * A rating as stars.
     */
    public function stars(int $rating, int $max = 5): string
    {
        return str_repeat('*', $rating);
    }
}
",
    ),
    (
        "vendor/phem/phem/src/Twig/PhemExtension.php",
        r"<?php

namespace Phem\Twig;

use Phem\ClassList;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class PhemExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('phem_on', [PhemRuntime::class, 'on']),
            new TwigFunction('classes', ClassList::of(...)),
        ];
    }
}
",
    ),
    (
        "tests/Fixtures/FakeController.php",
        r"<?php

namespace App\Tests\Fixtures;

use Symfony\Component\Routing\Attribute\Route;
use Twig\Attribute\AsTwigFilter;

final class FakeController
{
    #[Route('/fake', name: 'fake')]
    public function fake() {}

    #[AsTwigFilter('fake')]
    public function fakeFilter($value) {}
}
",
    ),
    (
        "src/Controller/ApiController.php",
        r"<?php

namespace App\Controller;

use Symfony\Component\Routing\Attribute\Route;

#[Route('/api', name: 'api_')]
final class ApiController
{
    #[Route('/export', name: 'export')]
    public function export(): Response { return new Response(); }

    #[Route('/status')]
    public function status(): Response { return new Response(); }
}
",
    ),
    (
        "src/Controller/LegalController.php",
        r"<?php

namespace App\Controller;

final class LegalController
{
    public function terms(): Response { return new Response(); }
}
",
    ),
    (
        "src/Controller/HomeController.php",
        r"<?php

namespace App\Controller;

final class HomeController
{
    public function __invoke(): Response { return new Response(); }
}
",
    ),
    (
        "src/Ui/Path/RoutedInConfigPage.phem",
        r"<?phem

namespace App\Ui\Path;

use Phem\Attribute\Page;

#[Page]
final class RoutedInConfigPage
{
    public function render() { return <p />; }
}
",
    ),
    (
        "var/cache/dev/url_generating_routes.php",
        r"<?php

// This file has been auto-generated by the Symfony Routing Component.

return [
    'phem_event.gallery' => [[], ['_controller' => 'phem.controller.event', '_phem_page' => 'App\\Ui\\Gallery\\GalleryPage', '_phem_methods' => [], '_canonical_route' => 'gallery'], [], [['text', '/gallery']], [], [], []],
    'gallery' => [[], ['_controller' => 'phem.controller.page', '_phem_page' => 'App\\Ui\\Gallery\\GalleryPage'], [], [['text', '/gallery']], [], [], []],
    'App\\Ui\\Gallery\\GalleryPage' => [[], ['_controller' => 'phem.controller.page', '_phem_page' => 'App\\Ui\\Gallery\\GalleryPage'], [], [['text', '/gallery']], [], [], []],
    'api_export' => [[], ['_controller' => 'App\\Controller\\ApiController::export'], [], [['text', '/stale']], [], [], []],
    'legal_terms' => [[], ['_controller' => 'App\\Controller\\LegalController::terms'], [], [['text', '/legal/terms']], [], [], []],
    'blog_show' => [['slug'], ['_controller' => 'App\\Controller\\BlogController::show'], [], [['variable', '/', '[^/]++', 'slug', true], ['text', '/blog']], [], [], []],
    '_profiler_home' => [[], ['_controller' => 'web_profiler.controller.profiler::homeAction'], [], [['text', '/_profiler/']], [], [], []],
    'landing' => [[], ['_controller' => 'App\Controller\HomeController'], [], [['text', '/landing']], [], [], []],
    'routed_in_config' => [[], ['_controller' => 'phem.controller.page', '_phem_page' => 'App\Ui\Path\RoutedInConfigPage'], [], [['text', '/routed']], [], [], []],
    'fake_cached' => [[], ['_controller' => 'App\Tests\Fixtures\FakeController::fake'], [], [['text', '/fake-cached']], [], [], []],
    'no_controller' => [[], [], [], [['text', '/none']], [], [], []],
];
",
    ),
    ("translations/messages.en.yaml", "cart:\n    empty: Your cart is empty\n    total: 'Total: %amount%'\nwelcome: |\n    Hello\n    and welcome\n"),
    (
        "translations/messages.fr.xlf",
        r#"<?xml version="1.0" encoding="utf-8"?>
<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">
  <file source-language="en" target-language="fr" datatype="plaintext" original="file.ext">
    <body>
      <trans-unit id="1" resname="cart.empty"><source>cart.empty</source><target>Votre panier est vide</target></trans-unit>
      <trans-unit id="2" resname="only.fr"><source>only.fr</source><target>Seulement en français</target></trans-unit>
    </body>
  </file>
</xliff>
"#,
    ),
    ("translations/admin.en.php", "<?php\n\nreturn [\n    'user' => ['name' => 'Name', \"it's\" => 'Quote'],\n];\n"),
    ("var/cache/dev/App_KernelDevDebugContainer.php", "<?php\n\nrequire __DIR__.'/ContainerT3st/App_KernelDevDebugContainer.php';\n"),
    ("var/cache/dev/ContainerT3st/App_KernelDevDebugContainer.php", "<?php\n"),
    (
        "var/cache/dev/ContainerT3st/getAssetMapper_RepositoryService.php",
        r"<?php

return $container->privates['asset_mapper.repository'] = new \Symfony\Component\AssetMapper\AssetMapperRepository([(\dirname(__DIR__, 4).'/vendor/acme/ui/assets') => 'acme', 'assets/' => ''], \dirname(__DIR__, 4), ['#^(?=[^\\.]).*\\.d\\.ts$#'], true, true);
",
    ),
    ("assets/app.js", ""),
    ("assets/types.d.ts", ""),
    ("assets/images/logo.svg", "<svg/>"),
    ("assets/images/icons/cart.svg", "<svg/>"),
    ("vendor/acme/ui/assets/button.js", ""),
    ("public/index.php", "<?php\n"),
    ("public/robots.txt", ""),
];

/// The root of the fixture project, made once for all the tests.
fn root() -> &'static Path {
    static ROOT: OnceLock<PathBuf> = OnceLock::new();
    ROOT.get_or_init(|| {
        let root = temp_dir();
        for (name, content) in FILES {
            let path = root.join(name);
            std::fs::create_dir_all(path.parent().unwrap()).unwrap();
            std::fs::write(path, content).unwrap();
        }

        root
    })
}

/// Splits `source` at the cursor mark: the text and the offset. The mark is `‸`, or `|` when the
/// source has no `‸`.
fn cursor(source: &str) -> (String, usize) {
    let mark = if source.contains('‸') { "‸" } else { "|" };
    let offset = source.find(mark).unwrap();
    (format!("{}{}", &source[..offset], &source[offset + mark.len()..]), offset)
}

struct Run {
    text: String,
    items: Vec<Item>,
}

impl Run {
    fn find(&self, label: &str) -> Option<&Item> {
        self.items.iter().find(|i| i.label == label)
    }

    fn get(&self, label: &str) -> &Item {
        self.find(label).unwrap_or_else(|| panic!("no item `{label}`"))
    }

    fn labels(&self) -> Vec<&str> {
        self.items.iter().map(|i| i.label.as_str()).collect()
    }

    fn sorted(&self) -> Vec<&str> {
        let mut l = self.labels();
        l.sort();
        l
    }

    fn slice(&self, range: (usize, usize)) -> &str {
        &self.text[range.0..range.1]
    }
}

fn run_with(source: &str, file: &str, trigger: Option<char>) -> Run {
    let (text, offset) = cursor(source);
    let project = Project::load(root());
    let index = Index::new(&project, Source::new(root().join(file), text.clone()));
    let items = complete(&index, offset, trigger);
    Run { text, items }
}

fn run(source: &str) -> Run {
    run_with(source, "src/Ui/HomePage.phem", None)
}

fn run_in(source: &str, file: &str) -> Run {
    run_with(source, file, None)
}

fn apply(text: &str, item: &Item) -> String {
    let mut out = text.to_string();
    let mut edits: Vec<&Insert> = item.edits.iter().collect();
    edits.sort_by_key(|e| std::cmp::Reverse(e.offset));
    for e in edits {
        out.insert_str(e.offset, &e.text);
    }

    out
}

const PAGE: &str = "<?phem\nnamespace App\\Ui;\n\n";

fn snippet(item: &Item) -> &str {
    item.snippet.as_deref().unwrap()
}

// --- Completion: tags, imports, and names ---------------------------------------------------

#[test]
fn a_component_tag_adds_a_use_function_import() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    return <Lay|\n}}\n"));
    let item = r.get("Layout");
    assert_eq!(snippet(item), "Layout title=\"${1}\">$0</Layout>");
    assert_eq!(apply(&r.text, item), format!("{}function HomePage()\n{{\n    return <Lay\n}}\n", PAGE.replacen("\n\n", "\n\nuse function App\\Ui\\Common\\Layout;\n\n", 1)));
}

#[test]
fn a_page_is_not_a_component_tag() {
    assert!(run(&format!("{PAGE}function HomePage()\n{{\n    return <Ab|\n}}\n")).find("AboutPage").is_none());
    let about = format!("{PAGE}use Phem\\Attribute\\Page;\n\n#[Page('/about')]\nfinal class AboutPage\n{{\n    public function render()\n    {{\n        return <p><Ab|</p>;\n    }}\n}}\n");
    assert!(run_in(&about, "src/Ui/About/AboutPage.phem").find("AboutPage").is_none(), "not in its own file either");
}

#[test]
fn a_function_without_component_is_not_a_component_tag() {
    assert!(run(&format!("{PAGE}function HomePage()\n{{\n    return <Ini|\n}}\n")).find("Initials").is_none());
}

#[test]
fn a_class_component_adds_a_use_import() {
    let r = run(&format!("{PAGE}use function App\\Ui\\Common\\Layout;\n\nfunction HomePage()\n{{\n    return <Layout title=\"x\"><Cou|</Layout>;\n}}\n"));
    let item = r.get("Counter");
    assert_eq!(snippet(item), "Counter max={{ ${1} }} />$0");
    assert!(apply(&r.text, item).contains("namespace App\\Ui;\n\nuse App\\Ui\\Common\\Counter;\n\nuse function App\\Ui\\Common\\Layout;\n"));
}

#[test]
fn the_builtin_root_tag_adds_a_use_import() {
    let r = run(&format!("{PAGE}function Document()\n{{\n    return <body><Ro|</body>;\n}}\n"));
    let item = r.get("Root");
    assert_eq!(item.detail, "Phem\\Root");
    assert_eq!(snippet(item), "Root>$0</Root>");
    assert!(item.documentation.as_ref().unwrap().contains("root element of the page"));
    assert!(apply(&r.text, item).contains("namespace App\\Ui;\n\nuse Phem\\Root;\n"));
}

#[test]
fn the_builtin_suspense_tag_has_its_slots() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    return <div><Sus|</div>;\n}}\n"));
    let item = r.get("Suspense");
    assert_eq!(item.detail, "Phem\\Suspense");
    assert!(item.documentation.as_ref().unwrap().contains("loads after the page"));
    assert!(apply(&r.text, item).contains("namespace App\\Ui;\n\nuse Phem\\Suspense;\n"));
}

#[test]
fn the_builtin_error_boundary_tag_has_its_slot() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    return <div><ErrorB|</div>;\n}}\n"));
    let item = r.get("ErrorBoundary");
    assert_eq!(item.detail, "Phem\\ErrorBoundary");
    assert!(item.documentation.as_ref().unwrap().contains("render errors"));
    assert!(apply(&r.text, item).contains("namespace App\\Ui;\n\nuse Phem\\ErrorBoundary;\n"));
}

#[test]
fn the_builtin_head_tag_adds_a_use_import() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    return <div><He|</div>;\n}}\n"));
    let item = r.get("Head");
    assert_eq!(item.detail, "Phem\\Head");
    assert!(item.documentation.as_ref().unwrap().contains("{{ head() }}"));
    assert!(apply(&r.text, item).contains("namespace App\\Ui;\n\nuse Phem\\Head;\n"));
}

#[test]
fn an_import_goes_into_a_group_on_one_line() {
    let r = run(&format!("{PAGE}use function App\\Ui\\Common\\{{Layout}};\n\nfunction HomePage()\n{{\n    return <Av|\n}}\n"));
    assert!(apply(&r.text, r.get("Avatar")).contains("use function App\\Ui\\Common\\{Layout, Avatar};"));
}

#[test]
fn a_component_of_the_same_namespace_needs_no_import() {
    let r = run_in("<?phem\nnamespace App\\Ui\\Common;\n\nfunction Home()\n{\n    return <Av|\n}\n", "src/Ui/Common/Home.phem");
    assert!(r.get("Avatar").edits.is_empty());
    assert!(r.get("Avatar").sort_text.starts_with('0'));
}

#[test]
fn a_tag_with_attributes_completes_only_the_name() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    return <Lay| title=\"x\" />;\n}}\n"));
    assert_eq!(snippet(r.get("Layout")), "Layout");
}

#[test]
fn a_comparison_is_not_a_tag() {
    let r = run(&format!("{PAGE}function f($a, $b)\n{{\n    return $a <|\n}}\n"));
    assert!(r.find("Layout").is_none());
}

#[test]
fn props_slots_and_closing_tags() {
    let src = format!("{PAGE}use function App\\Ui\\Common\\Layout;\nuse App\\Ui\\Common\\Counter;\n\nfunction HomePage()\n{{\n");
    let r = run(&format!("{src}    return <Layout |\n}}\n"));
    assert_eq!(r.sorted(), ["children", "footer", "key", "title"]);
    assert_eq!(snippet(r.get("title")), "title=\"${1}\"");
    assert_eq!(snippet(r.get("footer")), "footer={{ $0 }}");

    let r = run(&format!("{src}    return <Counter max={{{{ 3 }}}} |\n}}\n"));
    assert_eq!(r.sorted(), ["key", "label"]);

    let r = run(&format!("{src}    return <Layout title=\"x\"><Layout.|\n}}\n"));
    assert_eq!(snippet(r.get("Layout.footer")), "Layout.footer>$0</Layout.footer>");

    // The old syntax: the completion writes the new name.
    let r = run(&format!("{src}    return <Layout title=\"x\"><Layout:|\n}}\n"));
    assert_eq!(snippet(r.get("Layout.footer")), "Layout.footer>$0</Layout.footer>");

    let r = run(&format!("{src}    return <Layout title=\"x\"><p>a</|\n}}\n"));
    assert_eq!(r.get("p").insert.as_deref(), Some("p>"));

    let r = run(&format!("{src}    return <button |\n}}\n"));
    assert!(r.find("onClick").is_some());
}

#[test]
fn use_statements_complete_namespaces_and_symbols() {
    let r = run(&format!("{PAGE}use Phem\\|\n"));
    assert_eq!(r.sorted(), ["Attribute", "Html", "Twig"]);
    assert_eq!(r.get("Attribute").insert.as_deref(), Some("Attribute\\"));
    assert_eq!(r.get("Html").insert.as_deref(), Some("Html;"));

    let r = run(&format!("{PAGE}use Phem\\Attribute\\{{Component, |}};\n"));
    assert_eq!(r.sorted(), ["Component", "Prop", "State"]);

    let r = run(&format!("{PAGE}use function Acme\\|\n"));
    assert_eq!(r.sorted(), ["pick", "slugify"]);

    let r = run(&format!("{PAGE}use function App\\Ui\\Common\\|\n"));
    assert_eq!(r.sorted(), ["Avatar", "Button", "Initials", "Layout"], "the components and the plain functions");
}

#[test]
fn a_class_name_adds_an_import() {
    let r = run(&format!("{PAGE}use Phem\\Html;\n\nfunction HomePage()\n{{\n    $r = new TodoRe|\n}}\n"));
    let item = r.get("TodoRepository");
    assert_eq!(item.insert.as_deref(), Some("TodoRepository"));
    assert!(apply(&r.text, item).contains("namespace App\\Ui;\n\nuse App\\Repository\\TodoRepository;\nuse Phem\\Html;\n"));
    assert!(r.find("HtmlTest").is_none());
    assert!(r.get("Html").edits.is_empty());

    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $s = slug|\n}}\n"));
    assert!(apply(&r.text, r.get("slugify")).contains("use function Acme\\slugify;"));
}

#[test]
fn no_class_names_after_an_arrow_or_in_strings() {
    assert!(run(&format!("{PAGE}$a->Todo|")).items.is_empty());
    assert!(run(&format!("{PAGE}$a = \"Todo|")).items.is_empty());
    assert!(run(&format!("{PAGE}function Todo|")).items.is_empty());
}

fn home_fn(markup: &str) -> String {
    format!("{PAGE}function HomePage()\n{{\n    $search = fn () => null;\n\n    return {markup};\n}}\n")
}

#[test]
fn the_phem_attributes_of_an_html_element() {
    let r = run(&home_fn("<input onChange={{ search }} phem:|"));
    assert_eq!(snippet(r.get("phem:debounce")), "phem:debounce={{ ${1:300} }}");
    assert_eq!(snippet(r.get("phem:throttle")), "phem:throttle={{ ${1:300} }}");
    assert_eq!(snippet(r.get("phem:loading")), "phem:loading={{ ${1} }}");
    assert_eq!(snippet(r.get("phem:progress")), "phem:progress={{ ${1} }}");
    assert_eq!(snippet(r.get("phem:stream")), "phem:stream=\"${1:answer}\"");
    assert_eq!(snippet(r.get("phem:cancel")), "phem:cancel={{ ${1} }}");
    assert_eq!(snippet(r.get("phem:bind")), "phem:bind={{ ${1} }}");
    assert_eq!(snippet(r.get("phem:live")), "phem:live");
    assert_eq!(snippet(r.get("phem:error")), "phem:error={{ ${1} }}");
    assert_eq!(snippet(r.get("phem:feed")), "phem:feed={{ ${1} }}");
    assert_eq!(snippet(r.get("phem:key")), "phem:key=\"${1:Enter}\"");
    assert_eq!(snippet(r.get("phem:shortcut")), "phem:shortcut=\"${1:mod+k}\"");
    assert_eq!(snippet(r.get("phem:stop")), "phem:stop");
    assert_eq!(snippet(r.get("phem:prevent")), "phem:prevent");
    assert_eq!(snippet(r.get("phem:lock")), "phem:lock");
    assert_eq!(snippet(r.get("phem:poll")), "phem:poll={{ ${1:30000} }}");
    assert_eq!(snippet(r.get("phem:scroll-into-view")), "phem:scroll-into-view");
    assert_eq!(snippet(r.get("phem:keep-scroll")), "phem:keep-scroll");
    assert_eq!(snippet(r.get("phem:announce")), "phem:announce");
    assert_eq!(snippet(r.get("phem:modal")), "phem:modal");
    assert_eq!(snippet(r.get("phem:prefetch")), "phem:prefetch=\"${1:mount}\"");
    assert_eq!(snippet(r.get("onVisible")), "onVisible={{ ${1} }}");
    assert_eq!(snippet(r.get("onPoll")), "onPoll={{ ${1} }}");
    assert_eq!(r.slice(r.get("phem:debounce").range), "phem:");

    let r = run(&home_fn("<input phem:debounce={{ 300 }} |"));
    assert!(r.find("phem:debounce").is_none(), "an attribute that is there already");
    assert!(r.find("phem:throttle").is_some());

    let r = run(&home_fn("<Layout title=\"x\" phem:|"));
    assert!(r.find("phem:debounce").is_none(), "not on a component");

    let message = "use Phem\\Attribute\\Component;\nuse Phem\\Html;\n\n#[Component]\nfunction Message(string $id, ?Html $children = null)\n{\n    return <p id={{ id }}>{{ children }}</p>;\n}\n\n";
    let r = run(&format!("{PAGE}{message}function HomePage()\n{{\n    return <Message phem:|\n}}\n"));
    assert_eq!(snippet(r.get("phem:error")), "phem:error={{ ${1} }}", "on a component with an id prop");
}

#[test]
fn the_value_of_phem_debounce_in_twig() {
    let r = run(&home_fn("<input onChange={{ search }} phem:debounce={{ | }} />"));
    let blur = r.get("'blur'");
    assert_eq!(blur.insert.as_deref(), Some("'blur'"));
    let at = r.text.find("debounce").unwrap();
    let start = r.text[at..].find("{{ ").unwrap() + at + 3;
    assert_eq!(blur.range, (start, start));
    assert!(r.find("search").is_some(), "the Twig variables too");

    let r = run(&home_fn("<input onChange={{ search }} phem:debounce={{ 'bl| }} />"));
    assert_eq!(r.slice(r.get("'blur'").range), "'bl");
    assert_eq!(r.items.len(), 1, "in a string, only blur");

    let r = run(&home_fn("<input onChange={{ search }} phem:debounce={{ 'bl|' }} />"));
    assert_eq!(r.slice(r.get("'blur'").range), "'bl'", "it replaces the closing quote");

    assert!(run(&home_fn("<input onChange={{ search }} phem:throttle={{ | }} />")).find("'blur'").is_none());
    assert!(run(&home_fn("<input onChange={{ | }} />")).find("'blur'").is_none());
}

// --- Completion: members and variables --------------------------------------------------------

const USES: &str = "<?phem\nnamespace App\\Ui;\n\nuse App\\Model\\Scientist;\nuse App\\Model\\Status;\nuse App\\Repository\\ScientistRepository;\n\n";

#[test]
fn an_arrow_shows_the_public_members_of_the_type_with_inheritance() {
    let r = run(&format!("{USES}function HomePage(Scientist $s)\n{{\n    $s->|\n}}\n"));
    for label in ["id", "name", "profession", "likes", "status", "getFullName", "like", "age", "slug", "displayName"] {
        assert!(r.find(label).is_some(), "{label}");
    }

    // Private, protected, static, and magic members are not visible from outside.
    for label in ["secret", "born", "hidden", "count", "create", "__construct"] {
        assert!(r.find(label).is_none(), "{label}");
    }

    assert_eq!(r.get("name").kind, ItemKind::Field);
    assert_eq!(r.get("name").detail, "string");
    assert_eq!(snippet(r.get("like")), "like($1)$0");
    assert_eq!(snippet(r.get("getFullName")), "getFullName()$0");
    assert!(r.get("getFullName").documentation.as_ref().unwrap().contains("The name and the profession."));
    assert!(r.find("magic").is_some(), "the @property tag");
}

#[test]
fn the_type_of_a_local_variable_comes_from_its_value() {
    let r = run(&format!("{USES}function HomePage(ScientistRepository $repo)\n{{\n    $s = $repo->find(1);\n    $s->|\n}}\n"));
    assert!(r.find("profession").is_some());

    let r = run(&format!("{USES}function HomePage(ScientistRepository $repo)\n{{\n    foreach ($repo->all() as $s) {{\n        $s->|\n    }}\n}}\n"));
    assert!(r.find("profession").is_some(), "the @return list<Scientist> item");

    let r = run(&format!("{USES}function HomePage()\n{{\n    $s = new Scientist('a', 'b');\n    $s->like()->|\n}}\n"));
    assert!(r.find("profession").is_some(), "the static return type");

    let r = run(&format!("{USES}function HomePage(ScientistRepository $repo)\n{{\n    foreach ($repo->load([1]) as $s) {{\n        $s->|\n    }}\n}}\n"));
    assert!(r.find("profession").is_some(), "a conditional return type");

    let r = run(&format!("{USES}function HomePage()\n{{\n    /** @var Scientist $s */\n    $s = load();\n    $s?->|\n}}\n"));
    assert!(r.find("profession").is_some(), "the @var tag");

    let r = run(&format!("{USES}function HomePage()\n{{\n    $s = Scientist::create('a');\n    $s->status->|\n}}\n"));
    assert!(r.find("name").is_some(), "the enum properties");
    assert!(r.find("value").is_some());
}

#[test]
fn a_class_name_with_double_colon_shows_the_static_members_and_the_constants() {
    let r = run(&format!("{USES}function HomePage()\n{{\n    Scientist::|\n}}\n"));
    assert_eq!(r.sorted(), ["$count", "MAX_LIKES", "class", "create"]);

    let r = run(&format!("{USES}function HomePage()\n{{\n    Status::|\n}}\n"));
    let mut labels: Vec<_> = r.labels().into_iter().filter(|l| *l != "class").collect();
    labels.sort();
    assert_eq!(labels, ["Active", "Gone"]);
    assert_eq!(r.get("Active").kind, ItemKind::EnumMember);
}

#[test]
fn this_in_a_class_shows_all_its_members() {
    let r = run_in("<?phem\nnamespace App\\Model;\n\nclass Chemist extends Scientist\n{\n    private int $lab = 1;\n\n    public function render()\n    {\n        $this->|\n    }\n}\n", "src/Model/Chemist.phem");
    for label in ["lab", "name", "born", "age", "render"] {
        assert!(r.find(label).is_some(), "{label}");
    }

    assert!(r.find("secret").is_none(), "a private member of the parent");
    assert!(r.find("hidden").is_none());
}

#[test]
fn promoted_constructor_properties_are_members() {
    let src = "<?phem\nnamespace App\\Ui\\Common;\n\nuse App\\Repository\\ScientistRepository;\nuse Phem\\Attribute\\{Component, Prop};\n\n#[Component]\nfinal class List1\n{\n    #[Prop] public int $limit = 3;\n    public int $page = 1;\n\n    public function __construct(private readonly ScientistRepository $repo)\n    {\n    }\n\n    public function render()\n    {\n        $this->repo->|\n    }\n}\n";
    assert_eq!(run_in(src, "src/Ui/Common/List1.phem").sorted(), ["all", "find", "load"]);
}

#[test]
fn a_dollar_shows_the_variables_of_the_scope() {
    let r = run(&format!("{USES}function HomePage(Scientist $s, int $n = 1)\n{{\n    $total = 3;\n    echo $|\n}}\n"));
    assert_eq!(r.sorted(), ["$n", "$s", "$total"]);
    assert_eq!(r.get("$s").detail, "Scientist");
}

#[test]
fn an_unknown_type_gives_no_members() {
    assert!(run(&format!("{USES}function HomePage($x)\n{{\n    $x->|\n}}\n")).items.is_empty());
}

#[test]
fn a_private_member_of_a_trait_is_a_member_of_the_class_that_uses_it() {
    let r = run_in("<?phem\nnamespace App\\Model;\n\nclass Writer\n{\n    use HasSlug;\n\n    public function render()\n    {\n        $this->|\n    }\n}\n", "src/Model/Writer.phem");
    assert!(r.find("slugBase").is_some());
    assert!(run(&format!("{USES}function HomePage(Scientist $s)\n{{\n    $s->|\n}}\n")).find("slugBase").is_none());
}

#[test]
fn the_template_names_of_a_parent_class_get_the_type_arguments_of_the_child() {
    let uses = "<?phem\nnamespace App\\Ui;\n\nuse App\\Repository\\{EntityRepository, LabRepository};\n\n";
    let lab = |body: &str| run(&format!("{uses}function HomePage(LabRepository $repo, EntityRepository $any)\n{{\n{body}}}\n"));

    assert!(lab("    $s = $repo->find(1);\n    $s->|\n").find("profession").is_some(), "@phpstan-return ?T, two parents up");
    assert!(lab("    foreach ($repo->findAll() as $s) {\n        $s->|\n    }\n").find("profession").is_some(), "@return list<T>");
    assert!(lab("    $repo->findOneBy([])->|\n").find("profession").is_some(), "the method hides the interface method");
    assert!(lab("    foreach ($repo->page(1) as $s) {\n        $s->|\n    }\n").find("profession").is_none(), "@use without arguments");

    // With no type argument, a template name is its bound, or has no type.
    assert!(lab("    $any->find(1)->|\n").find("profession").is_none());
    assert!(lab("    $any->unknown()->|\n").items.is_empty(), "TUnknown is not a class");
}

#[test]
fn the_template_names_of_an_interface_and_a_trait_get_the_type_arguments() {
    let uses = "<?phem\nnamespace App\\Ui;\n\nuse App\\Repository\\TeamRepository;\n\n";

    let team = |body: &str| run(&format!("{uses}function HomePage(TeamRepository $repo)\n{{\n{body}}}\n"));

    assert!(team("    $repo->findOneBy([])->|\n").find("profession").is_some(), "@implements");
    assert!(team("    foreach ($repo->page(1) as $s) {\n        $s->|\n    }\n").find("profession").is_some(), "@use");
}

#[test]
fn a_variable_with_a_generic_type_binds_the_template_names_of_its_class() {
    let uses = "<?phem\nnamespace App\\Ui;\n\nuse App\\Model\\{Box, Scientist};\nuse App\\Repository\\EntityRepository;\n\n";
    let page = |body: &str| run(&format!("{uses}function HomePage()\n{{\n{body}}}\n"));

    assert!(page("    /** @var Box<int, Scientist> $box */\n    $box->get()->|\n").find("profession").is_some(), "a method, the second argument");
    assert!(page("    /** @var Box<int, Scientist> $box */\n    $box->value->|\n").find("profession").is_some(), "a property");
    assert!(page("    /** @var EntityRepository<Scientist> $r */\n    $r->find(1)->|\n").find("profession").is_some(), "through the interface");
    assert!(page("    /** @var Box $box */\n    $box->get()->|\n").items.is_empty(), "no argument");

    let twig = format!("{uses}/** @param Box<int, Scientist> $box */\nfunction HomePage(Box $box)\n{{\n    return <div>{{{{ box.get.| }}}}</div>;\n}}\n");
    assert!(run(&twig).find("profession").is_some(), "Twig");
}

#[test]
fn the_template_names_of_a_method_get_the_types_of_the_arguments() {
    let uses = "<?phem\nnamespace App\\Ui;\n\nuse App\\Model\\Scientist;\nuse App\\Repository\\Registry;\nuse function Acme\\pick;\n\n";
    let page = |body: &str| run(&format!("{uses}function HomePage(Registry $registry, Scientist $s)\n{{\n{body}}}\n"));

    assert!(page("    $repo = $registry->getRepository(Scientist::class);\n    $repo->find(1)->|\n").find("profession").is_some(), "class-string<T>");
    assert!(page("    $registry->getRepository(className: Scientist::class)->find(1)->|\n").find("profession").is_some(), "a named argument");
    assert!(page("    $registry->getRepository('x')->find(1)->|\n").items.is_empty(), "no class: T keeps its bound");
    assert!(page("    pick($s)->|\n").find("profession").is_some(), "@param T of a function");
}

// --- Completion: Twig ----------------------------------------------------------------------------

const TWIG_USES: &str = "<?phem\nnamespace App\\Ui;\n\nuse App\\Model\\Scientist;\nuse App\\Repository\\ScientistRepository;\n\n";

fn twig_fn(body: &str, markup: &str) -> String {
    format!("{TWIG_USES}function HomePage(Scientist $s, ScientistRepository $repo)\n{{\n{body}    return <div>{markup}</div>;\n}}\n")
}

#[test]
fn braces_show_the_variables_of_the_scope_and_the_functions() {
    let r = run(&twig_fn("    $count = 3;\n", "{{ |"));
    for label in ["s", "repo", "count", "path", "form_widget"] {
        assert!(r.find(label).is_some(), "{label}");
    }

    assert!(r.find("phem_attr").is_none());
    assert_eq!(snippet(r.get("path")), "path($1)$0");
}

#[test]
fn braces_show_the_head_function() {
    let r = run(&twig_fn("", "{{ he|"));
    let item = r.get("head");
    assert!(item.documentation.as_ref().is_some_and(|d| d.contains("<Head>")) || item.detail.contains("head()"), "{:?} {:?}", item.detail, item.documentation);
}

#[test]
fn a_dot_shows_the_attributes_of_an_object_with_getters_as_names() {
    let r = run(&twig_fn("", "{{ s.|"));
    for label in ["name", "profession", "likes", "fullName", "famous", "like", "slug", "magic"] {
        assert!(r.find(label).is_some(), "{label}");
    }

    assert_eq!(r.get("fullName").detail, "getFullName(): string");
    assert_eq!(r.get("fullName").insert.as_deref(), Some("fullName"));
    assert!(r.find("getFullName").is_none(), "the getter shows once, as a name");
    assert!(r.find("secret").is_none());
    assert_eq!(snippet(r.get("like")), "like");
}

#[test]
fn the_item_of_a_for_loop_over_a_generic_parent_method_has_the_type_argument() {
    let src = "<?phem\nnamespace App\\Ui;\n\nuse App\\Repository\\LabRepository;\n\nfunction HomePage(LabRepository $lab)\n{\n    return <div>{% for x in lab.findAll %}{{ x.|</div>;\n}\n";

    assert!(run(src).find("profession").is_some());
}

#[test]
fn the_item_of_a_for_loop_has_the_type_of_the_items() {
    assert!(run(&twig_fn("    $all = $repo->all();\n", "{% for x in all %}{{ x.|")).find("profession").is_some());
    assert!(run(&twig_fn("", "{% for x in repo.all %}{% if x.famous %}{{ x.status.|")).find("name").is_some());

    let r = run(&twig_fn("", "{% for x in repo.all %}{{ loop.|"));
    assert!(r.find("index").is_some());
    assert!(r.find("last").is_some());

    let r = run(&twig_fn("", "{% for x in repo.all %}{% endfor %}{{ |"));
    assert!(r.find("x").is_none(), "the loop variable is out of scope");
    assert!(r.find("loop").is_none());

    assert!(run(&twig_fn("", "{% set best = repo.find(1) %}{{ best.|")).find("profession").is_some(), "the type of a {{% set %}} variable");
}

#[test]
fn the_keys_of_an_array_shape() {
    let r = run(&twig_fn("    $user = ['name' => 'Hedy', 'size' => 90, 'pet' => ['kind' => 'cat']];\n", "{{ user.pet.|"));
    assert_eq!(r.labels(), ["kind"]);

    let r = run(&twig_fn("    $products = [['title' => 'A', 'id' => 1]];\n", "{% for p in products %}{{ p.|"));
    assert_eq!(r.sorted(), ["id", "title"]);
}

#[test]
fn the_properties_and_the_methods_of_a_class_component() {
    let src = "<?phem\nnamespace App\\Ui\\Common;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfinal class Counter2\n{\n    public int $count = 0;\n    private string $label = \"x\";\n\n    public function increment(): void\n    {\n    }\n\n    public function render()\n    {\n        $double = $this->count * 2;\n\n        return <button onClick={{ |}}>{{ count }}</button>;\n    }\n}\n";
    let r = run_in(src, "src/Ui/Common/Counter2.phem");
    assert!(r.find("double").is_some());
    assert!(r.find("count").is_some());
    assert!(r.find("label").is_some(), "a private property works in the markup of the class");
    assert_eq!(r.get("increment").kind, ItemKind::Method);
    assert!(!r.items.iter().any(|i| i.label == "render" && i.kind == ItemKind::Method));
}

#[test]
fn filters_tests_and_tags() {
    let r = run(&twig_fn("", "{{ s.name|up‸"));
    assert!(r.find("upper").is_some());
    assert!(r.find("trans").is_some());

    let r = run(&twig_fn("", "{% if s.name is not ‸"));
    assert!(r.find("empty").is_some());
    assert_eq!(snippet(r.get("divisible by")), "divisible by(${1})");

    let r = run(&twig_fn("", "{% |"));
    assert_eq!(snippet(r.get("for")), "for ${1:item} in ${2:items} %}$0{% endfor %}");

    let r = run(&twig_fn("", "{% for a in b %}{% if a %}{% |"));
    assert_eq!(r.items[0].label, "endif");
    assert_eq!(snippet(r.get("endif")), "endif %}");
    assert!(r.find("endfor").is_some());
    assert!(r.find("else").is_some());

    // A tag that is not in the table opens a block when its end tag follows.
    let r = run(&twig_fn("", "{% phem_component 'A' %}{% | %}{% endphem_component %}"));
    assert_eq!(r.items[0].label, "endphem_component");
    assert!(run(&twig_fn("", "{% props a %}{% |")).find("endprops").is_none());

    // The item replaces the ` %}` after the cursor, or the `}` of an auto-closed `{`.
    let r = run(&twig_fn("", "{% for a in b %}{% end| -%}"));
    assert_eq!(snippet(r.get("endfor")), "endfor -%}");
    assert_eq!(r.slice(r.get("endfor").range), "end -%}");

    let r = run(&twig_fn("", "{% for a in b %}{%|}"));
    assert_eq!(r.slice(r.get("endfor").range), "}");
}

#[test]
fn no_names_for_a_new_variable() {
    assert!(run(&twig_fn("", "{% for |")).items.is_empty());
    assert!(run(&twig_fn("", "{% set |")).items.is_empty());
}

#[test]
fn path_shows_the_route_names() {
    let r = run(&twig_fn("", "<a href={{ path('|') }}>x</a>"));
    assert_eq!(r.get("gallery").detail, "/gallery");
    assert_eq!(r.get("app_ui_gallery_gallerypage_1").detail, "/scientists/{id}");
    assert!(r.find("app_ui_about_aboutpage").is_some());
    assert!(run(&twig_fn("", "{{ 'a|' }}")).items.is_empty());
}

#[test]
fn the_twig_code_of_a_quoted_attribute_value() {
    assert!(run(&twig_fn("", "<a href=\"/en{{ path('|') }}\">x</a>")).find("gallery").is_some());
    assert!(run(&twig_fn("", "<a title=\"{{ \"cart.|\"|trans }}\">x</a>")).find("cart.empty").is_some());
    assert_eq!(run(&twig_fn("", "<img src=\"{{ asset('images/lo‸') }}\" />")).sorted(), ["images/icons/", "images/logo.svg"]);
    assert!(run(&twig_fn("", "<p title=\"{{ s.likes|‸ }}\">x</p>")).find("money").is_some());

    // The text of the value is not Twig code.
    assert!(run(&twig_fn("", "<a href=\"/en{{ path('home') }}/|\">x</a>")).find("gallery").is_none());
}

#[test]
fn the_filters_of_an_app_twig_extension() {
    let r = run(&twig_fn("", "{{ s.likes|‸"));
    let money = r.get("money");
    assert_eq!(money.detail, "money(currency = 'EUR')");
    assert_eq!(money.documentation.as_deref(), Some("Formats an amount of cents as money.\n\n`App\\Twig\\AppExtension::formatMoney()`\n\nDefined in `src/Twig/AppExtension.php`"));
    assert!(r.find("lower").is_some(), "the built-in filters");
    assert!(r.find("fake").is_none(), "an autoload-dev directory has no app filters");

    // An app filter with the name of a built-in filter replaces it.
    assert_eq!(r.items.iter().filter(|i| i.label == "upper").count(), 1);
    assert_eq!(r.get("upper").detail, "upper(suffix = '!')");
}

#[test]
fn the_functions_and_the_tests_of_an_app_twig_extension() {
    let r = run(&twig_fn("", "{{ ‸"));
    assert_eq!(snippet(r.get("initials")), "initials($1)$0");
    assert_eq!(r.get("initials").detail, "initials(name, max = 2)");
    assert!(r.find("path").is_some());

    let r = run(&twig_fn("", "{% if s is ‸"));
    assert_eq!(snippet(r.get("weekend")), "weekend");
    assert!(r.find("empty").is_some());
}

#[test]
fn the_routes_of_the_controllers_in_path() {
    let r = run(&twig_fn("", "<a href={{ path('|') }}>x</a>"));
    assert_eq!(r.get("api_export").detail, "/api/export");
    assert_eq!(r.get("api_app_api_status").detail, "/api/status");
    assert!(r.get("api_export").documentation.as_deref().unwrap().starts_with("`App\\Controller\\ApiController::export`"));
    assert!(r.find("gallery").is_some(), "the routes of the pages");
    assert!(r.find("fake").is_none(), "an autoload-dev directory has no app routes");
}

#[test]
fn the_routes_of_the_router_cache_in_path() {
    let r = run(&twig_fn("", "<a href={{ path('|') }}>x</a>"));
    assert_eq!(r.get("legal_terms").detail, "/legal/terms");
    assert_eq!(r.get("legal_terms").documentation.as_deref(), Some("`App\\Controller\\LegalController::terms`\n\nFrom the router cache `var/cache/dev/url_generating_routes.php`"));
    assert_eq!(r.get("blog_show").detail, "/blog/{slug}");
    assert_eq!(r.get("_profiler_home").detail, "/_profiler/");
    assert_eq!(r.get("api_export").detail, "/api/export", "a live route replaces a cached route");
    assert_eq!(r.items.iter().filter(|i| i.label == "api_export").count(), 1);
    assert_eq!(r.items.iter().filter(|i| i.label == "gallery").count(), 1);
    assert!(r.find("phem_event.gallery").is_none());
    assert!(r.items.iter().all(|i| !i.label.contains('\\')), "no class-name alias");
}

#[test]
fn the_translation_keys_of_trans_and_t() {
    let r = run(&twig_fn("", "<p>{{ 'cart.‸'|trans }}</p>"));
    assert_eq!(r.sorted(), ["cart.empty", "cart.total", "only.fr", "welcome"]);
    assert_eq!(r.get("cart.empty").detail, "Your cart is empty");
    assert_eq!(r.get("cart.empty").documentation.as_deref(), Some("`en`: Your cart is empty\n\n`fr`: Votre panier est vide\n\nDefined in `translations/messages.en.yaml`"));
    assert_eq!(r.get("only.fr").documentation.as_deref(), Some("`fr`: Seulement en français\n\nDefined in `translations/messages.fr.xlf`"));
    assert_eq!(r.get("welcome").detail, "Hello…");
    assert_eq!(r.slice(r.get("cart.empty").range), "cart.");

    let r = run(&twig_fn("", "<p>{{ 'cart.‸old'|trans({}, 'messages') }}</p>"));
    assert_eq!(r.slice(r.get("cart.total").range), "cart.old", "the item replaces the string");

    let r = run(&twig_fn("", "<p>{{ t(\"‸\", {}, 'admin') }}</p>"));
    assert_eq!(r.sorted(), ["user.it's", "user.name"]);
    assert_eq!(r.get("user.name").detail, "Name");

    let r = run(&twig_fn("", "<p>{{ '‸'|trans({}, 'admin') }}</p>"));
    assert_eq!(r.sorted(), ["user.name"], "no key with the quote of the string");
}

#[test]
fn the_translation_keys_of_an_expression_domain_are_of_all_domains() {
    let r = run(&twig_fn("", "<p>{{ \"‸\"|trans({}, domain) }}</p>"));
    assert!(r.find("cart.empty").is_some());
    assert!(r.find("user.it's").is_some());
    assert!(r.get("user.name").documentation.as_deref().unwrap().ends_with("Domain `admin`"));
}

#[test]
fn the_default_domain_of_another_markup_literal_does_not_count() {
    let source = format!("{TWIG_USES}function Admin()\n{{\n    return <div>{{% trans_default_domain 'admin' %}}</div>;\n}}\n\nfunction HomePage()\n{{\n    return <p>{{{{ 'cart.‸'|trans }}}}</p>;\n}}\n");
    assert_eq!(run(&source).sorted(), ["cart.empty", "cart.total", "only.fr", "welcome"]);

    let source = format!("{TWIG_USES}function HomePage()\n{{\n    return <div>{{% trans_default_domain 'admin' %}}<p>{{{{ '‸'|trans }}}}</p></div>;\n}}\n");
    assert_eq!(run(&source).sorted(), ["user.name"]);
}

#[test]
fn no_translation_keys_for_another_string() {
    assert!(run(&twig_fn("", "<p>{{ 'cart.‸' }}</p>")).items.is_empty());
    assert!(run(&twig_fn("", "<p>{{ 'cart.‸'|upper }}</p>")).items.is_empty());
    assert!(run(&twig_fn("", "<p>{{ '‸'|trans({}, 'unknown') }}</p>")).items.is_empty());
}

#[test]
fn the_asset_paths_in_asset() {
    let r = run(&twig_fn("", "<img src={{ asset('‸') }} />"));
    assert_eq!(r.sorted(), ["acme/", "app.js", "controllers/", "images/", "robots.txt"], "no excluded file, no PHP file of public/");
    assert!(r.get("images/").retrigger);
    assert_eq!(r.get("app.js").detail, "assets/app.js");
    assert_eq!(r.get("robots.txt").detail, "public/robots.txt");

    let r = run(&twig_fn("", "<img src={{ asset('images/lo‸') }} />"));
    assert_eq!(r.sorted(), ["images/icons/", "images/logo.svg"]);
    assert_eq!(r.slice(r.get("images/logo.svg").range), "images/lo");
    let doc = r.get("images/logo.svg").documentation.as_deref().unwrap();
    assert!(doc.starts_with("![images/logo.svg](file://") && doc.ends_with("logo.svg)\n\n`assets/images/logo.svg`"), "{doc}");

    let r = run(&twig_fn("", "<img src={{ asset('acme/‸old.js') }} />"));
    assert_eq!(r.sorted(), ["acme/button.js"]);
    assert_eq!(r.slice(r.get("acme/button.js").range), "acme/old.js", "the item replaces the path");

    assert!(run(&twig_fn("", "<img src={{ path('‸') }} />")).find("app.js").is_none());
    assert!(run(&twig_fn("", "<img src={{ 'images/‸' }} />")).items.is_empty());
}

#[test]
fn a_slash_in_an_asset_path_opens_the_list() {
    let r = run_with(&twig_fn("", "<img src={{ asset('images/‸') }} />"), "src/Ui/HomePage.phem", Some('/'));
    assert!(r.find("images/logo.svg").is_some());
}

#[test]
fn an_operator_as_a_trigger_character_opens_no_list() {
    let trig = |source: &str, c| run_with(source, "src/Ui/HomePage.phem", Some(c));
    assert!(trig(&twig_fn("", "{{ s.likes >|"), '>').items.is_empty());
    assert!(trig(&twig_fn("", "{{ s.likes <|"), '<').items.is_empty());
    assert!(trig(&twig_fn("", "{{ s.likes /|"), '/').items.is_empty());
    assert!(trig(&twig_fn("", "{{ s.likes %|"), '%').items.is_empty());
    assert!(trig(&twig_fn("", "{%|"), '%').find("for").is_some());
    assert!(trig(&format!("{TWIG_USES}function HomePage(Scientist $s)\n{{\n    $s->|\n}}\n"), '>').find("name").is_some());
}

// --- Completion: HTML -----------------------------------------------------------------------------

fn html_fn(markup: &str) -> String {
    format!("{PAGE}function HomePage()\n{{\n    return {markup}\n}}\n")
}

#[test]
fn a_tag_shows_the_html_elements_and_the_components() {
    let r = run(&html_fn("<div><|"));
    assert_eq!(snippet(r.get("section")), "section$1>$0</section>");
    assert_eq!(snippet(r.get("img")), "img$1 />$0");
    assert!(r.find("Layout").is_some());

    assert_eq!(snippet(run(&html_fn("<div><inp| type=\"text\" />")).get("input")), "input");
    assert!(run(&html_fn("<div><Lay|")).find("section").is_none());
}

#[test]
fn the_attributes_of_an_html_element() {
    let r = run(&html_fn("<input |"));
    for label in ["type", "name", "placeholder", "id", "class", "className", "aria-label", "onChange", "key"] {
        assert!(r.find(label).is_some(), "{label}");
    }

    assert!(r.find("href").is_none());
    assert_eq!(snippet(r.get("required")), "required");
    assert_eq!(snippet(r.get("type")), "type=\"${1}\"");
    assert_eq!(snippet(r.get("style")), "style={{ {${1}} }}");

    let a = run(&html_fn("<a href=\"/\" |"));
    assert!(a.find("href").is_none(), "an attribute that is set");
    assert!(a.find("target").is_some());
}

#[test]
fn the_values_of_an_enumerated_attribute() {
    let r = run(&html_fn("<input type=\"|"));
    assert!(r.find("email").is_some());
    assert!(r.find("checkbox").is_some());

    let r = run(&html_fn("<button type=\"s|\""));
    assert_eq!(r.labels(), ["submit", "button", "reset"]);
    let s = r.text.find("s\"").unwrap();
    assert_eq!(r.get("submit").range, (s, s + 1));

    assert!(run(&html_fn("<a target=\"|")).find("_blank").is_some());
    assert!(run(&html_fn("<input value=\"|")).items.is_empty());
    assert!(run(&html_fn("<input constructor=\"|")).items.is_empty());
    assert!(run(&html_fn("<input type=\"{{ |")).items.iter().all(|i| i.kind != ItemKind::Value));
}

// --- Completion: the built-in controllers ---------------------------------------------------------

#[test]
fn data_controller_shows_the_built_in_controllers() {
    let r = run(&html_fn("<div data-controller=\"phem-|\">"));
    assert_eq!(r.items.len(), 44, "the built-in controllers and `clipboard` of the app");
    assert_eq!(r.labels()[..3], ["phem-accordion", "phem-autofocus", "phem-avatar"]);
    let dialog = r.get("phem-dialog");
    assert_eq!((dialog.kind, dialog.detail.as_str(), dialog.insert.as_deref()), (ItemKind::Value, "opens a native `<dialog>` as a modal", Some("phem-dialog")));
    assert!(dialog.documentation.as_ref().unwrap().contains("https://phem.dev/controllers#open-a-modal-dialog"));
    assert_eq!(r.slice(dialog.range), "phem-", "the range replaces the word");

    // The value is a list: a name that it has does not show again.
    let r = run(&html_fn("<div data-controller=\"phem-dialog phem-|\">"));
    assert!(r.find("phem-dialog").is_none() && r.find("phem-toast").is_some());
    assert_eq!(r.slice(r.get("phem-toast").range), "phem-");
    let r = run(&html_fn("<div data-controller=\"| phem-dialog\">"));
    assert!(r.find("phem-dialog").is_none() && r.find("phem-toast").is_some());
    assert_eq!(r.slice(r.get("phem-toast").range), "");

    // Also on a component (its rest prop takes the attribute), and not in a value with Twig code.
    assert!(run(&button_fn("<Button data-controller=\"|\" />")).find("phem-tooltip").is_some());
    assert!(run(&html_fn("<div data-controller=\"{{ name }} |\">")).items.is_empty());
}

#[test]
fn a_controller_element_shows_its_values() {
    let r = run(&html_fn("<div data-controller=\"phem-dialog\" |>"));
    let open = r.get("data-phem-dialog-open-value");
    assert_eq!((snippet(open), open.detail.as_str(), open.sort_text.as_str()), ("data-phem-dialog-open-value=\"${1}\"", "Boolean value of phem-dialog", "1data-phem-dialog-open-value"));
    assert!(open.documentation.as_ref().unwrap().contains("`open` value of `phem-dialog` (Boolean)"));
    assert!(r.find("data-phem-dialog-swipe-direction-value").is_some());
    assert!(r.find("data-phem-popover-open-value").is_none(), "Stimulus reads a value only on the element of its controller");

    // Two controllers on the tag, and a value that is there already.
    let r = run(&html_fn("<div data-controller=\"phem-dialog phem-popover\" data-phem-dialog-open-value=\"true\" |>"));
    assert!(r.find("data-phem-popover-open-value").is_some() && r.find("data-phem-popover-side-value").is_some());
    assert!(r.find("data-phem-dialog-open-value").is_none() && r.find("data-phem-dialog-modal-value").is_some());

    // The controllers of the tag are after the cursor.
    let r = run(&html_fn("<div | data-controller=\"phem-dialog\">"));
    assert!(r.find("data-phem-dialog-open-value").is_some());
    assert_eq!(r.get("data-phem-dialog-target").sort_text, "1data-phem-dialog-target");
    assert!(run(&html_fn("<div |><p data-controller=\"phem-dialog\">")).find("data-phem-dialog-open-value").is_none(), "another tag");
    assert!(run(&html_fn("<div | data-controller=\"{{ name }}\">")).items.iter().all(|i| !i.label.ends_with("-value")), "Twig code");

    // Not the values of a controller of an element around the tag.
    let r = run(&html_fn("<div data-controller=\"phem-dialog\"><button |"));
    assert!(r.find("data-phem-dialog-open-value").is_none());
    assert!(run(&html_fn("<div |")).items.iter().all(|i| !i.label.ends_with("-value")));
}

#[test]
fn an_element_shows_the_target_attributes() {
    let r = run(&html_fn("<div data-controller=\"phem-dialog\"><section><button |"));
    let dialog = r.get("data-phem-dialog-target");
    let popover = r.get("data-phem-popover-target");
    assert_eq!((snippet(dialog), dialog.detail.as_str()), ("data-phem-dialog-target=\"${1}\"", "Part (target) of phem-dialog"));
    assert_eq!((dialog.sort_text.as_str(), popover.sort_text.as_str()), ("1data-phem-dialog-target", "5data-phem-popover-target"));
    assert!(dialog.sort_text < popover.sort_text, "the controllers of the elements around the tag come first");
    assert!(dialog.retrigger && popover.retrigger, "the list of the parts opens");
    assert!(r.find("data-phem-confirm-target").is_none(), "a controller with no part");

    // The controller of the tag is also in scope. A closed element is not.
    let r = run(&html_fn("<div data-controller=\"phem-popover\" |"));
    assert_eq!(r.get("data-phem-popover-target").sort_text, "1data-phem-popover-target");
    let r = run(&html_fn("<div><p data-controller=\"phem-popover\">a</p><button |"));
    assert_eq!(r.get("data-phem-popover-target").sort_text, "5data-phem-popover-target");

    // The item replaces the whole name at the cursor.
    let r = run(&html_fn("<div data-controller=\"phem-dialog\" data-phem-|dialog-target>"));
    assert_eq!(r.slice(r.get("data-phem-dialog-target").range), "data-phem-dialog-target");

    // Not on a component.
    assert!(run(&button_fn("<Button |")).find("data-phem-dialog-target").is_none());
}

#[test]
fn a_target_attribute_shows_the_parts() {
    let r = run(&html_fn("<button data-phem-dialog-target=\"|\">"));
    assert_eq!(r.labels(), ["trigger", "popup", "viewport", "backdrop", "close", "title", "description", "content", "payload", "swipeArea"]);
    let popup = r.get("popup");
    assert_eq!((popup.kind, popup.detail.as_str(), popup.insert.as_deref()), (ItemKind::Value, "part of phem-dialog", Some("popup")));

    // `phem-context-menu` extends `phem-menu`: it has its parts.
    let menu = run(&html_fn("<div data-phem-menu-target=\"|\">"));
    assert_eq!(run(&html_fn("<div data-phem-context-menu-target=\"|\">")).labels(), menu.labels());
    assert!(menu.find("groupLabel").is_some());

    // A part that the value has does not show again.
    let r = run(&html_fn("<button data-phem-dialog-target=\"trigger clo|\">"));
    assert!(r.find("trigger").is_none());
    assert_eq!(r.slice(r.get("close").range), "clo");

    assert!(run(&html_fn("<button data-phem-missing-target=\"|\">")).items.is_empty());
    assert!(run(&html_fn("<button data-phem-dialog-open-value=\"|\">")).items.is_empty(), "the values of a value are not in the list");
}

#[test]
fn a_minus_opens_the_list_only_in_an_attribute() {
    let trig = |source: &str| run_with(source, "src/Ui/HomePage.phem", Some('-'));
    assert!(trig(&format!("{PAGE}function f($a, $b)\n{{\n    return $a-|\n}}\n")).items.is_empty(), "PHP code");
    assert!(trig(&twig_fn("", "{{ s.likes -|")).items.is_empty(), "Twig code");
    assert!(trig(&html_fn("<div><p>a-|")).items.is_empty(), "text");

    assert!(trig(&html_fn("<div data-controller=\"phem-|\">")).find("phem-dialog").is_some());
    assert!(trig(&html_fn("<div data-controller=\"phem-dialog\" data-phem-|")).find("data-phem-dialog-open-value").is_some());
}

// --- Completion: the values of a backed enum prop -------------------------------------------------

const BUTTON_USES: &str = "<?phem\nnamespace App\\Ui;\n\nuse App\\Ui\\Common\\Badge;\n\nuse function App\\Ui\\Common\\Button;\n\n";

fn button_fn(markup: &str) -> String {
    format!("{BUTTON_USES}function HomePage()\n{{\n    return {markup};\n}}\n")
}

/// A page with a component that has a prop of an enum of a PHP file.
fn tone_fn(markup: &str) -> String {
    format!("{PAGE}use App\\Enum\\Tone;\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Note(Tone $tone)\n{{\n    return <p />;\n}}\n\nfunction HomePage()\n{{\n    return {markup};\n}}\n")
}

#[test]
fn the_values_of_a_backed_enum_prop() {
    let r = run(&button_fn("<Button label=\"Save\" variant=\"|\" className=\"w-full\" />"));
    assert_eq!(r.labels(), ["primary", "outline"], "in the order of the enum");
    let outline = r.get("outline");
    assert_eq!((outline.kind, outline.detail.as_str(), outline.insert.as_deref()), (ItemKind::EnumMember, "Variant::Outline", Some("outline")));
    assert_eq!(r.slice(outline.range), "");
    assert_eq!(r.get("primary").documentation.as_deref(), Some("The main action."));
    assert_eq!(outline.documentation, None);

    let r = run(&button_fn("<Button variant=\"out|\" />"));
    assert_eq!(r.slice(r.get("outline").range), "out");
    let r = run(&button_fn("<Button variant=\"o|ut\" />"));
    assert_eq!(r.slice(r.get("outline").range), "out", "up to the closing quote");

    let r = run(&button_fn("<Button level=\"|\" />"));
    assert_eq!(r.labels(), ["1", "3"]);
    assert_eq!(r.get("3").detail, "Level::High");

    // A nullable type of a class component.
    assert_eq!(run(&button_fn("<Badge variant=\"|\" />")).labels(), ["primary", "outline"]);
}

#[test]
fn no_values_for_other_props() {
    for (markup, why) in [
        ("<Button size=\"|\" />", "a pure enum"),
        ("<Button computed=\"|\" />", "a case with a computed value"),
        ("<Button label=\"|\" />", "a string prop"),
        ("<Button tone=\"|\" />", "an unknown prop"),
        ("<Missing variant=\"|\" />", "an unknown component"),
        ("<Button variant=\"x{{ v }}|\" />", "a value with Twig code"),
        ("<Button.variant variant=\"|\" />", "a slot tag"),
    ] {
        assert!(run(&button_fn(markup)).items.is_empty(), "{why}");
    }

    let r = run(&button_fn("<Button variant={{ | }} />"));
    assert!(r.items.iter().all(|i| i.kind != ItemKind::EnumMember), "Twig code");
}

#[test]
fn an_enum_of_a_php_file_gives_its_values() {
    let r = run(&tone_fn("<Note tone=\"|\" />"));
    assert_eq!(r.labels(), ["calm", "loud"]);
    assert_eq!(r.get("loud").detail, "Tone::Loud");
}

#[test]
fn a_backed_enum_prop_writes_a_quoted_value() {
    let r = run(&button_fn("<Button |"));
    let variant = r.get("variant");
    assert_eq!(snippet(variant), "variant=\"${1}\"");
    assert!(variant.retrigger, "the list of the values opens");
    assert_eq!(snippet(r.get("level")), "level=\"${1}\"");
    assert_eq!(snippet(r.get("size")), "size={{ ${1} }}", "a pure enum");
    assert_eq!(snippet(r.get("computed")), "computed={{ ${1} }}");
    assert!(!r.get("label").retrigger && !r.get("size").retrigger && !r.get("key").retrigger);

    // A required prop in the snippet of the tag.
    assert_eq!(snippet(run(&tone_fn("<No|")).get("Note")), "Note tone=\"${1}\" />$0");
}

#[test]
fn the_values_are_the_values_of_e018() {
    let button = FILES.iter().find(|(name, _)| *name == "src/Ui/Common/Button.phem").unwrap().1;
    let page = button_fn("<Button variant=\"zz\" />");
    let inputs = vec![phemc_codegen::SourceInput::app("Ui/Common/Button.phem", button), phemc_codegen::SourceInput::app("Ui/HomePage.phem", page.as_str())];
    let (_, files) = phemc_codegen::compile(inputs);
    let diags: Vec<_> = files.iter().flat_map(|f| &f.diags).collect();
    let e018 = diags.iter().find(|d| d.code == "E018").unwrap_or_else(|| panic!("no E018: {diags:?}"));

    let r = run(&page.replace("zz", "|"));
    assert_eq!(e018.help.as_deref(), Some(format!("its values are: {}", r.labels().join(", ")).as_str()));
}

// --- Definition and hover ------------------------------------------------------------------------

fn at(source: &str, file: &str) -> Option<Symbol> {
    let (text, offset) = cursor(source);
    let project = Project::load(root());
    let index = Index::new(&project, Source::new(root().join(file), text));
    symbol_at(&index, offset)
}

fn at_page(source: &str) -> Symbol {
    at(source, "src/Ui/HomePage.phem").expect("no symbol")
}

/// The file and the line text from the location.
fn target(s: &Symbol, current: &str) -> (String, String) {
    let loc = s.location.as_ref().expect("no location");
    let text = if loc.file == root().join("src/Ui/HomePage.phem") { cursor(current).0 } else { std::fs::read_to_string(&loc.file).unwrap() };
    let line_end = text[loc.offset..].find('\n').map_or(text.len(), |i| loc.offset + i);
    (loc.file.strip_prefix(root()).unwrap().display().to_string(), text[loc.offset..line_end].to_string())
}

fn line_of(s: &Symbol, current: &str) -> usize {
    let (text, _) = cursor(current);
    text[..s.location.as_ref().unwrap().offset].matches('\n').count()
}

fn hover(s: &Symbol) -> &str {
    s.hover.as_deref().unwrap()
}

const DEF_USES: &str = "<?phem\nnamespace App\\Ui;\n\nuse App\\Model\\Scientist;\nuse App\\Repository\\ScientistRepository;\n\nuse function App\\Ui\\Common\\Layout;\n\n";

fn def_fn(markup: &str, body: &str) -> String {
    format!("{DEF_USES}function HomePage(Scientist $s, ScientistRepository $repo)\n{{\n{body}    return {markup};\n}}\n")
}

fn pair(file: &str, line: &str) -> (String, String) {
    (file.to_string(), line.to_string())
}

#[test]
fn a_tag_of_a_replaced_component_goes_to_the_replacement() {
    let src = |tag: &str, inner: &str| {
        format!("{PAGE}use Phem\\Attribute\\Component;\nuse Phem\\Html;\n\n#[Component]\nfunction Plate(?Html $children = null) {{ return <div>{{{{ children }}}}</div>; }}\n\n#[Component(replaces: Plate::class)]\nfunction MyPlate(?Html $children = null) {{ return <{inner}>{{{{ children }}}}</Plate>; }}\n\nfunction HomePage() {{ return <{tag} />; }}\n")
    };

    // A tag of the original: the replacement, and the hover shows both.
    let page = src("Pla‸te", "Plate");
    let r = at_page(&page);
    assert_eq!(target(&r, &page).1, "MyPlate(?Html $children = null) { return <Plate>{{ children }}</Plate>; }");
    assert!(hover(&r).starts_with("```php\n#[Component]\nfunction MyPlate("), "{}", hover(&r));
    assert!(hover(&r).contains("Replaces `App\\Ui\\Plate`:\n\n```php\n#[Component]\nfunction Plate("), "{}", hover(&r));

    // In the replacement: the tag stays the original.
    let page = src("Plate", "Pla‸te");
    let r = at_page(&page);
    assert_eq!(target(&r, &page).1, "Plate(?Html $children = null) { return <div>{{ children }}</div>; }");
    assert!(hover(&r).contains("Replaced by `App\\Ui\\MyPlate` in the other tags"), "{}", hover(&r));

    // Two replacements are an error of the compiler: the tag goes to the original.
    let page = src("Pla‸te", "Plate") + "\n#[Component(replaces: Plate::class)]\nfunction OtherPlate(?Html $children = null) { return <b />; }\n";
    let r = at_page(&page);
    assert_eq!(target(&r, &page).1, "Plate(?Html $children = null) { return <div>{{ children }}</div>; }");
}

#[test]
fn a_tag_in_a_parent_class_or_a_trait_of_a_replacement_stays_the_original() {
    let src = |base: &str, part: &str| {
        format!("{PAGE}use Phem\\Attribute\\Component;\nuse Phem\\Node;\n\n#[Component]\nfunction Plate() {{ return <div />; }}\n\nabstract class Base\n{{\n    public function render(): Node {{ return <{base} />; }}\n}}\n\ntrait Parts\n{{\n    public function part(): Node {{ return <{part} />; }}\n}}\n\n#[Component(replaces: Plate::class)]\nfinal class MyPlate extends Base\n{{\n    use Parts;\n}}\n\nfunction HomePage() {{ return <Plate />; }}\n")
    };

    for page in [src("Pla‸te", "Plate"), src("Plate", "Pla‸te")] {
        let r = at_page(&page);
        assert_eq!(target(&r, &page).1, "Plate() { return <div />; }", "{page}");
        assert!(hover(&r).contains("Replaced by `App\\Ui\\MyPlate` in the other tags"), "{}", hover(&r));
    }
}

#[test]
fn a_replacement_that_the_compiler_refuses_changes_no_tag() {
    let plate = "#[Component]\nfunction Plate() { return <div />; }\n";
    let my_plate = "#[Component(replaces: Plate::class)]\nfunction MyPlate() { return <b />; }\n";
    let cases = [
        (format!("{plate}#[Component(replaces: null)]\nfunction MyPlate() {{ return <b />; }}\n"), "Pla‸te", "Plate() { return <div />; }"),
        ("#[Component(replaces: Plate::class)]\nfunction Plate() { return <div />; }\n".to_string(), "Pla‸te", "Plate() { return <div />; }"),
        // The replacement of a replacement: MyPlate stays MyPlate.
        (format!("{plate}{my_plate}#[Component(replaces: MyPlate::class)]\nfunction OtherPlate() {{ return <b />; }}\n"), "My‸Plate", "MyPlate() { return <b />; }"),
        (format!("{plate}#[Page('/my'), Component(replaces: Plate::class)]\nfunction MyPlate() {{ return <b />; }}\n"), "Pla‸te", "Plate() { return <div />; }"),
    ];

    for (i, (decls, tag, line)) in cases.iter().enumerate() {
        let page = format!("{PAGE}use Phem\\Attribute\\{{Component, Page}};\n\n{decls}\nfunction HomePage() {{ return <{tag} />; }}\n");
        let r = at_page(&page);
        assert_eq!(target(&r, &page).1, *line, "case {i}");
        assert!(!hover(&r).contains("Replaces"), "case {i}: {}", hover(&r));
    }
}

#[test]
fn a_replacement_takes_a_string_or_a_class_name() {
    let plate = "#[Component]\nfunction Plate() { return <div />; }\n";
    for arg in ["replaces: Plate::class", "Plate::class", "\\App\\Ui\\Plate::class", "'App\\Ui\\Plate'", "\"\\\\App\\\\Ui\\\\Plate\""] {
        let page = format!("{PAGE}use Phem\\Attribute\\Component;\n\n{plate}#[Component({arg})]\nfunction MyPlate() {{ return <b />; }}\n\nfunction HomePage() {{ return <Pla‸te />; }}\n");
        let r = at_page(&page);
        assert_eq!(target(&r, &page).1, "MyPlate() { return <b />; }", "{arg}");
    }
}

#[test]
fn a_replacement_that_the_compiler_cannot_read_or_of_a_builtin_changes_no_tag() {
    // `self::class` is E017: the tag stays the original.
    let page = format!("{PAGE}use Phem\\Attribute\\Component;\nuse Phem\\Node;\n\n#[Component]\nfinal class Plate {{ public function render(): Node {{ return <div />; }} }}\n\n#[Component(replaces: self::class)]\nfinal class MyPlate {{ public function render(): Node {{ return <b />; }} }}\n\nfunction HomePage() {{ return <Pla‸te />; }}\n");
    let r = at_page(&page);
    assert!(!hover(&r).contains("Replaces"), "{}", hover(&r));

    // A built-in component cannot be replaced (E017).
    let page = format!("{PAGE}use Phem\\Attribute\\Component;\nuse Phem\\Html;\nuse Phem\\Root;\n\n#[Component(replaces: Root::class)]\nfunction MyRoot(?Html $children = null, mixed ...$rest) {{ return <b />; }}\n\nfunction HomePage() {{ return <Ro‸ot />; }}\n");
    let r = at_page(&page);
    assert!(r.location.is_none() && !hover(&r).contains("Replaces"), "{}", hover(&r));
}

#[test]
fn a_prop_or_a_slot_of_a_replaced_tag_goes_to_the_replacement() {
    let src = |signature: &str, tag: &str| {
        format!("{PAGE}use Phem\\Attribute\\Component;\nuse Phem\\Html;\n\n#[Component]\nfunction Plate(string $title = '', ?Html $children = null, ?Html $footer = null) {{ return <div />; }}\n\n#[Component(replaces: Plate::class)]\nfunction MyPlate({signature}) {{ return <b />; }}\n\nfunction HomePage() {{ return {tag}; }}\n")
    };
    let own = "string $title = '', ?Html $children = null, ?Html $footer = null";
    let page = src(own, "<Plate ti‸tle=\"x\" />");
    let r = at_page(&page);
    assert_eq!(target(&r, &page).1, "$title = '', ?Html $children = null, ?Html $footer = null) { return <b />; }");
    assert!(hover(&r).contains("Prop of `App\\Ui\\MyPlate`, the replacement of `App\\Ui\\Plate`"), "{}", hover(&r));

    let page = src(own, "<Plate><Plate.foo‸ter>x</Plate.footer></Plate>");
    let r = at_page(&page);
    assert_eq!(target(&r, &page).1, "$footer = null) { return <b />; }");
    assert!(hover(&r).contains("Slot of `App\\Ui\\MyPlate`, the replacement of `App\\Ui\\Plate`"), "{}", hover(&r));

    // The replacement takes the prop in its rest prop: the prop of the original.
    let page = src("?Html $children = null, ?Html $footer = null, mixed ...$rest", "<Plate ti‸tle=\"x\" />");
    let r = at_page(&page);
    assert_eq!(target(&r, &page).1, "$title = '', ?Html $children = null, ?Html $footer = null) { return <div />; }");
    assert!(hover(&r).contains("Prop of `App\\Ui\\Plate`") && !hover(&r).contains("the replacement"), "{}", hover(&r));
}

#[test]
fn a_component_tag_goes_to_the_component() {
    let src = def_fn("<Lay‸out title=\"x\"></Layout>", "");
    let r = at_page(&src);
    let layout = pair("src/Ui/Common/Layout.phem", "Layout(string $title, ?Html $children = null, ?Html $footer = null)");
    assert_eq!(target(&r, &src), layout);
    assert!(hover(&r).contains("function Layout(string $title"));

    let src = def_fn("<Layout title=\"x\"></Lay‸out>", "");
    assert_eq!(target(&at_page(&src), &src), layout);

    let src = def_fn("<Layout title=\"x\"><Layout.foo‸ter>a</Layout.footer></Layout>", "");
    assert_eq!(target(&at_page(&src), &src), pair("src/Ui/Common/Layout.phem", "$footer = null)"));

    // A named slot as a prop.
    let src = def_fn("<Layout title=\"x\" foo‸ter={{ <em>a</em> }} />", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Ui/Common/Layout.phem", "$footer = null)"));
    assert!(hover(&r).contains("Slot of `App\\Ui\\Common\\Layout`"), "{}", hover(&r));

    // The children as a prop.
    let src = def_fn("<Layout title=\"x\" chil‸dren={{ <p>a</p> }} />", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Ui/Common/Layout.phem", "$children = null, ?Html $footer = null)"));
    assert!(hover(&r).contains("?Html $children"), "{}", hover(&r));
}

#[test]
fn the_builtin_dynamic_tag_needs_its_tag() {
    let r = run(&format!("{PAGE}function Button()\n{{\n    return <Dyn|;\n}}\n"));
    let item = r.get("Dynamic");
    assert_eq!(item.detail, "Phem\\Dynamic");
    assert!(item.documentation.as_ref().unwrap().contains("tag name is a value"));
    assert!(apply(&r.text, item).contains("namespace App\\Ui;\n\nuse Phem\\Dynamic;\n"));
}

#[test]
fn the_builtin_image_tag_is_completed_with_its_import() {
    let r = run(&format!("{PAGE}function Hero()\n{{\n    return <Ima|;\n}}\n"));
    let item = r.get("Image");
    assert_eq!(item.detail, "Phem\\Image");
    assert!(item.documentation.as_ref().unwrap().contains("Early Hints"));
    assert!(apply(&r.text, item).contains("namespace App\\Ui;\n\nuse Phem\\Image;\n"));
}

#[test]
fn the_builtin_root_tag_has_a_hover_and_no_location() {
    let src = DEF_USES.replace("use App\\Model", "use Phem\\{Html, Root};\nuse App\\Model")
        + "function Document(?Html $children = null)\n{\n    return <body><Ro‸ot tag=\"main\">{{ children }}</Root></body>;\n}\n";
    let r = at_page(&src);
    assert!(r.location.is_none());
    assert!(hover(&r).contains("final class Root"));
    assert!(hover(&r).contains("root element of the page"));

    let src = DEF_USES.replace("use App\\Model", "use Phem\\Root;\nuse App\\Model") + "function Document()\n{\n    return <Root ta‸g=\"main\" />;\n}\n";
    let tag = at_page(&src);
    assert!(hover(&tag).contains("Prop of `Phem\\Root`"));
    assert!(tag.location.is_none());
}

#[test]
fn the_hover_of_an_error_page_shows_its_statuses_and_no_route() {
    let src = format!("{DEF_USES}use Phem\\Attribute\\ErrorPage;\n\n#[ErrorPage(404, path: '/admin')]\n#[ErrorPage]\nfunction NotFound(int $status) {{ return <p />; }}\n\nfunction HomePage() {{ return <NotF‸ound />; }}\n");
    let r = at_page(&src);
    assert!(hover(&r).contains("#[ErrorPage]\nfunction NotFound(int $status)"), "{}", hover(&r));
    assert!(hover(&r).contains("Error page: `404, path: '/admin'`, all the statuses"), "{}", hover(&r));
    assert!(!hover(&r).contains("\n\nPage"), "an error page has no route: {}", hover(&r));
}

#[test]
fn a_prop_goes_to_the_parameter_or_the_property() {
    let src = def_fn("<Layout ti‸tle=\"x\" />", "");
    assert_eq!(target(&at_page(&src), &src), pair("src/Ui/Common/Layout.phem", "$title, ?Html $children = null, ?Html $footer = null)"));

    let src = format!("{DEF_USES}use App\\Ui\\Common\\Counter;\n\nfunction HomePage()\n{{\n    return <Counter ma‸x={{{{ 3 }}}} />;\n}}\n");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Ui/Common/Counter.phem", "$max;"));
    assert!(hover(&r).contains("int $max"));
    assert!(hover(&r).contains("required"));
}

#[test]
fn a_twig_variable_goes_to_its_php_declaration() {
    let src = def_fn("<p>{{ s‸.name }}</p>", "");
    let r = at_page(&src);
    assert_eq!(r.location.as_ref().unwrap().file, root().join("src/Ui/HomePage.phem"));
    assert!(hover(&r).contains("Scientist $s"));

    let src = def_fn("<p>{{ s.prof‸ession }}</p>", "");
    assert_eq!(target(&at_page(&src), &src), pair("src/Model/Scientist.php", "$profession,"));

    let src = def_fn("<p>{{ s.full‸Name }}</p>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Model/Scientist.php", "getFullName(): string"));
    assert!(hover(&r).contains("The name and the profession."));

    let src = def_fn("<ul>{% for x in repo.all %}<li>{{ x.sl‸ug }}</li>{% endfor %}</ul>", "");
    assert_eq!(target(&at_page(&src), &src), pair("src/Model/HasSlug.php", "slug(): string"));

    let src = def_fn("<p>{{ user.na‸me }}</p>", "    $user = ['name' => 'Hedy'];\n");
    assert_eq!(line_of(&at_page(&src), &src), 10);
}

#[test]
fn a_handler_goes_to_the_method() {
    let src = "<?phem\nnamespace App\\Ui\\Common;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfinal class Counter3\n{\n    public function increment(): void\n    {\n    }\n\n    public function render()\n    {\n        return <button onClick={{ incre‸ment }}>+</button>;\n    }\n}\n";
    let r = at(src, "src/Ui/Common/Counter3.phem").unwrap();
    assert_eq!(line_of(&r, src), 8);
    assert!(hover(&r).contains("public function increment(): void"));
}

#[test]
fn php_names_classes_members_functions_and_variables() {
    let check = |body: &str, expected: (&str, &str)| {
        let src = def_fn("<p />", body);
        assert_eq!(target(&at_page(&src), &src), pair(expected.0, expected.1), "{body}");
    };

    let src = def_fn("<p />", "    $x = new Scien‸tist('a', 'b');\n");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Model/Scientist.php", "Scientist extends Person"));
    assert!(hover(&r).contains("class App\\Model\\Scientist extends Person"));
    assert!(hover(&r).contains("A scientist."));

    check("    $all = $repo->a‸ll();\n", ("src/Repository/ScientistRepository.php", "all(): array"));
    check("    $n = $s->li‸kes;\n", ("src/Model/Scientist.php", "$likes = 0,"));
    check("    $n = Scientist::MAX_LI‸KES;\n", ("src/Model/Scientist.php", "MAX_LIKES = 10;"));
    check("    $n = $s->a‸ge();\n", ("src/Model/Person.php", "age(): int"));
    check("    $n = $s->sta‸tus->name;\n", ("src/Model/Scientist.php", "$status = Status::Active;"));

    let src = def_fn("<p />", "    $all = $re‸po->all();\n");
    assert!(hover(&at_page(&src)).contains("ScientistRepository $repo"), "a variable before ->");

    let src = def_fn("<p />", "    $x = 1;\n    echo $‸x;\n");
    assert_eq!(line_of(&at_page(&src), &src), 10);

    let src = "<?phem\nnamespace App\\Ui;\n\nuse App\\Model\\Scien‸tist;\n";
    assert_eq!(target(&at_page(src), src), pair("src/Model/Scientist.php", "Scientist extends Person"));

    let src = "<?phem\nnamespace App\\Ui;\n\nuse function Acme\\slugify;\n\n$a = slug‸ify(\"x\");\n";
    assert_eq!(target(&at_page(src), src), pair("vendor/acme/lib/functions.php", "slugify(string $s): string { return $s; }"));
}

#[test]
fn hover_for_twig_filters_functions_tests_tags_and_html() {
    let h = |markup: &str| hover(&at_page(&def_fn(markup, ""))).to_string();
    assert!(h("<p>{{ s.name|up‸per }}</p>").contains("uppercase"));
    assert!(h("<p>{{ pa‸th(\"x\") }}</p>").contains("path(name"));
    assert!(h("<p>{% if s is emp‸ty %}{% endif %}</p>").contains("empty"));
    assert!(h("<p>{% fo‸r a in b %}{% endfor %}</p>").contains("Loop over"));
    assert!(h("<p>{% for a in b %}{% endf‸or %}</p>").contains("end of the {% for %} block"));
    assert!(h("<p>{% phem_component 'A' %}{% endphem_comp‸onent %}</p>").contains("end of the {% phem_component %} block"));
    assert!(h("<sec‸tion />").contains("A generic section"));
    assert!(h("<button onCl‸ick={{ x }} />").contains("Phem event"));
    assert!(h("<button onCl‸ick={{ x }} />").contains("`Phem\\Reply`"));
}

#[test]
fn hover_for_the_controllers() {
    let dialog = "<div data-controller=\"phem-toast phem-dialog\" data-phem-dialog-dismiss-value=\"false\"><dialog data-phem-dialog-target=\"popup\"></dialog></div>";
    let h = |mark: &str, with: &str| {
        let r = at_page(&def_fn(&dialog.replacen(mark, with, 1), ""));
        assert!(r.location.is_none());

        hover(&r).to_string()
    };

    // The name of a controller.
    let text = h("phem-dialog\"", "phem-dia‸log\"");
    assert!(text.starts_with("`phem-dialog` opens a native `<dialog>` as a modal.\n\nEnable it in `assets/controllers.json`."), "{text}");
    assert!(text.ends_with("(https://phem.dev/controllers#open-a-modal-dialog)"), "{text}");
    assert!(h("phem-toast", "phem-to‸ast").starts_with("`phem-toast` shows short messages"));

    // A `-target` attribute, and the name of a part.
    assert!(h("dialog-target", "dialog-tar‸get").contains("Part (target) of `phem-dialog`: `trigger`, `popup`"));
    let text = h("\"popup\"", "\"pop‸up\"");
    assert!(text.contains("data-phem-dialog-target=\"popup\"") && text.contains("Part (target) of `phem-dialog`\n\n[https://phem.dev/controllers#open-a-modal-dialog]"), "{text}");

    // A `-value` attribute.
    let text = h("dismiss-value", "dis‸miss-value");
    assert!(text.contains("`dismiss` value of `phem-dialog` (Boolean)") && text.contains("https://phem.dev/controllers#open-a-modal-dialog"), "{text}");

    assert!(h("data-controller", "data-contr‸oller").contains("Stimulus controllers"));

    // On the tag of a component, which can give the attributes to an element.
    let on_button = |markup: &str| at(&button_fn(markup), "src/Ui/HomePage.phem").and_then(|s| s.hover).unwrap_or_default();
    assert!(on_button("<Button data-phem-dialog-tar‸get=\"trigger\" />").contains("Part (target) of `phem-dialog`"));
    assert!(on_button("<Button data-phem-dialog-target=\"tri‸gger\" />").contains("Part (target) of `phem-dialog`"));
    assert!(on_button("<Button data-contr‸oller=\"phem-dialog\" />").contains("Stimulus controllers"));
    assert_eq!(on_button("<Button ti‸tle=\"a\" />"), "", "not a prop, and not an attribute of a controller");

    // No hover for another word of a value.
    for markup in ["<div data-controller=\"my-con‸troller\" />", "<div data-phem-dialog-target=\"mis‸sing\" />", "<div data-phem-dialog-dismiss-value=\"fa‸lse\" />", "<div title=\"phem-dia‸log\" />"] {
        assert!(at(&def_fn(markup, ""), "src/Ui/HomePage.phem").is_none(), "{markup}");
    }
}

#[test]
fn a_route_name_goes_to_the_page() {
    let src = def_fn("<a href={{ path('gall‸ery') }}>x</a>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Ui/Gallery/GalleryPage.phem", "GalleryPage"));
    assert!(hover(&r).contains("/gallery"));
}

#[test]
fn the_controllers_of_the_app_complete_after_the_built_in_controllers() {
    let r = run(&html_fn("<div data-controller=\"|\">"));
    assert_eq!(r.labels().last(), Some(&"clipboard"));
    let clipboard = r.get("clipboard");
    assert_eq!(clipboard.detail, "controller of the app");
    assert_eq!(clipboard.documentation.as_deref(), Some("`clipboard` is a controller of the app.\n\nCopies the text of its source.\n\nDefined in `assets/controllers/clipboard_controller.js`"));

    // Its parts and its values.
    assert_eq!(run(&html_fn("<input data-clipboard-target=\"|\" />")).labels(), ["source", "feedback"]);
    let r = run(&html_fn("<div data-controller=\"clipboard\" |>"));
    assert_eq!(r.get("data-clipboard-duration-value").detail, "Number value of clipboard");
    assert_eq!(r.get("data-clipboard-label-value").detail, "String value of clipboard");
    assert_eq!(r.get("data-clipboard-target").sort_text, "1data-clipboard-target");
}

#[test]
fn hover_and_definition_of_the_controllers_of_the_app() {
    let markup = "<div data-controller=\"clipboard\" data-clipboard-duration-value=\"2\"><input data-clipboard-target=\"source\" /></div>";
    let at_mark = |mark: &str, with: &str| at_page(&def_fn(&markup.replacen(mark, with, 1), ""));
    let file = "assets/controllers/clipboard_controller.js";

    let r = at_mark("\"clipboard\"", "\"clip‸board\"");
    assert_eq!(target(&r, ""), pair(file, "export default class extends Controller {"));
    assert!(hover(&r).ends_with("Defined in `assets/controllers/clipboard_controller.js`"));

    let r = at_mark("\"source\"", "\"sou‸rce\"");
    assert_eq!(target(&r, ""), pair(file, "source', 'feedback'];"));
    assert!(hover(&r).contains("Part (target) of `clipboard`"));

    let r = at_mark("duration-value", "dura‸tion-value");
    assert_eq!(target(&r, ""), pair(file, "duration: Number, label: { type: String, default: 'Copy' } };"));
    assert!(hover(&r).contains("`duration` value of `clipboard` (Number)"));

    let r = at_mark("clipboard-target", "clipboard-tar‸get");
    assert_eq!(target(&r, ""), pair(file, "export default class extends Controller {"));
}

#[test]
fn hover_and_definition_of_an_app_filter() {
    let src = def_fn("<p>{{ s.likes|mo‸ney }}</p>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Twig/AppExtension.php", "formatMoney(int $cents, string $currency = 'EUR'): string"));
    assert_eq!(hover(&r), "```twig\n|money(currency = 'EUR')\n```\n\nFormats an amount of cents as money.\n\n`App\\Twig\\AppExtension::formatMoney()`\n\nDefined in `src/Twig/AppExtension.php`");

    let src = def_fn("<p>{{ initi‸als('Ada') }}</p>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Twig/AppExtension.php", "initials(Environment $env, string $name, int $max = 2): string"));
    assert!(hover(&r).starts_with("```twig\ninitials(name, max = 2)\n```\n\nThe initials of a name."));

    let src = def_fn("<p>{% if s is week‸end %}{% endif %}</p>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Twig/AppExtension.php", "isWeekend(\\DateTimeInterface $date): bool"));
    assert!(hover(&r).starts_with("```twig\nis weekend\n```\n\n`App\\Twig\\AppExtension::isWeekend()`"));
}

#[test]
fn hover_and_definition_of_a_filter_of_get_filters() {
    let src = def_fn("<p>{{ s.likes|st‸ars }}</p>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Twig/LegacyExtension.php", "stars', [LegacyRuntime::class, 'stars']),"));
    assert_eq!(hover(&r), "```twig\n|stars(max = 5)\n```\n\nA rating as stars.\n\n`App\\Twig\\LegacyRuntime::stars()`\n\nDefined in `src/Twig/LegacyExtension.php`");
}

#[test]
fn definition_of_a_built_in_function_of_a_vendor_extension() {
    let src = def_fn("<p class={{ clas‸ses('a') }} />", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("vendor/phem/phem/src/Twig/PhemExtension.php", "classes', ClassList::of(...)),"));
    assert!(hover(&r).ends_with("Defined in `vendor/phem/phem/src/Twig/PhemExtension.php`"));

    // A built-in function that no vendor extension declares has no definition.
    assert!(at_page(&def_fn("<p>{{ pa‸th('x') }}</p>", "")).location.is_none());
}

#[test]
fn hover_and_definition_of_an_asset() {
    let r = at_page(&def_fn("<img src={{ asset('images/lo‸go.svg') }} />", ""));
    let location = r.location.as_ref().unwrap();
    assert_eq!((location.file.as_path(), location.offset), (root().join("assets/images/logo.svg").as_path(), 0));
    assert_eq!(r.range.1 - r.range.0, "images/logo.svg".len());
    assert!(hover(&r).starts_with("```text\nimages/logo.svg\n```\n\n`assets/images/logo.svg`\n\n![images/logo.svg](file://"), "{}", hover(&r));

    let r = at_page(&def_fn("<img src={{ asset('acme/but‸ton.js') }} />", ""));
    assert_eq!(r.location.as_ref().unwrap().file, root().join("vendor/acme/ui/assets/button.js"));
    assert_eq!(hover(&r), "```text\nacme/button.js\n```\n\n`vendor/acme/ui/assets/button.js`");

    assert!(at(&def_fn("<img src={{ asset('images/lg‸o.svg') }} />", ""), "src/Ui/HomePage.phem").is_none());

    // In a quoted attribute value.
    let r = at_page(&def_fn("<img src=\"{{ asset('images/lo‸go.svg') }}\" />", ""));
    assert_eq!(r.location.as_ref().unwrap().file, root().join("assets/images/logo.svg"));
}

#[test]
fn the_asset_paths_with_no_file() {
    let project = Project::load(root());
    let mapping = project.assets.mapping();
    let text = def_fn("<p><img src={{ asset('images/logo.svg') }} /><img src=\"{{ asset('images/lgo.svg') }}\" /><img src={{ asset(\"images/lgo.png\") }} /><img src={{ asset('types.d.ts') }} /><img src={{ asset('img/' ~ name) }} /><img src={{ asset('x.png', 'cdn') }} /><img src={{ asset('https://cdn.example.com/x.png') }} /><img src={{ asset('/x.png') }} />asset('text.png')</p>", "    // asset('comment.png')\n");

    let unknown: Vec<&str> = unknown_assets(&text, &mapping).iter().map(|u| &text[u.range.0..u.range.1]).collect();

    assert_eq!(unknown, ["images/lgo.svg", "images/lgo.png", "types.d.ts"], "not a concatenation, a package, a URL, an absolute path, a text or a comment");
}

#[test]
fn hover_and_definition_of_a_controller_route() {
    let src = def_fn("<a href={{ path('api_ex‸port') }}>x</a>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Controller/ApiController.php", "export(): Response { return new Response(); }"));
    assert_eq!(hover(&r), "```php\n#[Route('/api/export')]\n```\n\nThe route of `App\\Controller\\ApiController::export()`\n\nDefined in `src/Controller/ApiController.php`");

    // In a quoted attribute value.
    let src = def_fn("<a href=\"/en{{ path('api_ex‸port') }}\">x</a>", "");
    assert_eq!(target(&at_page(&src), &src), pair("src/Controller/ApiController.php", "export(): Response { return new Response(); }"));
}

#[test]
fn hover_and_definition_of_a_cached_route() {
    let src = def_fn("<a href={{ path('legal_te‸rms') }}>x</a>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Controller/LegalController.php", "terms(): Response { return new Response(); }"));
    assert_eq!(hover(&r), "```text\n/legal/terms\n```\n\nThe route of `App\\Controller\\LegalController::terms()`\n\nFrom the router cache `var/cache/dev/url_generating_routes.php`");
}

#[test]
fn hover_and_definition_of_a_cached_route_of_an_invokable_controller() {
    let src = def_fn("<a href={{ path('land‸ing') }}>x</a>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Controller/HomeController.php", "__invoke(): Response { return new Response(); }"));
    assert_eq!(hover(&r), "```text\n/landing\n```\n\nThe route of `App\\Controller\\HomeController::__invoke()`\n\nFrom the router cache `var/cache/dev/url_generating_routes.php`");
}

#[test]
fn hover_and_definition_of_a_cached_route_of_a_page() {
    let src = def_fn("<a href={{ path('routed_in_con‸fig') }}>x</a>", "");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Ui/Path/RoutedInConfigPage.phem", "RoutedInConfigPage"));
    assert_eq!(hover(&r), "```text\n/routed\n```\n\nThe route of `App\\Ui\\Path\\RoutedInConfigPage`\n\nFrom the router cache `var/cache/dev/url_generating_routes.php`");
}

#[test]
fn a_cached_route_with_no_controller() {
    let src = def_fn("<a href={{ path('no_contr‸oller') }}>x</a>", "");
    let r = at_page(&src);
    assert_eq!(hover(&r), "```text\n/none\n```\n\nFrom the router cache `var/cache/dev/url_generating_routes.php`");
    assert!(r.location.is_none());

    let r = run(&twig_fn("", "<a href={{ path('|') }}>x</a>"));
    assert_eq!(r.get("no_controller").documentation.as_deref(), Some("From the router cache `var/cache/dev/url_generating_routes.php`"));
}

#[test]
fn a_cached_route_of_a_service_has_no_definition() {
    let src = def_fn("<a href={{ path('_profiler_ho‸me') }}>x</a>", "");
    let r = at_page(&src);
    assert!(hover(&r).contains("The route of `web_profiler.controller.profiler::homeAction`"), "{}", hover(&r));
    assert!(r.location.is_none());

    // A controller class that is not a class of the app.
    let src = def_fn("<a href={{ path('blog_sh‸ow') }}>x</a>", "");
    let r = at_page(&src);
    assert!(hover(&r).starts_with("```text\n/blog/{slug}\n```\n\nThe route of `App\\Controller\\BlogController::show`"), "{}", hover(&r));
    assert!(r.location.is_none());

    // A method of a class outside the `autoload` directories (`autoload-dev`).
    let src = def_fn("<a href={{ path('fake_cac‸hed') }}>x</a>", "");
    let r = at_page(&src);
    assert!(hover(&r).contains("The route of `App\\Tests\\Fixtures\\FakeController::fake`"), "{}", hover(&r));
    assert!(r.location.is_none());
}

#[test]
fn an_app_item_replaces_a_builtin_item() {
    let src = def_fn("<p>{{ s.name|up‸per }}</p>", "");
    let r = at_page(&src);
    assert!(hover(&r).contains("The string in uppercase, with a suffix."));
    assert_eq!(target(&r, &src), pair("src/Twig/AppExtension.php", "shout(string $s, string $suffix = '!'): string"));
}

// --- The components of the installed packages ----------------------------------------------------

const BADGE: &str = "<?phem\nnamespace Acme\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Badge(string $label)\n{\n    return <b>{{ label }}</b>;\n}\n";

/// A project that installs the package `acme/ui` (with the `.phem` root `components`) in its
/// vendor dir `vendor_dir`.
fn package_project(vendor_dir: &str) -> PathBuf {
    let dir = temp_dir();
    let files = [
        ("composer.json".to_string(), format!(r#"{{"config": {{"vendor-dir": "{vendor_dir}"}}}}"#)),
        (format!("{vendor_dir}/composer/installed.json"), r#"{"packages": [{"name": "acme/ui", "install-path": "../acme/ui", "extra": {"phem": {"source": "components"}}}]}"#.to_string()),
        (format!("{vendor_dir}/acme/ui/composer.json"), "{}".to_string()),
        (format!("{vendor_dir}/acme/ui/components/Badge.phem"), BADGE.to_string()),
    ];

    for (name, content) in files {
        let path = dir.join(name);
        std::fs::create_dir_all(path.parent().unwrap()).unwrap();
        std::fs::write(path, content).unwrap();
    }

    dir
}

/// The completion items at the cursor of `source`, in the page of the project.
fn complete_in(project: &Project, source: &str) -> Vec<Item> {
    let (text, offset) = cursor(source);
    let index = Index::new(project, Source::new(project.root.join("src/Ui/HomePage.phem"), text));

    complete(&index, offset, None)
}

#[test]
fn an_enum_prop_of_a_package_component_shows_its_values() {
    let dir = package_project("vendor");
    let pill = "<?phem\nnamespace Acme\\Ui;\n\nuse Phem\\Attribute\\Component;\n\nenum Tone: string\n{\n    case Calm = 'calm';\n    case Loud = 'loud';\n}\n\n#[Component]\nfunction Pill(Tone $tone)\n{\n    return <i />;\n}\n";
    std::fs::write(dir.join("vendor/acme/ui/components/Pill.phem"), pill).unwrap();
    let project = Project::load(&dir);

    let items = complete_in(&project, &format!("{PAGE}use function Acme\\Ui\\Pill;\n\nfunction HomePage()\n{{\n    return <Pill tone=\"|\" />;\n}}\n"));
    assert_eq!(items.iter().map(|i| i.label.as_str()).collect::<Vec<_>>(), ["calm", "loud"]);

    std::fs::remove_dir_all(dir).unwrap();
}

#[test]
fn a_replacement_in_a_package_changes_no_tag() {
    // A package cannot replace a component (E017): the tag goes to the original.
    let dir = package_project("vendor");
    let chip = "<?phem\nnamespace Acme\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component(replaces: Badge::class)]\nfunction Chip(string $label) { return <i />; }\n";
    std::fs::write(dir.join("vendor/acme/ui/components/Chip.phem"), chip).unwrap();
    let project = Project::load(&dir);

    let (text, offset) = cursor(&format!("{PAGE}use function Acme\\Ui\\Badge;\n\nfunction HomePage()\n{{\n    return <Ba‸dge label=\"x\" />;\n}}\n"));
    let symbol = symbol_at(&Index::new(&project, Source::new(dir.join("src/Ui/HomePage.phem"), text)), offset).expect("no symbol");
    assert_eq!(symbol.location.expect("no location").file, dir.join("vendor/acme/ui/components/Badge.phem"));
    assert!(!symbol.hover.unwrap().contains("Replace"));

    std::fs::remove_dir_all(dir).unwrap();
}

#[test]
fn a_component_of_an_installed_package_completes_and_goes_to_its_file() {
    let dir = package_project("deps");
    let badge = dir.join("deps/acme/ui/components/Badge.phem");
    let mut project = Project::load(&dir);

    let source = format!("{PAGE}function HomePage()\n{{\n    return <Bad|\n}}\n");
    let items = complete_in(&project, &source);
    let item = items.iter().find(|i| i.label == "Badge").expect("no item `Badge`");
    assert!(apply(&cursor(&source).0, item).contains("use function Acme\\Ui\\Badge;"));

    let (text, offset) = cursor(&format!("{PAGE}use function Acme\\Ui\\Badge;\n\nfunction HomePage()\n{{\n    return <Ba‸dge label=\"x\" />;\n}}\n"));
    let symbol = symbol_at(&Index::new(&project, Source::new(dir.join("src/Ui/HomePage.phem"), text)), offset).expect("no symbol");
    assert_eq!(symbol.location.expect("no location").file, badge);

    // The package file changes on disk: the index of the project reads it again.
    std::fs::write(&badge, BADGE.replace("Badge", "Chip")).unwrap();
    project.package_changed(&badge, None);
    let items = complete_in(&project, &format!("{PAGE}function HomePage()\n{{\n    return <C|\n}}\n"));
    assert!(items.iter().any(|i| i.label == "Chip") && !items.iter().any(|i| i.label == "Badge"));

    // The project that installs the package comes from its vendor dir.
    assert_eq!(crate::project::installer_root(&badge, None), Some(dir.clone()));

    std::fs::remove_dir_all(dir).unwrap();
}

#[cfg(unix)]
#[test]
fn a_component_of_a_linked_package_has_its_real_path() {
    // As a Composer path repository: `vendor/acme/ui` is a link to `packages/ui`.
    let dir = package_project("vendor");
    std::fs::rename(dir.join("vendor/acme/ui"), dir.join("packages-ui")).unwrap();
    std::os::unix::fs::symlink(dir.join("packages-ui"), dir.join("vendor/acme/ui")).unwrap();
    let real = dir.join("packages-ui/components/Badge.phem");
    let mut project = Project::load(&dir);

    assert_eq!(project.package_file(&dir.join("vendor/acme/ui/components/Badge.phem")), Some(real.clone()));
    assert_eq!(project.package_file(&real), Some(real.clone()));

    // The open document at the real path replaces the file.
    project.package_changed(&real, Some(&BADGE.replace("Badge", "Chip")));
    let items = complete_in(&project, &format!("{PAGE}function HomePage()\n{{\n    return <C|\n}}\n"));
    assert!(items.iter().any(|i| i.label == "Chip") && !items.iter().any(|i| i.label == "Badge"));

    std::fs::remove_dir_all(dir).unwrap();
}

// --- Robustness -----------------------------------------------------------------------------------

/// Runs the completion and the resolver at each offset of `text`. They must not panic: a panic
/// stops the server.
fn every_offset(project: &Project, file: &Path, text: &str) {
    let index = Index::new(project, Source::new(file.to_path_buf(), text.to_string()));

    for offset in (0..=text.len()).filter(|&o| text.is_char_boundary(o)) {
        for trigger in [None, Some('<'), Some('>'), Some('$'), Some('-')] {
            complete(&index, offset, trigger);
        }

        symbol_at(&index, offset);
        let _ = crate::rename::prepare(&index, offset);
    }
}

#[test]
fn no_panic_at_any_offset() {
    let project = Project::load(root());

    for (name, _) in FILES.iter().filter(|(n, _)| n.ends_with(".phem") || n.starts_with("src/")) {
        let file = root().join(name);
        let text = std::fs::read_to_string(&file).unwrap();
        every_offset(&project, &file, &text);

        // An incomplete file: each prefix of the text.
        let cut = text.char_indices().map(|(i, _)| i).nth(text.chars().count() / 2).unwrap();
        every_offset(&project, &file, &text[..cut]);
    }

    let odd = "<?phem\n$s = \"é{$a[\"k\"]}\"; /* ♥ */ return <p a=\"😀\" {{ ...b }}>{{ x|y(\"é\") }}{% for é in ü %}</p>; <<<EOT\nx\n";
    every_offset(&project, &root().join("src/odd.phem"), odd);

    // The built-in controllers: the names, the parts and the values.
    let dialog = "<?phem\nreturn <div data-controller=\"phem-dialog é\" data-phem-dialog-dismiss-value=\"false\"><button data-phem-dialog-target=\"trigger é\">a</button>{{ ok ? <b data-controller=\"phem-tooltip\" /> : '' }}<dialog data-phem-dialog-target=\"popup\" data-controller='";
    every_offset(&project, &root().join("src/dialog.phem"), dialog);
}

// --- References ----------------------------------------------------------------------------------

const USER: &str = r"<?phem
namespace App\Ui;

use Phem\Attribute\{Component, Page, State};
use function App\Ui\Common\{Layout, Avatar, Initials};

#[Page('/team')]
final class TeamPage
{
    #[State] public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }

    public function reset(): void
    {
        $this->increment();
    }

    public function render()
    {
        $short = Initials('Ada');

        return (
            <Layout title=x>
                <Avatar name={{ short }} />
                <button onClick={{ increment }}>+</button>
                <Layout.footer><Avatar name=y /></Layout.footer>
            </Layout>
        );
    }
}
";

/// A class component with props, a constant and an enum, a function component, and a page that
/// uses them.
const CARD: (&str, &str) = (
    "src/Ui/Common/Card.phem",
    r#"<?phem
namespace App\Ui\Common;

use Phem\Attribute\{Component, Prop};
use Phem\Node;

enum Status: string
{
    case Open = 'open';
    case Closed = 'closed';
}

#[Component]
final class Card
{
    public const SIZE = 3;
    public const LIMIT = 9;

    #[Prop] public string $title = '';
    #[Prop] public Status $status = Status::Open;

    public function label(): string
    {
        return $this->title . self::SIZE . Status::Open->value;
    }

    public function render()
    {
        return (
            <div title={{ title }} data-closed={{ Status.Closed }}>{{ title }}</div>
        );
    }
}

#[Component]
function Chip(string $text): Node
{
    $shown = $text;

    return (<span>{{ text }} {{ shown }}</span>);
}
"#,
);

const DECK: (&str, &str) = (
    "src/Ui/DeckPage.phem",
    r#"<?phem
namespace App\Ui;

use App\Ui\Common\{Card, Status};
use Phem\Attribute\Page;
use Phem\Node;

use function App\Ui\Common\Chip;

#[Page('/deck')]
function DeckPage(): Node
{
    $size = Card::SIZE;

    return (
        <div>
            <Card title="Hello" status={{ Status.Open }} />
            <Chip text="New" />
        </div>
    );
}
"#,
);

/// The project with the `USER` page, and its usages.
fn with_usages<T>(f: impl FnOnce(&Usages, &Path) -> T) -> T {
    with_files(&[], f)
}

/// The project with the `USER` page and the `extra` files (they are not on disk), and its usages.
fn with_files<T>(extra: &[(&str, &str)], f: impl FnOnce(&Usages, &Path) -> T) -> T {
    let file = root().join("src/Ui/TeamPage.phem");
    let mut open: Vec<(PathBuf, &str)> = extra.iter().map(|(name, text)| (root().join(name), *text)).collect();
    open.push((file.clone(), USER));

    let mut project = Project::load(root());
    for (path, text) in &open {
        project.update_phem(path, Some(text));
    }

    let on_disk = project.phem.keys().filter(|f| !open.iter().any(|(path, _)| path == *f)).map(|f| Source::new(f.clone(), std::fs::read_to_string(f).unwrap()));
    let sources: Vec<_> = on_disk.chain(open.iter().map(|(path, text)| Source::new(path.clone(), text.to_string()))).collect();
    let usages = Usages::new(&project, sources);

    f(&usages, &file)
}

/// The references of the declaration at the first `needle` of a file, as `file:line:text`.
fn references_of(file: &str, needle: &str) -> Vec<String> {
    references_in(&[], file, needle)
}

/// The references of the declaration at the first `needle` of a file, in the project with the
/// `extra` files, as `file:line:text`.
fn references_in(extra: &[(&str, &str)], file: &str, needle: &str) -> Vec<String> {
    with_files(extra, |usages, _| {
        let path = root().join(file);
        let index = usages.index(&path).unwrap();
        let offset = index.current.text.find(needle).expect("no needle");
        let target = target_at(&index, offset).expect("no declaration");

        usages.find(&[target]).remove(0).iter().map(|r| {
            let text = &index.source(&r.file).unwrap().text;
            let line = text[..r.range.0].matches('\n').count() + 1;
            format!("{}:{line}:{}", r.file.strip_prefix(root()).unwrap().display(), &text[r.range.0..r.range.1])
        }).collect()
    })
}

#[test]
fn the_references_of_a_function_component_are_its_tags() {
    // No import, no closing tag, and no slot tag.
    assert_eq!(references_of("src/Ui/Common/Layout.phem", "Layout("), ["src/Ui/TeamPage.phem:27:Layout"]);
    assert_eq!(references_of("src/Ui/Common/Layout.phem", "Avatar("), ["src/Ui/TeamPage.phem:28:Avatar", "src/Ui/TeamPage.phem:30:Avatar"]);
}

#[test]
fn the_references_of_a_tag_are_the_references_of_its_component() {
    assert_eq!(references_of("src/Ui/TeamPage.phem", "Avatar name=y"), ["src/Ui/TeamPage.phem:28:Avatar", "src/Ui/TeamPage.phem:30:Avatar"]);
}

#[test]
fn the_references_of_a_plain_function_are_its_calls() {
    assert_eq!(references_of("src/Ui/Common/Layout.phem", "Initials("), ["src/Ui/TeamPage.phem:24:Initials", "src/Controller/ExportController.php:11:Initials", "src/Controller/ExportController.php:11:\\App\\Ui\\Common\\Initials"]);
}

#[test]
fn the_references_in_a_php_file_are_after_the_phem_files() {
    // Not the import, the comment and the string.
    let refs = references_of("src/Ui/TeamPage.phem", "Initials('Ada')");
    assert_eq!(&refs[1..], ["src/Controller/ExportController.php:11:Initials", "src/Controller/ExportController.php:11:\\App\\Ui\\Common\\Initials"]);
}

#[test]
fn the_references_of_a_method_are_its_calls_and_its_handlers() {
    assert_eq!(references_of("src/Ui/TeamPage.phem", "increment(): void"), ["src/Ui/TeamPage.phem:19:increment", "src/Ui/TeamPage.phem:29:increment"]);
    assert_eq!(references_of("src/Ui/TeamPage.phem", "increment();"), ["src/Ui/TeamPage.phem:19:increment", "src/Ui/TeamPage.phem:29:increment"]);
    assert!(references_of("src/Ui/TeamPage.phem", "reset").is_empty());
}

#[test]
fn the_references_of_a_prop_are_its_attributes_and_its_names() {
    let refs = |needle: &str| references_in(&[CARD, DECK], CARD.0, needle);
    // Not the HTML attribute `title` of the `<div>`.
    let title = ["src/Ui/Common/Card.phem:24:title", "src/Ui/Common/Card.phem:30:title", "src/Ui/Common/Card.phem:30:title", "src/Ui/DeckPage.phem:17:title"];
    assert_eq!(refs("title = ''"), title, "`$this->title` and `{{ title }}`, and the attribute of a tag");
    assert_eq!(refs("title . self"), title, "from a usage");
    assert_eq!(references_in(&[CARD, DECK], DECK.0, "title=\"Hello"), title, "from an attribute");

    // A prop of a function component: its variable, its Twig name and its attribute.
    assert_eq!(refs("text): Node"), ["src/Ui/Common/Card.phem:38:$text", "src/Ui/Common/Card.phem:40:text", "src/Ui/DeckPage.phem:18:text"]);
}

#[test]
fn the_references_of_a_constant_and_a_case_are_their_php_and_twig_names() {
    let refs = |needle: &str| references_in(&[CARD, DECK], CARD.0, needle);
    assert_eq!(refs("SIZE ="), ["src/Ui/Common/Card.phem:24:SIZE", "src/Ui/DeckPage.phem:13:SIZE"]);
    assert_eq!(refs("Open ="), ["src/Ui/Common/Card.phem:20:Open", "src/Ui/Common/Card.phem:24:Open", "src/Ui/DeckPage.phem:17:Open"]);
    assert_eq!(refs("Closed ="), ["src/Ui/Common/Card.phem:30:Closed"]);
    assert!(refs("LIMIT =").is_empty());
}

/// A page that uses the global constant `App\Ui\Common\LIMIT` of `LIMITS`.
const METER: (&str, &str) = (
    "src/Ui/Meter.phem",
    r#"<?phem
namespace App\Ui;

use const App\Ui\Common\LIMIT;

function Meter()
{
    $a = LIMIT;
    $b = \App\Ui\Common\LIMIT + Common\LIMIT;
    $c = limit + \App\Ui\Common\Card::LIMIT;
    $d = 'LIMIT'; // LIMIT

    return <p>{{ constant('App\\Ui\\Common\\LIMIT') }} {{ LIMIT }}</p>;
}
"#,
);

#[test]
fn the_references_of_a_global_constant_are_its_php_and_twig_names() {
    // Not the import, `limit` (another constant), the class constant, the string, the comment
    // and `{{ LIMIT }}` (a Twig variable).
    let limit = [
        "src/Ui/Meter.phem:8:LIMIT",
        "src/Ui/Meter.phem:9:\\App\\Ui\\Common\\LIMIT",
        "src/Ui/Meter.phem:9:Common\\LIMIT",
        "src/Ui/Meter.phem:13:App\\\\Ui\\\\Common\\\\LIMIT",
        "src/Controller/LimitController.php:10:LIMIT",
    ];
    assert_eq!(references_in(&[LIMITS, CARD, METER], LIMITS.0, "LIMIT ="), limit);
    assert_eq!(references_in(&[LIMITS, CARD, METER], METER.0, "LIMIT;\n    $b"), limit, "from a usage");
    assert_eq!(references_in(&[LIMITS, CARD, METER], METER.0, "LIMIT') }}"), limit, "from the string of `constant()`");
}

#[test]
fn the_references_of_a_define_constant() {
    let flags = ("src/Ui/Flags.phem", "<?phem\nnamespace App\\Ui;\n\ndefine('App\\\\Ui\\\\FLAG', 1);\n\nfunction Flags()\n{\n    $a = APP_DEBUG;\n    $e = \\APP_ENV;\n    $f = FLAG;\n\n    return <p>{{ constant('APP_DEBUG') }}</p>;\n}\n");
    assert_eq!(references_in(&[LIMITS, flags], LIMITS.0, "APP_DEBUG'"), ["src/Ui/Flags.phem:8:APP_DEBUG", "src/Ui/Flags.phem:12:APP_DEBUG"]);
    assert_eq!(references_in(&[LIMITS, flags], LIMITS.0, "APP_ENV\""), ["src/Ui/Flags.phem:9:\\APP_ENV"]);

    // The name of the string is `App\Ui\FLAG`, and the declaration is its short name.
    assert_eq!(references_in(&[LIMITS, flags], flags.0, "FLAG'"), ["src/Ui/Flags.phem:10:FLAG"]);
}

#[test]
fn the_references_of_a_slot_are_its_slot_tags_and_its_names() {
    // The opening slot tag, not the closing one.
    assert_eq!(references_of("src/Ui/Common/Layout.phem", "footer = null"), ["src/Ui/Common/Layout.phem:10:footer", "src/Ui/TeamPage.phem:30:footer"]);
}

#[test]
fn a_page_render_and_magic_methods_get_no_usage_count() {
    with_usages(|usages, team| {
        let index = usages.index(team).unwrap();
        let names: Vec<_> = counted(&index.current.parsed, team).into_iter().map(|d| d.name).collect();
        assert_eq!(names, ["increment", "reset"]);

        let counter = root().join("src/Ui/Common/Counter.phem");
        let index = usages.index(&counter).unwrap();
        let names: Vec<_> = counted(&index.current.parsed, &counter).into_iter().map(|d| d.name).collect();
        assert_eq!(names, ["Counter"]);
    });
}

// --- Document highlight --------------------------------------------------------------------------

/// The highlights at the first `needle` of a file, in the project with the `extra` files, as
/// `line:text`, with ` (write)` for a name that writes the value.
fn highlights_in(extra: &[(&str, &str)], file: &str, needle: &str) -> Vec<String> {
    with_files(extra, |usages, _| {
        let index = usages.index(&root().join(file)).unwrap();
        let text = index.current.text.as_str();
        let offset = text.find(needle).expect("no needle");

        highlights(usages, &index, offset).iter().map(|h| {
            let line = text[..h.range.0].matches('\n').count() + 1;
            format!("{line}:{}{}", &text[h.range.0..h.range.1], if h.write { " (write)" } else { "" })
        }).collect()
    })
}

#[test]
fn the_highlights_of_a_state_are_its_declaration_its_php_names_and_its_twig_names() {
    let count = ["10:count (write)", "14:count (write)"];
    assert_eq!(highlights_in(&[], "src/Ui/TeamPage.phem", "count = 0"), count);
    assert_eq!(highlights_in(&[], "src/Ui/TeamPage.phem", "count++"), count, "from a usage");
}

#[test]
fn the_highlights_of_a_method_are_its_declaration_its_calls_and_its_handlers() {
    let increment = ["12:increment (write)", "19:increment", "29:increment"];
    assert_eq!(highlights_in(&[], "src/Ui/TeamPage.phem", "increment(): void"), increment);
    assert_eq!(highlights_in(&[], "src/Ui/TeamPage.phem", "increment }}"), increment, "from a handler");
}

#[test]
fn the_highlights_of_a_component_are_its_import_its_tags_and_its_closing_tags() {
    // The declaration is in another file: only the names of this file.
    assert_eq!(highlights_in(&[], "src/Ui/TeamPage.phem", "Layout title"), ["5:Layout", "27:Layout", "30:Layout", "30:Layout", "31:Layout"]);
}

#[test]
fn the_highlights_of_a_prop_are_its_reads_and_its_writes() {
    // The `title` attribute of the `<div>` is an HTML attribute, not the prop.
    assert_eq!(highlights_in(&[CARD, DECK], CARD.0, "title = ''"), ["19:title (write)", "24:title", "30:title", "30:title"]);
    assert_eq!(highlights_in(&[CARD, DECK], CARD.0, "text): Node"), ["36:text (write)", "38:text", "40:text"]);
    assert_eq!(highlights_in(&[CARD, DECK], DECK.0, "title=\"Hello"), ["17:title"], "from an attribute of a tag");
}

#[test]
fn the_highlights_of_a_global_constant_are_its_declaration_and_its_names() {
    let gauge = ("src/Ui/Gauge.phem", "<?phem\nnamespace App\\Ui;\n\nconst LIMIT = 3;\n\nfunction Gauge()\n{\n    $a = LIMIT;\n\n    return <p>{{ constant('App\\\\Ui\\\\LIMIT') }}</p>;\n}\n");
    let limit = ["4:LIMIT (write)", "8:LIMIT", "10:LIMIT"];
    assert_eq!(highlights_in(&[gauge], gauge.0, "LIMIT ="), limit);
    assert_eq!(highlights_in(&[gauge], gauge.0, "LIMIT;"), limit, "from a usage");
}

#[test]
fn no_declaration_has_no_highlights() {
    assert!(highlights_in(&[], "src/Ui/TeamPage.phem", "final class").is_empty());
    assert!(highlights_in(&[], "src/Ui/TeamPage.phem", "<button").is_empty());
}

// --- Rename --------------------------------------------------------------------------------------

/// Renames the declaration at the first `needle` of a file to `new_name`, in the project with the
/// `extra` files. Returns the changed files (the path and the new text), in the order of the
/// files, or the message of a refusal.
fn renamed_in(extra: &[(&str, &str)], file: &str, needle: &str, new_name: &str) -> Result<Vec<(String, String)>, String> {
    with_files(extra, |usages, _| {
        let index = usages.index(&root().join(file)).expect("no file");
        let offset = index.current.text.find(needle).expect("no needle");
        let edits = crate::rename::rename(usages, &index, offset, new_name)?.edits;

        // From the last edit to the first one: the offsets of the edits before stay correct.
        let mut files: Vec<(String, String)> = Vec::new();
        for edit in edits.iter().rev() {
            let name = edit.file.strip_prefix(root()).unwrap().display().to_string();
            if files.last().is_none_or(|(last, _)| *last != name) {
                files.push((name, index.source(&edit.file).unwrap().text.clone()));
            }

            files.last_mut().unwrap().1.replace_range(edit.range.0..edit.range.1, &edit.text);
        }

        files.reverse();

        Ok(files)
    })
}

fn renamed(file: &str, needle: &str, new_name: &str) -> Result<Vec<(String, String)>, String> {
    renamed_in(&[], file, needle, new_name)
}

/// The name that a rename at the first `needle` of a file changes, `None` when no declaration has
/// its name there, or the message of a refusal.
fn prepared_in(extra: &[(&str, &str)], file: &str, needle: &str) -> Result<Option<String>, String> {
    with_files(extra, |usages, _| {
        let index = usages.index(&root().join(file)).expect("no file");
        let offset = index.current.text.find(needle).expect("no needle");
        let target = crate::rename::prepare(&index, offset)?;

        Ok(target.map(|t| index.current.text[t.range.0..t.range.1].to_string()))
    })
}

fn fixture(name: &str) -> &'static str {
    FILES.iter().find(|(n, _)| *n == name).unwrap().1
}

fn changed(file: &str, text: impl Into<String>) -> (String, String) {
    (file.to_string(), text.into())
}

const CARDS: (&str, &str) = (
    "src/Ui/Cards/Cards.phem",
    "<?phem\nnamespace App\\Ui\\Cards;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card()\n{\n    return <div />;\n}\n\n#[Component]\nfunction BigCard()\n{\n    return <Card />;\n}\n",
);

#[test]
fn a_component_rename_changes_the_tags_the_slot_tags_and_the_imports() {
    let single = ("src/Ui/Single.phem", "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Common\\Layout;\n\nfunction Single()\n{\n    return <Layout title=\"a\"><\\App\\Ui\\Common\\Layout title=\"b\" /></Layout>;\n}\n");
    let files = renamed_in(&[single], "src/Ui/Common/Layout.phem", "Layout(", "Shell").unwrap();
    assert_eq!(
        files,
        [
            changed("src/Ui/Common/Layout.phem", fixture("src/Ui/Common/Layout.phem").replace("function Layout(", "function Shell(")),
            // The import, the tag, the closing tag, and a qualified tag (its last part).
            changed(single.0, single.1.replace("Layout", "Shell")),
            // The name in a group import, the tag, the slot tag and their closing tags.
            changed("src/Ui/TeamPage.phem", USER.replace("Layout", "Shell")),
        ]
    );
    assert!(files[2].1.contains("<Shell.footer><Avatar name=y /></Shell.footer>\n            </Shell>"), "{}", files[2].1);

    // A self-closed tag.
    let files = renamed("src/Ui/Common/Layout.phem", "Avatar(", "Portrait").unwrap();
    assert_eq!(files[1], changed("src/Ui/TeamPage.phem", USER.replace("Avatar", "Portrait")));
}

/// The new path of the file that a rename at the first `needle` of a file renames, relative to
/// the project.
fn renamed_file_in(extra: &[(&str, &str)], file: &str, needle: &str, new_name: &str) -> Option<String> {
    with_files(extra, |usages, _| {
        let index = usages.index(&root().join(file)).expect("no file");
        let offset = index.current.text.find(needle).expect("no needle");
        let rename = crate::rename::rename(usages, &index, offset, new_name).unwrap();

        rename.file.map(|f| {
            assert_eq!(f.old, root().join(file));

            f.new.strip_prefix(root()).unwrap().display().to_string()
        })
    })
}

#[test]
fn a_rename_renames_the_file_with_the_name_of_the_declaration() {
    let single = ("src/Ui/Single.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Single()\n{\n    return <b />;\n}\n");

    // A class component, a page and a function, alone in the file with their name.
    assert_eq!(renamed_file_in(&[], "src/Ui/Common/Counter.phem", "Counter", "Ticker").as_deref(), Some("src/Ui/Common/Ticker.phem"));
    assert_eq!(renamed_file_in(&[], "src/Ui/TeamPage.phem", "TeamPage", "MembersPage").as_deref(), Some("src/Ui/MembersPage.phem"));
    assert_eq!(renamed_file_in(&[single], single.0, "Single()", "Solo").as_deref(), Some("src/Ui/Solo.phem"));

    // A change of the letter case only.
    assert_eq!(renamed_file_in(&[], "src/Ui/Common/Counter.phem", "Counter", "COUNTER").as_deref(), Some("src/Ui/Common/COUNTER.phem"));

    // A file with other declarations, or with another name, keeps its name.
    assert_eq!(renamed_file_in(&[], "src/Ui/Common/Layout.phem", "Layout(", "Shell"), None);
    assert_eq!(renamed_file_in(&[CARDS], CARDS.0, "Card()", "Tile"), None);
    let constant = ("src/Ui/Single.phem", "<?phem\nnamespace App\\Ui;\n\nconst SIZE = 2;\n\nfunction Single()\n{\n    return <b />;\n}\n");
    assert_eq!(renamed_file_in(&[constant], constant.0, "Single()", "Solo"), None);

    // A method or a prop does not rename the file.
    assert_eq!(renamed_file_in(&[], "src/Ui/TeamPage.phem", "increment(): void", "add"), None);
    assert_eq!(renamed_file_in(&[], "src/Ui/Common/Counter.phem", "max;", "limit"), None);
}

// --- Move a file ----------------------------------------------------------------------------------

/// Moves files of the project (from, to), with the `extra` files. Returns the changed files (the
/// path and the new text), in the order of the files.
fn moved_in(extra: &[(&str, &str)], moves: &[(&str, &str)]) -> Vec<(String, String)> {
    with_files(extra, |usages, _| {
        let index = usages.index(&root().join(moves[0].0)).expect("no file");
        let moves: Vec<_> = moves.iter().map(|(old, new)| crate::moves::Move { old: root().join(old), new: root().join(new) }).collect();
        let edits = crate::moves::edits(usages, &index, &moves);

        // From the last edit to the first one: the offsets of the edits before stay correct.
        let mut files: Vec<(String, String)> = Vec::new();
        for edit in edits.iter().rev() {
            let name = edit.file.strip_prefix(root()).unwrap().display().to_string();
            if files.last().is_none_or(|(last, _)| *last != name) {
                files.push((name, index.source(&edit.file).unwrap().text.clone()));
            }

            files.last_mut().unwrap().1.replace_range(edit.range.0..edit.range.1, &edit.text);
        }

        files.reverse();

        files
    })
}

const MOVED_CARD: (&str, &str) = ("src/Ui/Card.phem", "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card()\n{\n    return <Badge />;\n}\n");
const MOVED_BADGE: (&str, &str) = ("src/Ui/Badge.phem", "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Badge()\n{\n    return <b />;\n}\n");
const MOVED_DECK: (&str, &str) = ("src/Ui/Deck.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Deck()\n{\n    return <div><Card /><\\App\\Ui\\Card /></div>;\n}\n");
const MOVED_SHELF: (&str, &str) = ("src/Ui/Shelf/Shelf.phem", "<?phem\nnamespace App\\Ui\\Shelf;\n\nuse function App\\Ui\\{Badge, Card};\n\nfunction Shelf()\n{\n    return <Card />;\n}\n");

#[test]
fn a_moved_file_changes_its_namespace_and_the_names_of_the_other_files() {
    let files = moved_in(&[MOVED_CARD, MOVED_BADGE, MOVED_DECK, MOVED_SHELF], &[(MOVED_CARD.0, "src/Ui/Common/Card.phem")]);
    assert_eq!(
        files,
        [
            // The namespace, and an import of the old namespace.
            changed(MOVED_CARD.0, MOVED_CARD.1.replace("namespace App\\Ui;", "namespace App\\Ui\\Common;").replace("use Phem\\Attribute\\Component;", "use Phem\\Attribute\\Component;\n\nuse function App\\Ui\\Badge;")),
            // A name of the same namespace gets an import, and a qualified name changes.
            changed(MOVED_DECK.0, MOVED_DECK.1.replace("App\\Ui;\n", "App\\Ui;\n\nuse function App\\Ui\\Common\\Card;\n").replace("\\App\\Ui\\Card", "\\App\\Ui\\Common\\Card")),
            // The name stays in its group, with the rest of its namespace.
            changed(MOVED_SHELF.0, MOVED_SHELF.1.replace("{Badge, Card}", "{Badge, Common\\Card}")),
        ]
    );
}

#[test]
fn a_name_leaves_a_group_of_another_namespace() {
    let box_ = ("src/Ui/Common/Box.phem", "<?phem\nnamespace App\\Ui\\Common;\n\nuse function App\\Ui\\Common\\{Layout, Button};\n\nfunction Box()\n{\n    return <Button />;\n}\n");
    let files = moved_in(&[box_], &[("src/Ui/Common/Layout.phem", "src/Ui/Layout.phem")]);
    let changed_box = files.iter().find(|(f, _)| f == box_.0).expect("no Box.phem");
    assert!(changed_box.1.contains("use function App\\Ui\\Common\\{Button};\nuse function App\\Ui\\Layout;\n"), "{}", changed_box.1);

    // A `.php` file: the import and the qualified name.
    let export = fixture("src/Controller/ExportController.php").replace("App\\Ui\\Common\\Initials", "App\\Ui\\Initials");
    assert!(files.contains(&changed("src/Controller/ExportController.php", export)), "{files:?}");

    // All the names of a group leave it.
    let team = files.iter().find(|(f, _)| f == "src/Ui/TeamPage.phem").expect("no TeamPage.phem");
    assert!(team.1.contains("use function App\\Ui\\Layout;\nuse function App\\Ui\\Avatar;\nuse function App\\Ui\\Initials;\n"), "{}", team.1);
}

#[test]
fn a_moved_file_changes_its_relative_names() {
    let card = ("src/Ui/Card.phem", "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Card()\n{\n    return <Common\\Layout title=\"a\" />;\n}\n");
    let files = moved_in(&[card], &[(card.0, "src/Ui/Shelf/Card.phem")]);
    assert_eq!(files, [changed(card.0, card.1.replace("App\\Ui;", "App\\Ui\\Shelf;").replace("<Common\\Layout", "<\\App\\Ui\\Common\\Layout"))]);
}

#[test]
fn an_import_keeps_its_alias_and_a_group_keeps_its_layout() {
    // An alias, and a mixed group.
    let alias = ("src/Ui/Shelf/Tiles.phem", "<?phem\nnamespace App\\Ui\\Shelf;\n\nuse function App\\Ui\\Card as Tile;\nuse App\\Ui\\{Deck, function Card};\n\nfunction Tiles()\n{\n    return <Tile />;\n}\n");
    let files = moved_in(&[MOVED_CARD, MOVED_BADGE, MOVED_DECK, alias], &[(MOVED_CARD.0, "src/View/Card.phem")]);
    let tiles = files.iter().find(|(f, _)| f == alias.0).expect("no Tiles.phem");
    assert_eq!(tiles.1, alias.1.replace("App\\Ui\\Card as Tile", "App\\View\\Card as Tile").replace("{Deck, function Card};", "{Deck};\nuse function App\\View\\Card;"));

    // A group on several lines, with a comment.
    let lines = ("src/Ui/Shelf/Lines.phem", "<?phem\nnamespace App\\Ui\\Shelf;\n\nuse function App\\Ui\\{\n    Badge, // shared\n    Card,\n};\n\nfunction Lines()\n{\n    return <Card />;\n}\n");
    let files = moved_in(&[MOVED_CARD, MOVED_BADGE, lines], &[(MOVED_CARD.0, "src/View/Card.phem")]);
    let changed_lines = files.iter().find(|(f, _)| f == lines.0).expect("no Lines.phem");
    assert_eq!(changed_lines.1, lines.1.replace("    Card,\n};", "};\nuse function App\\View\\Card;"));
}

#[test]
fn a_function_import_does_not_import_a_class() {
    let tile = ("src/Ui/Tile.phem", "<?phem\nnamespace App\\Ui;\n\nfinal class Tile\n{\n}\n");
    let wall = ("src/Ui/Wall.phem", "<?phem\nnamespace App\\Ui;\n\nuse function Acme\\Tile;\n\nfunction Wall()\n{\n    $tile = new Tile();\n\n    return <b />;\n}\n");
    let files = moved_in(&[tile, wall], &[(tile.0, "src/Ui/Common/Tile.phem")]);
    assert_eq!(files[1], changed(wall.0, wall.1.replace("use function Acme", "use App\\Ui\\Common\\Tile;\n\nuse function Acme")));
}

#[test]
fn the_new_imports_of_a_file_are_one_block() {
    let chip = ("src/Ui/Chip.phem", "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Chip()\n{\n    return <i />;\n}\n");
    let pair = ("src/Ui/Pair.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Pair()\n{\n    return <p><Badge /><Chip /></p>;\n}\n");
    let files = moved_in(&[MOVED_BADGE, chip, pair], &[(pair.0, "src/Ui/Common/Pair.phem")]);
    assert_eq!(files, [changed(pair.0, pair.1.replace("namespace App\\Ui;\n", "namespace App\\Ui\\Common;\n\nuse function App\\Ui\\Badge;\nuse function App\\Ui\\Chip;\n"))]);
}

#[test]
fn the_files_that_move_together_keep_their_names() {
    // Card and Badge move to the same namespace: no import.
    let files = moved_in(&[MOVED_CARD, MOVED_BADGE], &[(MOVED_CARD.0, "src/Ui/Common/Card.phem"), (MOVED_BADGE.0, "src/Ui/Common/Badge.phem")]);
    assert_eq!(files, [changed(MOVED_BADGE.0, MOVED_BADGE.1.replace("App\\Ui;", "App\\Ui\\Common;")), changed(MOVED_CARD.0, MOVED_CARD.1.replace("App\\Ui;", "App\\Ui\\Common;"))]);
}

#[test]
fn a_moved_page_changes_its_default_route_names() {
    let nav = ("src/Ui/Nav.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Nav()\n{\n    return <a href={{ path('app_ui_teampage') }}>d</a>;\n}\n");
    let files = moved_in(&[nav], &[("src/Ui/TeamPage.phem", "src/Ui/Team/TeamPage.phem")]);
    assert_eq!(files[0], changed(nav.0, nav.1.replace("app_ui_teampage", "app_ui_team_teampage")));
    assert_eq!(files[1], changed("src/Ui/TeamPage.phem", USER.replace("namespace App\\Ui;", "namespace App\\Ui\\Team;")));
}

/// A file of `App\Ui` with two `const` constants and a `define()` constant.
const MOVED_LIMITS: (&str, &str) = ("src/Ui/Limits.phem", "<?phem\nnamespace App\\Ui;\n\nconst LIMIT = 10;\nconst MAX = 20;\ndefine('APP_NAME', 'Shop');\n\nfunction Limits() {}\n");

#[test]
fn a_moved_file_changes_the_names_of_its_constants() {
    let cart = (
        "src/Ui/CartPage.phem",
        r#"<?phem
namespace App\Ui;

function CartPage()
{
    $left = LIMIT - 1;

    return <p>{{ constant('APP_NAME') }} {{ constant('App\\Ui\\LIMIT') }} {{ constant('App\\Ui\\MAXIMUM') }}</p>;
}
"#,
    );
    let shelf = ("src/Ui/Shelf/Shelf.phem", "<?phem\nnamespace App\\Ui\\Shelf;\n\nuse const App\\Ui\\{LIMIT, MAX};\nuse const App\\Ui\\MAX as TOP;\n\nfunction Shelf()\n{\n    return LIMIT + TOP + \\App\\Ui\\MAX;\n}\n");
    let files = moved_in(&[MOVED_LIMITS, cart, shelf], &[(MOVED_LIMITS.0, "src/Ui/Common/Limits.phem")]);
    assert_eq!(
        files,
        [
            // A file of the old namespace gets an import, and the string of `constant()` changes.
            // The `define()` constant does not change.
            changed(cart.0, cart.1.replace("App\\Ui;\n", "App\\Ui;\n\nuse const App\\Ui\\Common\\LIMIT;\n").replace("constant('App\\\\Ui\\\\LIMIT')", "constant('App\\\\Ui\\\\Common\\\\LIMIT')")),
            changed(MOVED_LIMITS.0, MOVED_LIMITS.1.replace("namespace App\\Ui;", "namespace App\\Ui\\Common;")),
            // The names of a group, an import with an alias, and a qualified name.
            changed(shelf.0, shelf.1.replace("{LIMIT, MAX}", "{Common\\LIMIT, Common\\MAX}").replace("App\\Ui\\MAX as", "App\\Ui\\Common\\MAX as").replace("\\App\\Ui\\MAX;", "\\App\\Ui\\Common\\MAX;")),
        ]
    );
}

#[test]
fn a_moved_file_imports_a_constant_of_its_old_namespace() {
    // A constant of the global namespace needs no import.
    let meter = ("src/Ui/Meter.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Meter()\n{\n    return LIMIT . APP_NAME;\n}\n");
    let files = moved_in(&[MOVED_LIMITS, meter], &[(meter.0, "src/Ui/Common/Meter.phem")]);
    assert_eq!(files, [changed(meter.0, meter.1.replace("namespace App\\Ui;\n", "namespace App\\Ui\\Common;\n\nuse const App\\Ui\\LIMIT;\n"))]);
}

#[test]
fn a_file_keeps_its_namespace_out_of_psr4() {
    // The namespace is not the PSR-4 namespace of the path.
    let odd = ("src/Ui/Odd.phem", "<?phem\nnamespace App\\Other;\n\nfunction Odd() {}\n");
    assert!(moved_in(&[odd], &[(odd.0, "src/Ui/Common/Odd.phem")]).is_empty());

    // The same directory: only the name of the file changes.
    assert!(moved_in(&[MOVED_CARD, MOVED_DECK], &[(MOVED_CARD.0, "src/Ui/Panel.phem")]).is_empty());

    // A directory out of the PSR-4 directories.
    assert!(moved_in(&[MOVED_CARD, MOVED_DECK], &[(MOVED_CARD.0, "templates/Card.phem")]).is_empty());

    // The new namespace has the name already: a function, or a constant (with its case).
    let other = ("src/Ui/Common/Other.phem", "<?phem\nnamespace App\\Ui\\Common;\n\nfunction Card() {}\n");
    assert!(moved_in(&[MOVED_CARD, MOVED_DECK, other], &[(MOVED_CARD.0, "src/Ui/Common/Card.phem")]).is_empty());
    assert!(moved_in(&[MOVED_LIMITS, LIMITS], &[(MOVED_LIMITS.0, "src/Ui/Common/Limits.phem")]).is_empty());
    // The moved constant would take the place of a global constant in the new namespace.
    let global = ("src/Ui/Debug.phem", "<?phem\nnamespace App\\Ui;\n\nconst APP_DEBUG = true;\n\nfunction Debug() {}\n");
    assert!(moved_in(&[LIMITS, global], &[(global.0, "src/Ui/Shelf/Debug.phem")]).is_empty(), "a constant with the name of a global constant");
    let user = ("src/Ui/Env.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Env()\n{\n    return APP_DEBUG;\n}\n");
    let common = ("src/Ui/Common/Debug.phem", "<?phem\nnamespace App\\Ui\\Common;\n\nconst APP_DEBUG = true;\n\nfunction Debug() {}\n");
    assert!(moved_in(&[LIMITS, user, common], &[(user.0, "src/Ui/Common/Env.phem")]).is_empty(), "a global constant that the new namespace declares");
    assert!(!moved_in(&[LIMITS, user], &[(user.0, "src/Ui/Common/Env.phem")]).is_empty(), "the new namespace has no `APP_DEBUG`");

    let lower = ("src/Ui/Common/Lower.phem", "<?phem\nnamespace App\\Ui\\Common;\n\nconst limit = 1;\n\nfunction Lower() {}\n");
    assert!(!moved_in(&[MOVED_LIMITS, lower], &[(MOVED_LIMITS.0, "src/Ui/Common/Limits.phem")]).is_empty(), "`limit` is another constant");
}

#[test]
fn a_rename_changes_a_name_in_a_group_import() {
    let deck = ("src/Ui/Deck.phem", "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Cards\\{BigCard, Card};\n\nfunction Deck()\n{\n    return <div><Card /><BigCard /></div>;\n}\n");
    let files = renamed_in(&[CARDS, deck], CARDS.0, "Card()", "Tile").unwrap();
    assert_eq!(
        files,
        [
            changed(CARDS.0, CARDS.1.replace("function Card()", "function Tile()").replace("<Card />", "<Tile />")),
            // `BigCard` stays.
            changed(deck.0, deck.1.replace("{BigCard, Card}", "{BigCard, Tile}").replace("<Card />", "<Tile />")),
        ]
    );

    let files = renamed_in(&[CARDS, deck], CARDS.0, "BigCard()", "Hero").unwrap();
    assert_eq!(files[1], changed(deck.0, deck.1.replace("BigCard", "Hero")));
}

#[test]
fn an_import_with_an_alias_keeps_its_alias() {
    let deck = ("src/Ui/Deck.phem", "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Cards\\Card as Panel;\n\nfunction Deck()\n{\n    return <Panel></Panel>;\n}\n");
    let files = renamed_in(&[CARDS, deck], CARDS.0, "Card()", "Tile").unwrap();
    assert_eq!(files[1], changed(deck.0, deck.1.replace("Cards\\Card as Panel", "Cards\\Tile as Panel")), "the `<Panel>` tags stay");
}

#[test]
fn a_class_component_rename_changes_its_php_names() {
    let board = ("src/Ui/Board.phem", "<?phem\nnamespace App\\Ui;\n\nuse App\\Ui\\Common\\Counter;\n\nfunction Board(?Counter $other = null)\n{\n    $name = Counter::class;\n\n    return <Counter max={{ 3 }} />;\n}\n");
    let files = renamed_in(&[board], "src/Ui/Common/Counter.phem", "Counter\n", "Tally").unwrap();
    assert_eq!(
        files,
        [
            // The import, the type, the class name and the tag.
            changed(board.0, board.1.replace("Counter", "Tally")),
            changed("src/Ui/Common/Counter.phem", fixture("src/Ui/Common/Counter.phem").replace("final class Counter", "final class Tally")),
        ]
    );
}

#[test]
fn a_function_rename_changes_its_calls() {
    let files = renamed("src/Ui/Common/Layout.phem", "Initials(", "Letters").unwrap();
    assert_eq!(
        files,
        [
            // The import and the calls of a `.php` file, not its comment and its string.
            changed("src/Controller/ExportController.php", fixture("src/Controller/ExportController.php").replace("\\Initials;", "\\Letters;").replace("return Initials(", "return Letters(").replace("Common\\Initials(", "Common\\Letters(")),
            changed("src/Ui/Common/Layout.phem", fixture("src/Ui/Common/Layout.phem").replace("function Initials(", "function Letters(")),
            changed("src/Ui/TeamPage.phem", USER.replace("Initials", "Letters")),
        ]
    );
    assert!(files[2].1.contains("$short = Letters('Ada');"));
    assert!(files[0].1.contains("// Initials of 'Initials'."), "{}", files[0].1);
}

#[test]
fn a_method_rename_changes_the_calls_and_the_twig_handlers() {
    // `$this->increment()` and `onClick={{ increment }}`.
    let files = renamed("src/Ui/TeamPage.phem", "increment(): void", "add").unwrap();
    assert_eq!(files, [changed("src/Ui/TeamPage.phem", USER.replace("increment", "add"))]);
    assert!(files[0].1.contains("$this->add();") && files[0].1.contains("onClick={{ add }}"));

    // A handler with arguments. The method of another class with the same name stays.
    let stepper = ("src/Ui/Stepper.phem", "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfinal class Stepper\n{\n    public function increment(int $by): void\n    {\n    }\n\n    public function render()\n    {\n        return <button onClick={{ increment(2) }}>+</button>;\n    }\n}\n");
    let files = renamed_in(&[stepper], stepper.0, "increment(int", "add").unwrap();
    assert_eq!(files, [changed(stepper.0, stepper.1.replace("increment", "add"))]);
}

const SHAPE: (&str, &str) = (
    "src/Ui/Shapes/Shape.phem",
    "<?phem\nnamespace App\\Ui\\Shapes;\n\nabstract class Shape\n{\n    public function area(): int\n    {\n        return 0;\n    }\n\n    public function label(): string\n    {\n        return (string) $this->area();\n    }\n}\n\nfinal class Room\n{\n    public function area(): int\n    {\n        return 9;\n    }\n}\n",
);

const SQUARE: (&str, &str) = (
    "src/Ui/Shapes/Square.phem",
    "<?phem\nnamespace App\\Ui\\Shapes;\n\nfinal class Square extends Shape\n{\n    public function area(): int\n    {\n        return 4;\n    }\n}\n\nfinal class Circle extends Shape\n{\n    public function double(): int\n    {\n        return 2 * $this->area();\n    }\n}\n",
);

#[test]
fn a_method_rename_changes_the_overrides() {
    let expected = [
        // The parent class and its call. `Room::area()` is another method.
        changed(SHAPE.0, SHAPE.1.replacen("area", "surface", 2)),
        // The child class, and the call in a child class with no override.
        changed(SQUARE.0, SQUARE.1.replace("area", "surface")),
    ];

    // From the child class, and from the parent class.
    assert_eq!(renamed_in(&[SHAPE, SQUARE], SQUARE.0, "area(): int", "surface").unwrap(), expected);
    assert_eq!(renamed_in(&[SHAPE, SQUARE], SHAPE.0, "area(): int", "surface").unwrap(), expected);
}

#[test]
fn a_method_rename_changes_the_methods_of_an_interface_and_a_trait() {
    let tiles = (
        "src/Ui/Shapes/Tiles.phem",
        "<?phem\nnamespace App\\Ui\\Shapes;\n\ninterface HasArea\n{\n    public function area(): int;\n}\n\ntrait Sized\n{\n    public function size(): int\n    {\n        return 1;\n    }\n}\n\nfinal class Tile implements HasArea\n{\n    use Sized;\n\n    public function area(): int\n    {\n        return $this->size();\n    }\n}\n\nfinal class Slab implements HasArea\n{\n    public function area(): int\n    {\n        return 2;\n    }\n}\n",
    );

    // From the interface and from a class: the interface and each class that implements it.
    let expected = [changed(tiles.0, tiles.1.replace("area()", "surface()"))];
    assert_eq!(renamed_in(&[tiles], tiles.0, "area(): int;", "surface").unwrap(), expected);
    assert_eq!(renamed_in(&[tiles], tiles.0, "area(): int\n    {\n        return 2", "surface").unwrap(), expected);

    // From the trait and from a call in a class that uses it.
    let expected = [changed(tiles.0, tiles.1.replace("size()", "extent()"))];
    assert_eq!(renamed_in(&[tiles], tiles.0, "size(): int", "extent").unwrap(), expected);
    assert_eq!(renamed_in(&[tiles], tiles.0, "size();", "extent").unwrap(), expected);
}

#[test]
fn a_page_rename_changes_its_default_route_name() {
    let nav = (
        "src/Ui/Nav.phem",
        "<?phem\nnamespace App\\Ui;\n\nuse App\\Ui\\Gallery\\GalleryPage;\n\nfunction Nav()\n{\n    return <nav><a href={{ path('gallery') }}>a</a><a href={{ url('app_ui_gallery_gallerypage_1', {id: 1}) }}>b</a><a href={{ path(GalleryPage) }}>c</a><a href={{ path('app_ui_teampage') }}>d</a></nav>;\n}\n",
    );

    // The route with `name: 'gallery'` keeps its name.
    let files = renamed_in(&[nav], "src/Ui/Gallery/GalleryPage.phem", "GalleryPage\n", "ShowPage").unwrap();
    assert_eq!(
        files,
        [
            changed("src/Ui/Gallery/GalleryPage.phem", fixture("src/Ui/Gallery/GalleryPage.phem").replace("final class GalleryPage", "final class ShowPage")),
            changed(nav.0, nav.1.replace("GalleryPage", "ShowPage").replace("app_ui_gallery_gallerypage_1", "app_ui_gallery_showpage_1")),
        ]
    );

    let files = renamed_in(&[nav], "src/Ui/TeamPage.phem", "TeamPage\n", "CrewPage").unwrap();
    assert_eq!(files, [changed(nav.0, nav.1.replace("app_ui_teampage", "app_ui_crewpage")), changed("src/Ui/TeamPage.phem", USER.replace("TeamPage", "CrewPage"))]);
}

#[test]
fn a_rename_from_a_tag_is_the_rename_of_its_component() {
    let from_declaration = renamed("src/Ui/Common/Layout.phem", "Avatar(", "Portrait").unwrap();
    assert_eq!(renamed("src/Ui/TeamPage.phem", "Avatar name=y", "Portrait").unwrap(), from_declaration);
    assert_eq!(renamed("src/Ui/TeamPage.phem", "Avatar, Initials", "Portrait").unwrap(), from_declaration, "from the import");
    assert_eq!(from_declaration.len(), 2);

    // The same name: no edit.
    assert_eq!(renamed("src/Ui/TeamPage.phem", "Avatar name=y", "Avatar").unwrap(), []);
}

#[test]
fn a_class_rename_keeps_the_labels_and_the_enum_cases() {
    let money = (
        "src/Ui/Money/Money.phem",
        "<?phem\nnamespace App\\Ui\\Money;\n\nenum Currency: string\n{\n    case Eur = 'eur';\n}\n\nenum Kind\n{\n    case Currency;\n}\n\nfinal class Money\n{\n    public function __construct(public int $amount, public Currency $currency)\n    {\n    }\n}\n\nfunction price(): Money\n{\n    return new Money(amount: 5, currency: Currency::Eur);\n}\n",
    );

    // Not the label `currency:`, the case `Currency` and the variable `$currency`.
    let expected = money.1.replace("enum Currency", "enum Unit").replace("public Currency $", "public Unit $").replace("Currency::Eur", "Unit::Eur");
    assert_eq!(renamed_in(&[money], money.0, "Currency: string", "Unit").unwrap(), [changed(money.0, expected)]);
}

#[test]
fn a_prop_rename_changes_the_property_the_twig_names_and_the_attributes() {
    // Not the HTML attribute `title` of the `<div>`.
    let card = CARD.1.replace("$title", "$heading").replace("this->title", "this->heading").replace("{{ title }}", "{{ heading }}");
    let deck = DECK.1.replace("title=", "heading=");
    let expected = [changed(CARD.0, card), changed(DECK.0, deck)];
    assert_eq!(renamed_in(&[CARD, DECK], CARD.0, "title = ''", "heading").unwrap(), expected);
    assert_eq!(renamed_in(&[CARD, DECK], DECK.0, "title=", "heading").unwrap(), expected, "from an attribute");
}

#[test]
fn a_prop_rename_of_a_function_component_changes_its_variable() {
    let card = CARD.1.replace("$text", "$label").replace("{{ text }}", "{{ label }}");
    let deck = DECK.1.replace("text=", "label=");
    assert_eq!(renamed_in(&[CARD, DECK], CARD.0, "text): Node", "label").unwrap(), [changed(CARD.0, card), changed(DECK.0, deck)]);
}

#[test]
fn a_slot_rename_changes_the_slot_tags() {
    let layout = std::fs::read_to_string(root().join("src/Ui/Common/Layout.phem")).unwrap().replace("$footer", "$aside").replace("{{ footer }}", "{{ aside }}");
    let team = USER.replace("Layout.footer", "Layout.aside");
    assert_eq!(renamed("src/Ui/Common/Layout.phem", "footer = null", "aside").unwrap(), [changed("src/Ui/Common/Layout.phem", layout), changed("src/Ui/TeamPage.phem", team)]);
}

#[test]
fn a_constant_and_a_case_rename_change_the_php_and_twig_names() {
    let card = CARD.1.replace("case Open", "case Active").replace("Status::Open", "Status::Active");
    let deck = DECK.1.replace("Status.Open", "Status.Active");
    assert_eq!(renamed_in(&[CARD, DECK], CARD.0, "Open =", "Active").unwrap(), [changed(CARD.0, card), changed(DECK.0, deck)]);

    let card = CARD.1.replace("SIZE", "WIDTH");
    let deck = DECK.1.replace("SIZE", "WIDTH");
    assert_eq!(renamed_in(&[CARD, DECK], DECK.0, "SIZE;", "WIDTH").unwrap(), [changed(CARD.0, card), changed(DECK.0, deck)], "from a usage");
}

#[test]
fn a_global_constant_rename_changes_the_php_and_twig_names() {
    // An alias stays.
    let alias = ("src/Ui/Cap.phem", "<?phem\nnamespace App\\Ui;\n\nuse const App\\Ui\\Common\\LIMIT as CAP;\n\nfunction Cap()\n{\n    return CAP;\n}\n");
    let files = renamed_in(&[LIMITS, CARD, METER, alias], LIMITS.0, "LIMIT =", "MAX").unwrap();
    let meter = METER
        .1
        .replace("use const App\\Ui\\Common\\LIMIT;", "use const App\\Ui\\Common\\MAX;")
        .replace("$a = LIMIT", "$a = MAX")
        .replace("\\App\\Ui\\Common\\LIMIT + Common\\LIMIT", "\\App\\Ui\\Common\\MAX + Common\\MAX")
        .replace("constant('App\\\\Ui\\\\Common\\\\LIMIT')", "constant('App\\\\Ui\\\\Common\\\\MAX')");
    assert_eq!(
        files,
        [
            changed("src/Controller/LimitController.php", fixture("src/Controller/LimitController.php").replace("LIMIT", "MAX")),
            changed(alias.0, alias.1.replace("LIMIT as", "MAX as")),
            changed(LIMITS.0, LIMITS.1.replace("const LIMIT", "const MAX")),
            changed(METER.0, meter),
        ]
    );
    assert!(files[3].1.contains("$c = limit + \\App\\Ui\\Common\\Card::LIMIT;\n    $d = 'LIMIT'; // LIMIT") && files[3].1.contains("{{ LIMIT }}"), "{}", files[3].1);

    // From the string of `constant()`.
    assert_eq!(renamed_in(&[LIMITS, CARD, METER, alias], METER.0, "LIMIT') }}", "MAX").unwrap(), files);

    // A `define()` constant with a namespace: the edit is the short name of its string.
    let flags_ns = ("src/Ui/Flags.phem", "<?phem\nnamespace App\\Ui;\n\ndefine('App\\\\Ui\\\\FLAG', 1);\n\nfunction Flags()\n{\n    return <p>{{ FLAG }}{{ constant('App\\\\Ui\\\\FLAG') }}</p>;\n}\n");
    assert_eq!(renamed_in(&[flags_ns], flags_ns.0, "FLAG'", "MARK").unwrap(), [changed(flags_ns.0, flags_ns.1.replace("Ui\\\\FLAG'", "Ui\\\\MARK'"))]);

    // A `define()` constant: the edit is in its string.
    let flags = ("src/Ui/Flags.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Flags()\n{\n    $a = APP_DEBUG;\n\n    return <p>{{ constant('APP_DEBUG') }}</p>;\n}\n");
    assert_eq!(
        renamed_in(&[LIMITS, flags], LIMITS.0, "APP_DEBUG'", "APP_TRACE").unwrap(),
        [changed(LIMITS.0, LIMITS.1.replace("APP_DEBUG", "APP_TRACE")), changed(flags.0, flags.1.replace("APP_DEBUG", "APP_TRACE"))]
    );
}

#[test]
fn a_page_rename_keeps_a_route_name_that_is_the_name_of_the_page() {
    // The route has a `name:` argument.
    let login = ("src/Ui/Auth/Login.phem", "<?phem\nnamespace App\\Ui\\Auth;\n\nuse Phem\\Attribute\\Page;\n\n#[Page('/login', name: 'login')]\nfunction Login()\n{\n    return <a href={{ path('login') }}>a</a>;\n}\n");
    assert_eq!(renamed_in(&[login], login.0, "Login()", "SignIn").unwrap(), [changed(login.0, login.1.replace("function Login", "function SignIn"))]);
    assert_eq!(prepared_in(&[login], login.0, "login') }}"), Ok(None));

    // The default route name of a page with no namespace is its name in lowercase.
    let home = ("src/Home.phem", "<?phem\n\nuse Phem\\Attribute\\Page;\n\n#[Page('/')]\nfunction Home()\n{\n    return <a href={{ path('home') }}>a</a>;\n}\n");
    assert_eq!(renamed_in(&[home], home.0, "Home()", "Landing").unwrap(), [changed(home.0, home.1.replace("function Home", "function Landing").replace("path('home')", "path('landing')"))]);
}

#[test]
fn a_rename_changes_the_letter_case_and_keeps_the_comments_and_the_strings() {
    let notes = (
        "src/Ui/Notes.phem",
        "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Common\\Initials;\n\n// Initials of the name.\nfunction Notes(): string\n{\n    return 'Initials: ' . Initials('Ada');\n}\n\nfunction Marked()\n{\n    return <p title=\"Initials\">{# Initials #}Initials</p>;\n}\n",
    );
    let files = renamed_in(&[notes], "src/Ui/Common/Layout.phem", "Initials(", "INITIALS").unwrap();
    assert!(files.contains(&changed(notes.0, notes.1.replace("\\Initials;", "\\INITIALS;").replace(". Initials(", ". INITIALS("))), "{files:?}");

    // A method: the same name with other letter cases is not another method.
    let files = renamed("src/Ui/TeamPage.phem", "increment(): void", "Increment").unwrap();
    assert!(files[0].1.contains("function Increment(): void") && files[0].1.contains("onClick={{ Increment }}"), "{}", files[0].1);
}

#[test]
fn a_rename_is_refused() {
    let refused = |extra: &[(&str, &str)], file: &str, needle: &str, new_name: &str| renamed_in(extra, file, needle, new_name).expect_err(needle);

    // The declaration is in a `.php` file.
    let lab = ("src/Ui/Lab.phem", "<?phem\nnamespace App\\Ui;\n\nuse App\\Model\\{Named, Scientist};\n\nfinal class Chemist extends Scientist\n{\n    public function isFamous(): bool\n    {\n        return true;\n    }\n}\n\nfinal class Label implements Named\n{\n    public function displayName(): string\n    {\n        return '';\n    }\n}\n");
    assert_eq!(refused(&[lab], lab.0, "Scientist\n", "Person"), "`Scientist` is in `src/Model/Scientist.php`: the rename changes only the declarations of the `.phem` files of the project");
    assert_eq!(prepared_in(&[lab], lab.0, "Scientist\n").unwrap_err(), "`Scientist` is in `src/Model/Scientist.php`: the rename changes only the declarations of the `.phem` files of the project");

    // Phem and PHP call the method by its name.
    assert_eq!(refused(&[], "src/Ui/TeamPage.phem", "render()", "show"), "Phem and PHP call `render()` by its name: it cannot have another name");
    assert_eq!(refused(&[], "src/Ui/Common/Counter.phem", "__construct", "make"), "Phem and PHP call `__construct()` by its name: it cannot have another name");

    // A parent class or an interface outside the `.phem` files declares the method.
    assert_eq!(refused(&[lab], lab.0, "isFamous", "isKnown"), "`App\\Model\\Scientist` declares `isFamous()` in `src/Model/Scientist.php`: the rename changes only the declarations of the `.phem` files of the project");
    assert_eq!(refused(&[lab], lab.0, "displayName", "title"), "`App\\Model\\Named` declares `displayName()` in `src/Model/Named.php`: the rename changes only the declarations of the `.phem` files of the project");
    assert!(prepared_in(&[lab], lab.0, "isFamous").is_err(), "also before the new name");

    // A child class of a `.php` file overrides the method.
    let editor = ("src/Ui/Editor.phem", "<?phem\nnamespace App\\Ui;\n\nclass Editor\n{\n    public function save(): void\n    {\n    }\n}\n");
    assert_eq!(refused(&[editor], editor.0, "save", "store"), "`App\\Model\\Draft` declares `save()` in `src/Model/Draft.php`: the rename changes only the declarations of the `.phem` files of the project");

    // The new name.
    for name in ["", "2x", "a-b", "a b", "Shéll"] {
        assert_eq!(refused(&[], "src/Ui/Common/Layout.phem", "Layout(", name), format!("`{name}` is not a PHP name: use letters, digits and `_`, and no digit at the start"));
    }

    assert_eq!(refused(&[], "src/Ui/Common/Layout.phem", "Layout(", "shell"), "the name of a component starts with an uppercase letter: `<shell>` is an HTML element");
    assert_eq!(refused(&[], "src/Ui/Common/Layout.phem", "Initials(", "return"), "`return` is a reserved word of PHP");
    assert_eq!(refused(&[], "src/Ui/Common/Counter.phem", "Counter\n", "String"), "`String` is the name of a type of PHP");
    assert!(renamed("src/Ui/Common/Layout.phem", "Initials(", "letters").is_ok(), "a plain function can start with a lowercase letter");

    // The namespace has the name.
    assert_eq!(refused(&[], "src/Ui/Common/Layout.phem", "Layout(", "Avatar"), "`App\\Ui\\Common\\Avatar` is already a function");
    assert_eq!(refused(&[], "src/Ui/Common/Layout.phem", "Layout(", "Counter"), "`App\\Ui\\Common\\Counter` is already a class");

    // The class, a parent class or a child class has a method with the name.
    assert_eq!(refused(&[], "src/Ui/TeamPage.phem", "increment(): void", "reset"), "`App\\Ui\\TeamPage` already has a method `reset()`");
    assert_eq!(refused(&[SHAPE, SQUARE], SQUARE.0, "area(): int", "label"), "`App\\Ui\\Shapes\\Shape` already has a method `label()`");
    assert_eq!(refused(&[SHAPE, SQUARE], SHAPE.0, "area(): int", "double"), "`App\\Ui\\Shapes\\Circle` already has a method `double()`");

    // A file with a usage imports another symbol with the name.
    let slugs = ("src/Ui/Slugs.phem", "<?phem\nnamespace App\\Ui;\n\nuse function Acme\\slugify;\nuse function App\\Ui\\Common\\Initials;\n\nfunction Slugs(): string\n{\n    return slugify(Initials('Ada'));\n}\n");
    assert_eq!(refused(&[slugs], "src/Ui/Common/Layout.phem", "Initials(", "slugify"), "`src/Ui/Slugs.phem` imports another `slugify`: `Acme\\slugify`");

    // The file of the declaration imports another symbol with the name.
    let solo = ("src/Ui/Solo.phem", "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Common\\Avatar;\n\nfunction Solo()\n{\n    return 1;\n}\n");
    assert_eq!(refused(&[solo], solo.0, "Solo()", "Avatar"), "`src/Ui/Solo.phem` imports another `Avatar`: `App\\Ui\\Common\\Avatar`");

    // A file with a usage uses another symbol of its namespace with the name.
    let deck = ("src/Ui/Decks/Deck.phem", "<?phem\nnamespace App\\Ui\\Decks;\n\nuse Phem\\Attribute\\Component;\n\nuse function App\\Ui\\Cards\\Card;\n\n#[Component]\nfunction Tile()\n{\n    return <b />;\n}\n\nfunction Deck()\n{\n    return <div><Card /><Tile /></div>;\n}\n");
    assert_eq!(refused(&[CARDS, deck], CARDS.0, "Card()", "Tile"), "`src/Ui/Decks/Deck.phem` uses another `Tile`: `App\\Ui\\Decks\\Tile`");

    // A tag takes a function import before a class import: for a component, an import of the
    // other kind with the name is also another symbol.
    let board = ("src/Ui/Decks/Board.phem", "<?phem\nnamespace App\\Ui\\Decks;\n\nuse App\\Ui\\Common\\Counter;\n\nuse function App\\Ui\\Cards\\Card;\n\nfunction Board()\n{\n    return <div><Card /><Counter /></div>;\n}\n");
    assert_eq!(refused(&[CARDS, board], CARDS.0, "Card()", "Counter"), "`src/Ui/Decks/Board.phem` imports another `Counter`: `App\\Ui\\Common\\Counter`");

    // The cursor is on an alias.
    let frame = ("src/Ui/Frame.phem", "<?phem\nnamespace App\\Ui;\n\nuse function App\\Ui\\Common\\Layout as Frame;\n\nfunction Framed()\n{\n    return <Frame title=\"a\" />;\n}\n");
    assert_eq!(refused(&[frame], frame.0, "Frame title", "Shell"), "`Frame` is an alias of `App\\Ui\\Common\\Layout`: change it in the `use` statement");
    assert_eq!(refused(&[frame], frame.0, "Frame;", "Shell"), "`Frame` is an alias of `App\\Ui\\Common\\Layout`: change it in the `use` statement");

    // Another component replaces the component in the tags.
    let plates = ("src/Ui/Plates.phem", "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction Plate(int $size = 1)\n{\n    return <div />;\n}\n\n#[Component(replaces: Plate::class)]\nfunction MyPlate()\n{\n    return <b />;\n}\n\nfunction Table()\n{\n    return <Plate />;\n}\n");
    assert_eq!(refused(&[plates], plates.0, "Plate(int", "Dish"), "`App\\Ui\\MyPlate` replaces `App\\Ui\\Plate` in the tags: the rename cannot change them");
    assert_eq!(refused(&[plates], plates.0, "Plate />", "Dish"), "`App\\Ui\\MyPlate` replaces `App\\Ui\\Plate` in the tags: the rename cannot change them");
    assert_eq!(renamed_in(&[plates], plates.0, "MyPlate()", "OurPlate").unwrap(), [changed(plates.0, plates.1.replace("MyPlate", "OurPlate"))], "the replacement has its own name");

    // A property, a constant, a case or a prop gets a name that the class or the function has.
    assert_eq!(refused(&[CARD], CARD.0, "title = ''", "status"), "`App\\Ui\\Common\\Card` already has a property `$status`");
    assert_eq!(refused(&[CARD], CARD.0, "Open =", "Closed"), "`App\\Ui\\Common\\Status` already has a case `Closed`");
    assert_eq!(refused(&[CARD], CARD.0, "SIZE =", "LIMIT"), "`App\\Ui\\Common\\Card` already has a constant `LIMIT`");
    assert_eq!(refused(&[], "src/Ui/Common/Layout.phem", "title, ?Html", "footer"), "`Layout()` already has a parameter `$footer`");
    assert_eq!(refused(&[CARD], CARD.0, "text): Node", "shown"), "`Chip()` already has a variable `$shown`");
    assert_eq!(refused(&[CARD], CARD.0, "title = ''", "this"), "`$this` is a reserved variable of PHP");

    // The Twig code declares a variable with the new name: it hides the prop in its block.
    let list = ("src/Ui/List.phem", "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfunction List(string $title, array $items)\n{\n    return <ul>{% for key, item in items %}<li>{{ title }}</li>{% endfor %}{# {% set note = 1 %} #}</ul>;\n}\n\n#[Component]\nclass Panel\n{\n    public string $title = '';\n\n    public function render(): Node\n    {\n        return <p>{% set label = title %}{{ label }}</p>;\n    }\n}\n");
    assert_eq!(refused(&[list], list.0, "title, array", "item"), "`List()` already has a Twig variable `item`: it hides the new name in the markup");
    assert_eq!(refused(&[list], list.0, "title, array", "key"), "`List()` already has a Twig variable `key`: it hides the new name in the markup");
    assert_eq!(refused(&[list], list.0, "title, array", "loop"), "`List()` already has a Twig variable `loop`: it hides the new name in the markup");
    assert_eq!(refused(&[list], list.0, "title = ''", "label"), "`App\\Ui\\Panel` already has a Twig variable `label`: it hides the new name in the markup");
    assert!(renamed_in(&[list], list.0, "title, array", "note").is_ok(), "a name in a Twig comment is not a variable");
    assert_eq!(refused(&[CARD], CARD.0, "SIZE =", "class"), "`class` is a reserved name: `Name::class` is the name of the class");

    // A global constant: a constant of the namespace, of PHP or of `vendor/` has the new name.
    let caps = ("src/Ui/Common/Caps.phem", "<?phem\nnamespace App\\Ui\\Common;\n\nconst MAX = 9;\n\nfunction Caps() {}\n");
    assert_eq!(refused(&[LIMITS, caps], LIMITS.0, "LIMIT =", "MAX"), "`App\\Ui\\Common\\MAX` is already a constant");
    assert!(renamed_in(&[LIMITS, caps], LIMITS.0, "LIMIT =", "max").is_ok(), "`max` is another constant");
    assert_eq!(refused(&[LIMITS], LIMITS.0, "APP_DEBUG'", "PHP_EOL"), "`PHP_EOL` is already a constant");
    for name in ["null", "TRUE", "False"] {
        assert_eq!(refused(&[LIMITS], LIMITS.0, "LIMIT =", name), format!("`{name}` is a reserved name of PHP"));
    }

    // A global constant with the new name: the names without a namespace would get the renamed
    // constant.
    assert_eq!(refused(&[LIMITS], LIMITS.0, "LIMIT =", "PHP_EOL"), "`PHP_EOL` is a global constant: its names would get `App\\Ui\\Common\\PHP_EOL`");
    assert_eq!(refused(&[LIMITS], LIMITS.0, "LIMIT =", "APP_DEBUG"), "`APP_DEBUG` is a global constant: its names would get `App\\Ui\\Common\\APP_DEBUG`");

    // A file with a usage imports another constant with the new name.
    let gauge = ("src/Ui/Gauge.phem", "<?phem\nnamespace App\\Ui;\n\nuse const Acme\\CAP;\nuse const App\\Ui\\Common\\LIMIT;\n\nfunction Gauge()\n{\n    return LIMIT + CAP;\n}\n");
    assert_eq!(refused(&[LIMITS, gauge], LIMITS.0, "LIMIT =", "CAP"), "`src/Ui/Gauge.phem` imports another `CAP`: `Acme\\CAP`");

    // A file with a usage in another namespace has a constant of its namespace with the new name.
    let top = ("src/Ui/Top.phem", "<?phem\nnamespace App\\Ui;\n\nconst TOP = 1;\n\nfunction Top()\n{\n    return \\App\\Ui\\Common\\LIMIT + TOP;\n}\n");
    assert_eq!(refused(&[LIMITS, top], LIMITS.0, "LIMIT =", "TOP"), "`src/Ui/Top.phem` uses another `TOP`: `App\\Ui\\TOP`");

    // The constant is in a `.php` file.
    assert_eq!(refused(&[gauge], gauge.0, "CAP;\n}", "TOP"), "`CAP` is in `vendor/acme/lib/functions.php`: the rename changes only the declarations of the `.phem` files of the project");

    // Phem gives the content of a tag to `children`.
    assert_eq!(refused(&[], "src/Ui/Common/Layout.phem", "children = null", "content"), "Phem gives the content of a tag to the `children` slot: it cannot have another name");

    // A prop of a replaced component.
    assert_eq!(refused(&[plates], plates.0, "size = 1", "width"), "`App\\Ui\\MyPlate` replaces `App\\Ui\\Plate` in the tags: the rename cannot change them");

    // No declaration at the cursor.
    assert_eq!(refused(&[], "src/Ui/TeamPage.phem", "$short =", "name"), "no declaration has its name here");
}

#[test]
fn a_declaration_of_a_package_is_not_renamed() {
    let dir = package_project("vendor");
    let project = Project::load(&dir);
    let (text, offset) = cursor(&format!("{PAGE}use function Acme\\Ui\\Badge;\n\nfunction HomePage()\n{{\n    return <Ba‸dge label=\"x\" />;\n}}\n"));
    let index = Index::new(&project, Source::new(dir.join("src/Ui/HomePage.phem"), text));
    assert_eq!(crate::rename::prepare(&index, offset).unwrap_err(), "`Badge` is in `vendor/acme/ui/components/Badge.phem`: the rename changes only the declarations of the `.phem` files of the project");

    std::fs::remove_dir_all(dir).unwrap();
}

#[test]
fn a_rename_changes_no_file_of_a_package() {
    let dir = package_project("vendor");
    let chip = "<?phem\nnamespace Acme\\Ui;\n\nfunction chip(): string\n{\n    return \\App\\Ui\\mark('x');\n}\n";
    std::fs::write(dir.join("vendor/acme/ui/components/Chip.phem"), chip).unwrap();
    let marks = "<?phem\nnamespace App\\Ui;\n\nfunction mark(string $s): string\n{\n    return $s;\n}\n\nfunction marked(): string\n{\n    return mark('a');\n}\n";
    let file = dir.join("src/Ui/Marks.phem");
    std::fs::create_dir_all(file.parent().unwrap()).unwrap();
    std::fs::write(&file, marks).unwrap();

    let project = Project::load(&dir);
    let usages = Usages::load(&project, &std::collections::HashMap::new());
    let index = usages.index(&file).unwrap();
    let offset = marks.find("mark(string").unwrap();

    // The package file has a usage, and the rename does not change it.
    let target = crate::references::target_at(&index, offset).unwrap();
    assert_eq!(usages.find(&[target])[0].iter().map(|r| r.file.file_name().unwrap().to_str().unwrap()).collect::<Vec<_>>(), ["Marks.phem", "Chip.phem"]);
    let edits = crate::rename::rename(&usages, &index, offset, "sign").unwrap().edits;
    assert_eq!(edits.iter().map(|e| (e.file.as_path(), e.range.0)).collect::<Vec<_>>(), [(file.as_path(), offset), (file.as_path(), marks.find("mark('a')").unwrap())]);

    std::fs::remove_dir_all(dir).unwrap();
}

#[test]
fn no_rename_at_a_local_variable_or_an_html_tag() {
    let none = |needle: &str| assert_eq!(prepared_in(&[], "src/Ui/TeamPage.phem", needle), Ok(None), "{needle}");
    none("button onClick");
    none("onClick");
    none("$short =");
    none("short }}");
    none("Attribute\\{Component");
    none("namespace");

    // A declaration, a tag, the component part and the slot part of a slot tag, a prop, and a
    // property.
    let name = |needle: &str| prepared_in(&[], "src/Ui/TeamPage.phem", needle).unwrap();
    assert_eq!(name("title=x").as_deref(), Some("title"));
    assert_eq!(name("footer><Avatar").as_deref(), Some("footer"));
    assert_eq!(name("count++").as_deref(), Some("count"));
    assert_eq!(name("count = 0").as_deref(), Some("count"));
    assert_eq!(name("increment(): void").as_deref(), Some("increment"));
    assert_eq!(name("increment }}").as_deref(), Some("increment"));
    assert_eq!(name("Layout title=x").as_deref(), Some("Layout"));
    assert_eq!(name("Layout.footer").as_deref(), Some("Layout"));
    assert_eq!(name("TeamPage").as_deref(), Some("TeamPage"));

    // A route name is not the name of its page.
    let nav = ("src/Ui/Nav.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Nav()\n{\n    return <a href={{ path('app_ui_teampage') }}>d</a>;\n}\n");
    assert_eq!(prepared_in(&[nav], nav.0, "app_ui_teampage"), Ok(None));
}

#[test]
fn a_use_statement_resolves_the_exact_name() {
    let src = "<?phem\nnamespace App\\Ui\\Cards;\n\nuse function App\\Ui\\Cards\\{BigCard, Ca‸rd};\n\nfunction BigCard() {}\n\nfunction Card() {}\n";
    assert_eq!(line_of(&at(src, "src/Ui/Cards/Cards.phem").unwrap(), src), 7, "`Card`, not `BigCard`");

    let src = src.replace("Ca‸rd", "Card").replace("{BigCard", "{Big‸Card");
    assert_eq!(line_of(&at(&src, "src/Ui/Cards/Cards.phem").unwrap(), &src), 5);
}

// --- Class names in markup -----------------------------------------------------------------------

const CLASS_USES: &str = "<?phem\nnamespace App\\Ui;\n\nuse App\\Model\\Status;\n\n";

#[test]
fn a_dot_after_a_class_shows_its_cases_and_cases_of_an_enum() {
    let r = run(&format!("{CLASS_USES}function HomePage()\n{{\n    return <p>{{{{ Status.| }}}}</p>;\n}}\n"));
    assert_eq!(r.get("Active").kind, ItemKind::EnumMember);
    assert!(r.find("Gone").is_some());
    assert_eq!(snippet(r.get("cases")), "cases()$0");
    assert!(r.find("value").is_none(), "not the attributes of a case");
}

#[test]
fn path_shows_the_pages_with_their_import() {
    let src = format!("{CLASS_USES}function HomePage()\n{{\n    return <a href={{{{ path(Gal| }}}} />;\n}}\n");
    let r = run(&src);
    let item = r.get("GalleryPage");
    assert_eq!(item.kind, ItemKind::Class);
    assert!(apply(&r.text, item).contains("use App\\Ui\\Gallery\\GalleryPage;"));
    assert!(r.find("Layout").is_none(), "a component that is not a page");

    // A route name in a variable.
    let r = run(&format!("{CLASS_USES}function HomePage(string $route)\n{{\n    return <a href={{{{ path(| }}}} />;\n}}\n"));
    assert!(r.find("GalleryPage").is_some());
    assert!(r.find("route").is_some(), "the variables too");
}

#[test]
fn path_shows_no_error_page_and_a_plain_function_is_not_a_page() {
    let src = "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\{ErrorPage, Page};\n\n#[ErrorPage]\nfunction NotFoundPage(int $status) { return <p />; }\n\n#[Page('/team')]\nfunction TeamPage() { return <p />; }\n\nfunction Shout(string $s): string { return $s; }\n\nfunction HomePage()\n{\n    return <a href={{ path(|) }} />;\n}\n";
    let r = run(src);
    assert!(r.find("TeamPage").is_some());
    assert!(r.find("NotFoundPage").is_none(), "an error page has no route");

    // A plain PHP function is not a component: phemc reads `Shout` as a variable.
    let src = src.replace("path(|)", "path(Sh\u{2038}out)");
    assert!(at(&src, "src/Ui/HomePage.phem").and_then(|s| s.location).is_none());
    let team = src.replace("Sh\u{2038}out", "Te\u{2038}amPage");
    assert!(at(&team, "src/Ui/HomePage.phem").and_then(|s| s.location).is_some(), "a function page");
}

#[test]
fn a_twig_variable_or_a_plain_class_is_not_a_class_name() {
    // A loop variable with the name of an imported class.
    let r = run(&format!("{CLASS_USES}function HomePage()\n{{\n    return <p>{{% for Status in [1] %}}{{{{ Status.| }}}}{{% endfor %}}</p>;\n}}\n"));
    assert!(r.find("Active").is_none());

    // A class of the namespace that is not a component or an enum: phemc does not know it.
    let src = "<?phem\nnamespace App\\Ui;\n\nfinal class Limits { const MAX = 3; }\n\nfunction HomePage()\n{\n    return <p>{{ Limits.| }}</p>;\n}\n";
    assert!(run(src).find("MAX").is_none());
}

#[test]
fn a_class_name_in_markup_goes_to_the_class_and_its_case() {
    let def = |markup: &str| format!("{CLASS_USES}use App\\Ui\\Gallery\\GalleryPage;\n\nfunction HomePage()\n{{\n    return {markup};\n}}\n");

    let src = def("<p>{{ Status.Act‸ive }}</p>");
    assert_eq!(target(&at_page(&src), &src), pair("src/Model/Status.php", "Active = 'active';"));

    let src = def("<p>{{ Sta‸tus.Active }}</p>");
    assert_eq!(target(&at_page(&src), &src), pair("src/Model/Status.php", "Status: string"));

    let src = def("<a href={{ path(Galle‸ryPage) }} />");
    let r = at_page(&src);
    assert_eq!(target(&r, &src), pair("src/Ui/Gallery/GalleryPage.phem", "GalleryPage"));

    assert!(hover(&at_page(&def("<p>{% for s in Status.ca‸ses() %}{% endfor %}</p>"))).contains("The cases of `App\\Model\\Status`"));
}

// --- Signature help ------------------------------------------------------------------------------

/// The label of the signature at the cursor, with the active parameter in brackets.
fn signature(source: &str) -> Option<String> {
    let (text, offset) = cursor(source);
    let project = Project::load(root());
    let index = Index::new(&project, Source::new(root().join("src/Ui/HomePage.phem"), text));
    let s = crate::signature::signature_at(&index, offset)?;
    let current = s.current();
    let c = &current.callable;

    Some(match current.active.map(|a| c.params[a].range) {
        Some((start, end)) => format!("{}[{}]{}", &c.label[..start], &c.label[start..end], &c.label[end..]),
        None => c.label.clone(),
    })
}

fn sig(markup: &str, body: &str) -> Option<String> {
    signature(&def_fn(markup, body))
}

#[test]
fn signature_help_for_php_calls() {
    let body = |call: &str| format!("    {call}\n");
    assert_eq!(sig("<p />", &body("$s->like(|);")).as_deref(), Some("like([int $n = 1]): static"));
    assert_eq!(sig("<p />", &body("$repo->find(|")).as_deref(), Some("find([int $id]): ?Scientist"));
    assert_eq!(sig("<p />", &body("Scientist::create('a', |);")).as_deref(), Some("create(string $name): self"), "an argument too many");
    assert_eq!(sig("<p />", &body("$x = new Scientist('Ada', |);")).as_deref(), Some("Scientist(string $name, [string $profession], int $likes = 0)"));
    assert_eq!(sig("<p />", &body("$x = new Scientist(likes: |);")).as_deref(), Some("Scientist(string $name, string $profession, [int $likes = 0])"), "a named argument");
    assert_eq!(sig("<p />", &body("$x = \\App\\Ui\\Common\\Initials(|);")).as_deref(), Some("Initials([string $name]): string"));

    // The commas of an array, a nested call and a string do not count.
    assert_eq!(sig("<p />", &body("$x = new Scientist(['a', 'b'], $repo->find('c,d'), |);")).as_deref(), Some("Scientist(string $name, string $profession, [int $likes = 0])"));
    assert_eq!(sig("<p />", &body("$repo->find($s->like(|));")).as_deref(), Some("like([int $n = 1]): static"));
    assert_eq!(sig("<p />", &body("$repo->find($s->like(1)|);")).as_deref(), Some("find([int $id]): ?Scientist"));
    assert_eq!(sig("<p />", &body("$repo->find([|]);")).as_deref(), Some("find([int $id]): ?Scientist"), "in an array argument");
    assert_eq!(sig("<p />", &body("$repo->find((1 + |));")).as_deref(), Some("find([int $id]): ?Scientist"), "in parentheses");

    // No call.
    for code in ["if (|) {}", "$repo->find(1);|", "$repo->find(fn () => {|", "$x = '$repo->find(|';", "$repo->missing(|"] {
        assert_eq!(sig("<p />", &body(code)), None, "{code}");
    }
}

#[test]
fn signature_help_for_twig_calls() {
    assert_eq!(sig("<p>{{ path('app_home', |) }}</p>", "").as_deref(), Some("path(name, [parameters = []], relative = false)"));
    assert_eq!(sig("<p>{{ path('app_|') }}</p>", "").as_deref(), Some("path([name], parameters = [], relative = false)"), "in a string");
    assert_eq!(sig("<p>{{ path('x', {a: 1, |}) }}</p>", "").as_deref(), Some("path(name, [parameters = []], relative = false)"), "in a hash");
    assert_eq!(sig("<p>{{ url('x', schemeRelative: |) }}</p>", "").as_deref(), Some("url(name, parameters = [], [schemeRelative = false])"));
    assert_eq!(sig("<p>{{ max(1, 2, 3, |) }}</p>", "").as_deref(), Some("max([...values])"), "a variadic parameter");
    assert_eq!(sig("<p>{{ s.name|split(‸) }}</p>", "").as_deref(), Some("split([delimiter], limit = null)"), "a filter");
    assert_eq!(sig("<p>{{ s.likes|money(‸) }}</p>", "").as_deref(), Some("money([currency = 'EUR'])"), "a filter of the app");
    assert_eq!(sig("<p>{{ initials('Ada', ‸) }}</p>", "").as_deref(), Some("initials(name, [max = 2])"), "a function of the app");
    assert_eq!(sig("<p>{{ s.like(|) }}</p>", "").as_deref(), Some("like([int $n = 1]): static"), "a method of a variable");
    assert_eq!(sig("<p>{{ s.name|lower(‸) }}</p>", ""), None, "a filter without arguments");
    assert_eq!(sig("<p>{{ path('x') }}|</p>", ""), None);
}

#[test]
fn signature_help_for_a_handler() {
    let src = "<?phem\nnamespace App\\Ui;\n\nuse Phem\\Attribute\\Component;\n\n#[Component]\nfinal class Todos\n{\n    /** Remove a todo. */\n    public function remove(int $id, bool $force = false): void\n    {\n    }\n\n    public function render()\n    {\n        return <button onClick={{ remove(1, |) }}>x</button>;\n    }\n}\n";
    assert_eq!(signature(src).as_deref(), Some("remove(int $id, [bool $force = false]): void"));

    let (text, offset) = cursor(src);
    let project = Project::load(root());
    let index = Index::new(&project, Source::new(root().join("src/Ui/HomePage.phem"), text));
    assert_eq!(crate::signature::signature_at(&index, offset).unwrap().current().callable.doc, "Remove a todo.");
}

#[test]
fn skeletons_of_an_empty_file() {
    let r = run_in("|", "src/Ui/Common/Counter.phem");
    assert_eq!(r.labels(), ["component", "class component", "page"]);
    assert!(r.items.iter().all(|i| i.kind == ItemKind::Snippet && i.range == (0, 0)));

    assert_eq!(
        r.get("component").snippet.as_deref(),
        Some("<?phem\n\nnamespace App\\\\Ui\\\\Common;\n\nuse Phem\\\\Attribute\\\\Component;\nuse Phem\\\\Node;\n\n#[Component]\nfunction ${1:Counter}(): Node\n{\n    return (\n        <div>$0</div>\n    );\n}\n")
    );
    assert_eq!(
        r.get("class component").snippet.as_deref(),
        Some("<?phem\n\nnamespace App\\\\Ui\\\\Common;\n\nuse Phem\\\\Attribute\\\\Component;\nuse Phem\\\\Node;\n\n#[Component]\nfinal class ${1:Counter}\n{\n    public function render(): Node\n    {\n        return (\n            <div>$0</div>\n        );\n    }\n}\n")
    );
    assert_eq!(
        r.get("page").snippet.as_deref(),
        Some("<?phem\n\nnamespace App\\\\Ui\\\\Common;\n\nuse Phem\\\\Attribute\\\\Page;\nuse Phem\\\\Node;\n\n#[Page('${2:/counter}')]\nfinal class ${1:CounterPage}\n{\n    public function render(): Node\n    {\n        return (\n            <div>$0</div>\n        );\n    }\n}\n")
    );
}

#[test]
fn skeletons_replace_one_word() {
    let r = run_in("comp|", "src/Ui/Counter.phem");
    assert_eq!(r.get("component").range, (0, 4));

    // The cursor in the word.
    let r = run_in("co|mp", "src/Ui/Counter.phem");
    assert_eq!(r.get("page").range, (0, 4));

    // The file keeps its line break at the end.
    let r = run_in("|\n", "src/Ui/Counter.phem");
    assert!(r.get("component").snippet.as_deref().unwrap().ends_with("    );\n}"));
}

#[test]
fn skeletons_only_in_a_file_without_code() {
    for source in ["<?phem\n|", "<|", "  |", "comp |", "|<?phem"] {
        let r = run_in(source, "src/Ui/Counter.phem");
        assert!(r.find("component").is_none(), "{source:?}");
    }
}

#[test]
fn skeleton_names_and_paths() {
    let page = |file: &str| run_in("|", file).get("page").snippet.clone().unwrap();

    assert!(page("src/Ui/TeamPage.phem").contains("#[Page('${2:/team}')]\nfinal class ${1:TeamPage}\n"));
    assert!(page("src/Ui/TeamMembers.phem").contains("#[Page('${2:/team-members}')]\nfinal class ${1:TeamMembersPage}\n"));

    let component = |file: &str| run_in("|", file).get("component").snippet.clone().unwrap();
    assert!(component("src/Ui/card.phem").contains("function ${1:Card}()"));
    assert!(component("src/Ui/my-card.phem").contains("function ${1:Name}()"));
}

#[test]
fn skeleton_namespace_from_psr4() {
    let project = Project::load(root());
    assert_eq!(project.namespace_of(&root().join("src/Ui/Common/Counter.phem")).as_deref(), Some("App\\Ui\\Common"));
    assert_eq!(project.namespace_of(&root().join("src/Counter.phem")).as_deref(), Some("App"));
    assert_eq!(project.namespace_of(&root().join("src/my-dir/Counter.phem")), None);
    assert_eq!(project.namespace_of(&root().join("templates/Counter.phem")), None);

    // Outside the PSR-4 directories, the skeleton has no namespace.
    let r = run_in("|", "templates/Counter.phem");
    assert!(r.get("component").snippet.as_deref().unwrap().starts_with("<?phem\n\nuse Phem\\\\Attribute\\\\Component;"));
}

const COUNTER: (&str, &str) = (
    "src/Ui/Common/Counter.phem",
    r#"<?phem
namespace App\Ui\Common;

use Phem\Attribute\{Component, Prop, State};
use Phem\Node;
use Phem\Root;

#[Component]
final class Counter
{
    #[Prop] public string $label = 'Clicked';
    #[State] public int $count = 0;

    public function increment(): void
    {
        ++$this->count;
    }

    public function render(): Node
    {
        $total = $this->count;

        return (
            <Card title={{ label }} status={{ Status.Open }}>
                {% for step in [1, Card.SIZE] %}
                    <button onClick={{ increment }} aria-label="Add">{{ label }} {{ count|number_format }} {{ step }} {{ total }}</button>
                {% endfor %}
                <Missing />
                <Root tag="span">{{ path('home') }} {{ max(count, 1) }}</Root>
            </Card>
        );
    }
}

#[Component]
function Badge(string $text): Node
{
    return <Chip text={{ text }} />;
}
"#,
);

/// The semantic tokens of a file, in the project with the `extra` files, as
/// `line:text type`, with ` +lib` for a default library and ` +readonly`.
fn tokens_in(extra: &[(&str, &str)], file: &str) -> Vec<String> {
    with_files(extra, |usages, _| {
        let index = usages.index(&root().join(file)).unwrap();
        let text = index.current.text.as_str();

        semantic_tokens(&index)
            .iter()
            .map(|t| {
                let line = text[..t.range.0].matches('\n').count() + 1;
                let lib = if t.modifiers & DEFAULT_LIBRARY != 0 { " +lib" } else { "" };
                let readonly = if t.modifiers & READONLY != 0 { " +readonly" } else { "" };

                format!("{line}:{} {:?}{lib}{readonly}", &text[t.range.0..t.range.1], t.ty)
            })
            .collect()
    })
}

#[test]
fn the_semantic_tokens_tell_what_each_name_of_the_markup_is() {
    let tokens = tokens_in(&[CARD, COUNTER], COUNTER.0);

    // The declaration of a `{% for %}` variable has no symbol: the grammar colors it.
    assert_eq!(
        tokens,
        [
            "24:Card Class",
            "24:title Property",
            "24:label Property",
            "24:status Property",
            "24:Status Enum",
            "24:Open EnumMember",
            "25:Card Class",
            "25:SIZE Property +readonly",
            "26:onClick Event",
            "26:increment Method",
            "26:label Property",
            "26:count Property",
            "26:number_format Function +lib",
            "26:step Variable",
            "26:total Variable",
            "29:Root Class +lib",
            "29:tag Property",
            "29:path Function +lib",
            "29:max Function +lib",
            "29:count Property",
            "29:Root Class +lib",
            "30:Card Class",
            "38:Chip Class",
            "38:text Property",
            "38:text Parameter",
        ]
    );
}

#[test]
fn the_semantic_tokens_leave_the_php_code_the_html_and_the_unknown_names_to_the_grammar() {
    let tokens = tokens_in(&[CARD, COUNTER], COUNTER.0);

    // The PHP code (`$total`, `$this->count`), the HTML element and attribute (`button`,
    // `aria-label`), the Twig tags, the route name and an unknown component.
    for name in ["button", "aria", "for", "endfor", "home", "Missing", "increment(): void"] {
        assert!(!tokens.iter().any(|t| t.split(' ').next().unwrap().ends_with(&format!(":{name}"))), "{name}: {tokens:?}");
    }

    assert!(!tokens.iter().any(|t| t.starts_with("11:") || t.starts_with("16:") || t.starts_with("21:")), "{tokens:?}");
}

// --- PHP built-in symbols ------------------------------------------------------------------------

/// The labels of the items in the order of their sort text.
fn ordered(r: &Run) -> Vec<&str> {
    let mut items: Vec<&Item> = r.items.iter().collect();
    items.sort_by(|a, b| (&a.sort_text, &a.label).cmp(&(&b.sort_text, &b.label)));
    items.into_iter().map(|i| i.label.as_str()).collect()
}

#[test]
fn completes_the_php_built_in_functions() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $slug = str_|\n}}\n"));

    for label in ["str_contains", "str_replace", "str_starts_with"] {
        assert!(r.find(label).is_some(), "{label}");
    }

    let item = r.get("str_contains");
    assert_eq!(item.kind, ItemKind::Function);
    assert_eq!(item.detail, "str_contains(string $haystack, string $needle): bool");
    assert!(item.documentation.as_deref().unwrap().ends_with("PHP built-in (`Core`)"), "{:?}", item.documentation);
    assert!(item.edits.is_empty(), "PHP finds a global function from a namespace: no import");
    assert_eq!(item.insert.as_deref(), Some("str_contains"));
    assert!(r.find("mb_strlen").is_none(), "only the built-in symbols that start with the typed name");
}

#[test]
fn the_project_functions_come_before_the_built_in_functions() {
    let r = run(&format!("{PAGE}function str_slug(string $s): string\n{{\n    return $s;\n}}\n\nfunction HomePage()\n{{\n    $slug = str_|\n}}\n"));
    let order = ordered(&r);
    let position = |label: &str| order.iter().position(|l| *l == label).unwrap_or_else(|| panic!("no item `{label}`"));
    assert!(position("str_slug") < position("str_contains"), "{order:?}");
}

#[test]
fn completes_the_php_built_in_constants() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $eol = PHP_EO|\n}}\n"));
    assert_eq!(r.get("PHP_EOL").kind, ItemKind::Constant);
    assert!(r.get("PHP_EOL").edits.is_empty());

    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $json = json_encode([], JSON_THR|\n}}\n"));
    assert!(r.find("JSON_THROW_ON_ERROR").is_some());
}

#[test]
fn the_hover_of_a_built_in_function_has_its_signature() {
    let r = at("<?phem\nfunction HomePage()\n{\n    $n = mb_str‸len('a');\n}\n", "src/Ui/HomePage.phem").expect("no symbol");
    assert_eq!(hover(&r), "```php\nfunction mb_strlen(string $string, ?string $encoding = null): int\n```\n\nGet string length.\n\nPHP built-in (`mbstring`)");
}

#[test]
fn the_hover_of_a_built_in_function_in_a_namespace() {
    let r = at_page(&def_fn("<p />", "    $n = mb_str‸len($s->name);\n"));
    assert_eq!(hover(&r), "```php\nfunction mb_strlen(string $string, ?string $encoding = null): int\n```\n\nGet string length.\n\nPHP built-in (`mbstring`)");
}

#[test]
fn signature_help_of_a_built_in_function() {
    assert_eq!(sig("<p />", "    $n = mb_strlen(|);\n").as_deref(), Some("mb_strlen([string $string], ?string $encoding = null): int"));
    assert_eq!(sig("<p />", "    $n = mb_strlen($s->name, |);\n").as_deref(), Some("mb_strlen(string $string, [?string $encoding = null]): int"));
}

#[test]
fn completes_the_members_of_a_built_in_class() {
    for body in ["    (new \\DateTimeImmutable())->|\n", "    $at = new \\DateTimeImmutable();\n    $at->|\n"] {
        let r = run(&format!("{PAGE}function HomePage()\n{{\n{body}}}\n"));

        for label in ["format", "modify", "getTimestamp", "setTimezone"] {
            assert!(r.find(label).is_some(), "{label} in {body}");
        }

        assert_eq!(r.get("format").detail, "(string $format): string");
        assert!(r.find("createFromFormat").is_none(), "a static method");
    }
}

#[test]
fn completes_the_static_members_of_a_built_in_class() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $at = \\DateTimeImmutable::|\n}}\n"));
    assert!(r.find("createFromFormat").is_some());
    assert!(r.find("ATOM").is_some(), "a constant of DateTimeInterface");
}

#[test]
fn completes_the_twig_members_of_a_built_in_class() {
    let r = run(&format!("{PAGE}use Phem\\Attribute\\Component;\n\n#[Component]\nfunction Excerpt(\\DateTimeImmutable $at)\n{{\n    return <time>{{{{ at.| }}}}</time>;\n}}\n"));
    assert!(r.find("format").is_some(), "{:?}", r.labels());
    assert!(r.find("timestamp").is_some(), "the getter of getTimestamp() as a name");
}

#[test]
fn a_component_inherits_the_members_of_a_built_in_interface() {
    let src = "<?phem\nnamespace App\\Ui;\n\nfinal class Basket implements \\IteratorAggregate, \\Countable\n{\n    public function render()\n    {\n        $this->|\n    }\n}\n";
    let r = run_in(src, "src/Ui/Basket.phem");
    assert!(r.find("getIterator").is_some());
    assert!(r.find("count").is_some());
}

#[test]
fn a_vendor_symbol_replaces_a_built_in_symbol() {
    let dir = temp_dir();
    let files = [
        ("composer.json", "{}"),
        ("vendor/composer/autoload_psr4.php", "<?php\nreturn array();\n"),
        ("vendor/composer/autoload_files.php", "<?php\n$vendorDir = dirname(__DIR__);\nreturn array(\n    'abc' => $vendorDir . '/symfony/polyfill-mbstring/bootstrap.php',\n);\n"),
        ("vendor/symfony/polyfill-mbstring/bootstrap.php", "<?php\n\nif (!function_exists('mb_str_pad')) {\n    function mb_str_pad(string $string, int $length): string { return $string; }\n}\n"),
    ];

    for (name, content) in files {
        let path = dir.join(name);
        std::fs::create_dir_all(path.parent().unwrap()).unwrap();
        std::fs::write(path, content).unwrap();
    }

    let (text, offset) = cursor("<?phem\nfunction HomePage()\n{\n    $s = mb_str_p‸ad('a', 3);\n}\n");
    let project = Project::load(&dir);
    let index = Index::new(&project, Source::new(dir.join("src/HomePage.phem"), text));
    let s = symbol_at(&index, offset).expect("no symbol");
    let location = s.location.as_ref().expect("no location");
    assert_eq!(location.file, dir.join("vendor/symfony/polyfill-mbstring/bootstrap.php"));
    assert!(hover(&s).contains("mb_str_pad(string $string, int $length): string"), "{}", hover(&s));
    assert!(hover(&s).ends_with("Defined in `vendor/symfony/polyfill-mbstring/bootstrap.php`"), "{}", hover(&s));

    // The completion shows the polyfill once, with no import.
    let (text, offset) = cursor("<?phem\nnamespace App;\n\nfunction HomePage()\n{\n    $s = mb_str_p‸\n}\n");
    let index = Index::new(&project, Source::new(dir.join("src/HomePage.phem"), text));
    let items = complete(&index, offset, None);
    let found: Vec<&Item> = items.iter().filter(|i| i.label == "mb_str_pad").collect();
    assert_eq!(found.len(), 1);
    assert_eq!(found[0].detail, "mb_str_pad(string $string, int $length): string");
    assert!(found[0].edits.is_empty());
}

#[test]
fn a_built_in_symbol_has_no_definition() {
    let r = at_page(&def_fn("<p />", "    $n = mb_str‸len('a');\n"));
    assert!(r.location.is_none());

    let r = at_page(&def_fn("<p />", "    $at = new \\DateTime‸Immutable();\n"));
    assert!(r.location.is_none());
    assert!(hover(&r).starts_with("```php\nclass DateTimeImmutable implements \\DateTimeInterface\n```"), "{}", hover(&r));
    assert!(hover(&r).ends_with("PHP built-in (`date`)"), "{}", hover(&r));
}

const BASKET: (&str, &str) = (
    "src/Ui/Basket.phem",
    "<?phem\nnamespace App\\Ui;\n\nfinal class Basket implements \\Countable\n{\n    public function count(): int\n    {\n        return 0;\n    }\n\n    public function render()\n    {\n        return $this->count();\n    }\n}\n",
);

#[test]
fn the_rename_of_a_method_of_a_built_in_interface_stops() {
    let error = renamed_in(&[BASKET], BASKET.0, "count()", "size").expect_err("count");
    assert_eq!(error, "`Countable` declares `count()` in PHP: the rename changes only the declarations of the `.phem` files of the project");
}

#[test]
fn the_references_of_a_method_of_a_built_in_interface_are_in_the_project() {
    assert_eq!(references_in(&[BASKET], BASKET.0, "count()"), ["src/Ui/Basket.phem:13:count"]);
}

#[test]
fn completes_a_built_in_class_with_its_import() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $at = new DateTimeImm|\n}}\n"));
    let item = r.get("DateTimeImmutable");
    assert_eq!(item.kind, ItemKind::Class);
    assert!(item.sort_text.starts_with('3'), "{}", item.sort_text);
    assert_eq!(item.edits.len(), 1, "a class needs an import in a namespace");
    assert!(item.edits[0].text.contains("use DateTimeImmutable;"), "{:?}", item.edits[0].text);
    assert!(r.find("ArrayObject").is_none(), "only the built-in classes that start with the typed name");

    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $r = new Randomiz|\n}}\n"));
    let item = r.get("Randomizer");
    assert_eq!(item.detail, "Random\\Randomizer");
    assert!(item.edits[0].text.contains("use Random\\Randomizer;"), "{:?}", item.edits[0].text);
}

#[test]
fn the_completion_doc_of_a_built_in_member_has_its_extension() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $at = new \\DateTimeImmutable();\n    $at->|\n}}\n"));
    let doc = r.get("format").documentation.clone().unwrap_or_default();
    assert!(doc.ends_with("PHP built-in (`date`)"), "{doc}");
    assert!(!doc.contains("<php>"), "{doc}");
}

#[test]
fn completes_only_the_built_in_classes_of_the_typed_segment() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $at = new \\DateTimeImm|\n}}\n"));
    assert!(r.find("DateTimeImmutable").is_some(), "{:?}", r.labels());
    assert!(r.find("ArrayObject").is_none(), "{:?}", r.labels());
}

#[test]
fn the_hover_of_a_built_in_method() {
    let r = at_page(&def_fn("<p />", "    $at = new \\DateTimeImmutable();\n    $s = $at->for‸mat('Y');\n"));
    assert!(r.location.is_none());
    assert!(hover(&r).contains("format(string $format): string"), "{}", hover(&r));
    assert!(hover(&r).ends_with("PHP built-in (`date`)"), "{}", hover(&r));
}

#[test]
fn the_hover_of_a_built_in_class_constant() {
    let r = at_page(&def_fn("<p />", "    $f = \\DateTimeInterface::AT‸OM;\n"));
    assert!(r.location.is_none());
    assert!(hover(&r).contains("ATOM"), "{}", hover(&r));
    assert!(hover(&r).ends_with("PHP built-in (`date`)"), "{}", hover(&r));
}

#[test]
fn an_overloaded_built_in_function_has_one_item() {
    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $s = strt|\n}}\n"));
    assert_eq!(r.items.iter().filter(|i| i.label == "strtr").count(), 1);
}

#[test]
fn the_hover_of_a_global_constant() {
    let r = at_page(&def_fn("<p />", "    $eol = PHP_E‸OL;\n"));
    assert!(r.location.is_none());
    assert!(r.built_in.is_some());
    assert_eq!(hover(&r), "```php\nconst PHP_EOL\n```\n\nPHP built-in (`Core`)");

    let r = at("<?phem\nnamespace App\\Ui;\n\nconst LIMIT = 10;\n\nfunction HomePage()\n{\n    $n = LIM‸IT;\n}\n", "src/Ui/HomePage.phem").expect("no symbol");
    assert!(r.built_in.is_none());
    assert!(hover(&r).starts_with("```php\nconst App\\Ui\\LIMIT\n```"), "{}", hover(&r));
}

/// The symbol at the cursor of a source, in the project with the `extra` `.phem` files.
fn at_with(extra: &[(&str, &str)], source: &str, file: &str) -> Option<Symbol> {
    let (text, offset) = cursor(source);
    let mut project = Project::load(root());
    let mut open = std::collections::HashMap::new();
    for (name, content) in extra {
        let path = root().join(name);
        project.update_phem(&path, Some(content));
        open.insert(path.clone(), Source::new(path, content.to_string()));
    }

    let index = Index::new(&project, Source::new(root().join(file), text)).with_open(std::rc::Rc::new(open));

    symbol_at(&index, offset)
}

const LIMITS: (&str, &str) = ("src/Ui/Common/Limits.phem", "<?phem\nnamespace App\\Ui\\Common;\n\nconst LIMIT = 3;\ndefine('APP_DEBUG', false);\ndefine( \"\\\\APP_ENV\", 'dev');\n\nfunction Limits() {}\n");

#[test]
fn a_global_constant_goes_to_its_declaration() {
    // In the same file.
    let page = "<?phem\nnamespace App\\Ui;\n\nconst LIMIT = 10;\n\nfunction HomePage()\n{\n    $n = LIM‸IT;\n}\n";
    let r = at(page, "src/Ui/HomePage.phem").expect("no symbol");
    assert_eq!(target(&r, page), pair("src/Ui/HomePage.phem", "LIMIT = 10;"));

    // In another file: a qualified name, an imported name, the name in the import, and a define().
    let limit = pair(LIMITS.0, "LIMIT = 3;");
    for (uses, body) in [
        ("", "\\App\\Ui\\Common\\LIM‸IT"),
        ("", "Common\\LIM‸IT"),
        ("use const App\\Ui\\Common\\LIMIT;\n\n", "LIM‸IT"),
        ("use const App\\Ui\\Common\\LIM‸IT;\n\n", "LIMIT"),
        ("", "<p>{{ constant('App\\\\Ui\\\\Common\\\\LIM‸IT') }}</p>"),
    ] {
        let page = format!("<?phem\nnamespace App\\Ui;\n\n{uses}function HomePage()\n{{\n    $n = {body};\n}}\n");
        let r = at_with(&[LIMITS], &page, "src/Ui/HomePage.phem").unwrap_or_else(|| panic!("no symbol: {body}"));
        assert_eq!(target_in(&r, LIMITS.1), limit, "{body}");
        assert!(r.built_in.is_none());
    }

    // Not a global constant: a single `\` (Twig removes it), and a call with an object.
    for body in ["<p>{{ constant('App\\Ui\\Common\\LIM‸IT') }}</p>", "<p>{{ constant('LIM‸IT', card) }}</p>"] {
        let page = format!("<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{{\n    $n = {body};\n}}\n");
        assert!(at_with(&[LIMITS], &page, "src/Ui/HomePage.phem").and_then(|r| r.location).is_none(), "{body}");
    }

    let page = "<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{\n    $d = APP_DEB‸UG;\n}\n";
    let r = at_with(&[LIMITS], page, "src/Ui/HomePage.phem").expect("no symbol");
    assert_eq!(target_in(&r, LIMITS.1), pair(LIMITS.0, "APP_DEBUG', false);"));

    // A name with a leading `\`, in double quotes.
    let page = "<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{\n    $e = \\APP_E‸NV;\n}\n";
    let r = at_with(&[LIMITS], page, "src/Ui/HomePage.phem").expect("no symbol");
    assert_eq!(target_in(&r, LIMITS.1), pair(LIMITS.0, "APP_ENV\", 'dev');"));

    // A PHP constant: the stub never goes to the editor.
    let r = at_page(&def_fn("<p />", "    $eol = PHP_E‸OL;\n"));
    assert!(r.location.is_none());
}

/// The file and the line text from the location, in a file that is not on disk.
fn target_in(s: &Symbol, text: &str) -> (String, String) {
    let loc = s.location.as_ref().expect("no location");
    let line_end = text[loc.offset..].find('\n').map_or(text.len(), |i| loc.offset + i);

    (loc.file.strip_prefix(root()).unwrap().display().to_string(), text[loc.offset..line_end].to_string())
}

#[test]
fn the_references_of_a_built_in_symbol_are_its_usages_in_the_project() {
    let meter = ("src/Ui/Meter.phem", "<?phem\nnamespace App\\Ui;\n\nfunction Meter(string $s)\n{\n    $at = new \\DateTimeImmutable();\n    return mb_strlen($s) + \\mb_strlen('a') + (int) $at->format('Y');\n}\n");
    let gauge = ("src/Ui/Gauge.phem", "<?phem\nnamespace App\\Ui;\n\nuse DateTimeImmutable;\n\nfunction Gauge(string $s)\n{\n    // mb_strlen\n    $at = DateTimeImmutable::createFromFormat('Y', '2026');\n    return mb_strlen($s);\n}\n");

    // No declaration in a stub, no comment and no import.
    assert_eq!(references_in(&[meter, gauge], meter.0, "mb_strlen($s)"), ["src/Ui/Gauge.phem:10:mb_strlen", "src/Ui/Meter.phem:7:mb_strlen", "src/Ui/Meter.phem:7:\\mb_strlen"]);
    assert_eq!(references_in(&[meter, gauge], gauge.0, "DateTimeImmutable::"), ["src/Ui/Gauge.phem:9:DateTimeImmutable", "src/Ui/Meter.phem:6:\\DateTimeImmutable"]);
    assert_eq!(references_in(&[meter, gauge], meter.0, "format("), ["src/Ui/Meter.phem:7:format"]);
}

#[test]
fn the_rename_of_a_built_in_function_stops() {
    let page = ("src/Ui/HomePage.phem", "<?phem\nnamespace App\\Ui;\n\nfunction HomePage()\n{\n    $n = mb_strlen('a');\n}\n");
    let error = renamed_in(&[page], page.0, "mb_strlen", "size").expect_err("mb_strlen");
    assert_eq!(error, "`mb_strlen` is in PHP: the rename changes only the declarations of the `.phem` files of the project");
}

#[test]
fn completes_the_members_of_a_class_of_the_other_extensions() {
    let r = run(&format!("{PAGE}function HomePage(object $entity)\n{{\n    $class = new \\ReflectionClass($entity);\n    $class->getShort|\n}}\n"));
    assert_eq!(r.get("getShortName").detail, "(): string");
    assert!(r.get("getShortName").documentation.as_deref().unwrap().ends_with("PHP built-in (`Reflection`)"));

    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $doc = new \\DOMDocument();\n    $doc->|\n}}\n"));

    for label in ["loadHTML", "createElement", "getElementById", "saveXML"] {
        assert!(r.find(label).is_some(), "{label}");
    }
}

#[test]
fn signature_help_of_a_constructor_of_the_other_extensions() {
    assert_eq!(
        sig("<p />", "    $pdo = new \\PDO(|);\n").as_deref(),
        Some("PDO([string $dsn], ?string $username = null, ?string $password = null, ?array $options = null)"),
    );
}

#[test]
fn completes_the_functions_and_the_constants_of_the_other_extensions() {
    let r = run(&format!("{PAGE}function HomePage(string $s)\n{{\n    $hash = sodium_crypto_generic|\n}}\n"));
    assert_eq!(r.get("sodium_crypto_generichash").detail, "sodium_crypto_generichash(string $message, string $key = '', int $length = 32): string");
    assert!(r.get("sodium_crypto_generichash").documentation.as_deref().unwrap().ends_with("PHP built-in (`sodium`)"));

    let r = run(&format!("{PAGE}function HomePage()\n{{\n    $url = CURLOPT_UR|\n}}\n"));
    assert_eq!(r.get("CURLOPT_URL").kind, ItemKind::Constant);
}

#[test]
fn the_hover_of_a_class_of_the_other_extensions() {
    let r = at_page(&def_fn("<p />", "    $doc = new \\Dom\\HTML‸Document();\n"));
    assert!(r.location.is_none());
    assert!(hover(&r).starts_with("```php\nclass Dom\\HTMLDocument extends \\Dom\\Document"), "{}", hover(&r));
    assert!(hover(&r).ends_with("PHP built-in (`dom`)"), "{}", hover(&r));
}

#[test]
fn the_built_in_classes_come_last_in_a_use_statement() {
    let r = run("<?phem\nnamespace App\\Ui;\n\nuse DateT|\n");
    assert!(r.get("DateTimeImmutable").sort_text.starts_with('3'), "{}", r.get("DateTimeImmutable").sort_text);
    assert!(r.get("App").sort_text.starts_with('0'), "a namespace of the project comes first");
}

#[test]
fn the_built_in_namespaces_come_last_in_a_use_statement() {
    let r = run("<?phem\nnamespace App\\Ui;\n\nuse D|\n");
    assert!(r.get("Dom").sort_text.starts_with('3'), "{}", r.get("Dom").sort_text);
    assert!(r.get("App").sort_text.starts_with('0'), "a namespace of the project comes first");
}

#[test]
fn signature_help_of_an_overloaded_built_in_function_takes_the_overload_of_the_arguments() {
    // The overload with the fewest parameters that takes the argument at the cursor.
    assert_eq!(
        sig("<p />", "    session_set_save_handler($handler, |);\n").as_deref(),
        Some("session_set_save_handler(\\SessionHandlerInterface $sessionhandler, [bool $register_shutdown = true]): bool"),
    );
    assert_eq!(
        sig("<p />", "    session_set_save_handler($open, $close, |);\n").as_deref(),
        Some("session_set_save_handler(callable $open, callable $close, [callable $read], callable $write, callable $destroy, callable $gc, ?callable $create_sid = null, ?callable $validate_sid = null, ?callable $update_timestamp = null): bool"),
    );
    assert_eq!(sig("<p />", "    $s = strtr($s, |);\n").as_deref(), Some("strtr(string $str, [array $replace_pairs]): string"));
    assert_eq!(sig("<p />", "    $s = strtr($s, 'a', |);\n").as_deref(), Some("strtr(string $string, string $from, [string $to]): string"));
}

#[test]
fn signature_help_of_an_overloaded_built_in_function_has_each_overload() {
    let (text, offset) = cursor(&def_fn("<p />", "    $s = strtr($s, |);\n"));
    let project = Project::load(root());
    let index = Index::new(&project, Source::new(root().join("src/Ui/HomePage.phem"), text));
    let s = crate::signature::signature_at(&index, offset).expect("no signature");
    let labels: Vec<&str> = s.overloads.iter().map(|o| o.callable.label.as_str()).collect();
    assert_eq!(labels, ["strtr(string $string, string $from, string $to): string", "strtr(string $str, array $replace_pairs): string"]);
    assert_eq!(s.active, 1);
    assert_eq!(s.overloads[0].active, Some(1));
}

#[test]
fn the_hover_of_an_overloaded_built_in_function_has_each_overload() {
    let r = at_page(&def_fn("<p />", "    $s = str‸tr($s, []);\n"));
    assert!(
        hover(&r).starts_with("```php\nfunction strtr(string $string, string $from, string $to): string\nfunction strtr(string $str, array $replace_pairs): string\n```"),
        "{}",
        hover(&r),
    );
    assert!(hover(&r).ends_with("PHP built-in (`standard`)"), "{}", hover(&r));
}

// --- Twig code in a quoted attribute value ---------------------------------------------------

const LABEL: (&str, &str) = (
    "src/Ui/Label.phem",
    r#"<?phem
namespace App\Ui;

use Phem\Attribute\{Component, Prop};
use Phem\Node;

#[Component]
final class Label
{
    #[Prop] public string $label = '';

    public function render(): Node
    {
        return <span title="Badge {{ label|upper }}">{{ label }}</span>;
    }
}
"#,
);

#[test]
fn the_signature_references_and_tokens_of_a_quoted_attribute_value() {
    assert_eq!(sig("<a href=\"/en{{ path('app_home', |) }}\">x</a>", "").as_deref(), Some("path(name, [parameters = []], relative = false)"));

    // `{{ label|upper }}` in the value and `{{ label }}` in the text.
    assert_eq!(references_in(&[LABEL], LABEL.0, "label = ''"), ["src/Ui/Label.phem:14:label", "src/Ui/Label.phem:14:label"]);
    assert_eq!(tokens_in(&[LABEL], LABEL.0), ["14:label Property", "14:upper Function", "14:label Property"]);
}
