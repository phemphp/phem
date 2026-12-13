<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem\Tests\Fixtures\PathPages;

use Phem\Attribute\Cache as PhemCache;
use Phem\Attribute\Component;
use Phem\Attribute\Page;
use Phem\Attribute\Path;
use Phem\Attribute\Prop;
use Phem\Attribute\State;
use Phem\Tests\Fixtures\Scientist;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

// Pages for the tests of the #[Path] route values (plain PHP, not compiled by phemc).

#[Component]
#[Route('/known/{id}', defaults: ['id' => 1])]
final class Known
{
    #[Path] public int $id;
    #[Prop] public string $label = 'x';
}

#[Component]
#[Route('/unknown/{slug}')]
final class UnknownValue
{
    #[Path] public int $id = 0;
}

#[Component]
#[Route('/default', defaults: ['mode' => 'dark'])]
final class UnknownDefault
{
}

// #[Page] routes, with a controller attribute of Symfony.
#[Component]
#[Page('/paged', name: 'paged')]
#[Page(['en' => '/en/paged', 'es' => '/es/paged'], name: 'paged_i18n')]
#[Cache(maxage: 30)]
final class Paged
{
}

// A function page, with a controller attribute of Symfony.
#[Page('/function')]
#[Page('/function-too', name: 'function_too')]
#[Cache(maxage: 60)]
function FunctionPage(): void
{
}

// Pages with the #[Cache] of Symfony for a shared cache: Phem refuses them, because a shared cache
// keeps the state of one visitor and serves it to the next one.
#[Component]
#[Page('/shared-public')]
#[Cache(maxage: 30, public: true)]
final class SharedPublic
{
}

#[Component]
#[Page('/shared-smaxage')]
#[Cache(smaxage: 30)]
final class SharedMaxAge
{
}

#[Page('/shared-function')]
#[Cache(public: true)]
function SharedFunction(): void
{
}

#[Component]
#[Page('/shared-target')]
#[Cache(maxage: 30, target: 'CDN')]
final class SharedTarget
{
}

// The private directives of the #[Cache] of Symfony stay allowed.
#[Component]
#[Page('/private-cache')]
#[Cache(maxage: 30, public: false, vary: ['Accept'], etag: "'v1'")]
final class PrivateCache
{
}

// `noStore: true` supersedes `public: true`: no cache keeps the response.
#[Component]
#[Page('/no-store-cache')]
#[Cache(public: true, noStore: true)]
final class NoStoreCache
{
}

// The #[Cache] of Phem sets the whole Cache-Control header: the #[Cache] of Symfony next to it is
// refused, even with private directives only.
#[Component]
#[Page('/mixed-cache')]
#[PhemCache(maxAge: 30)]
#[Cache(maxage: 60)]
final class MixedCache
{
}

// A route value needs a parameter with its name.
#[Page('/function/{slug}')]
function FunctionValue(): void
{
}

#[Page('/function-default', defaults: ['mode' => 'dark', '_format' => 'html'])]
function FunctionDefault(): void
{
}

// A function page with route values: they go to the parameters with their names.
#[Page('/function-items/{id}')]
function FunctionItem(int $id, Request $request): void
{
}

#[Page('/function-scientists/{name:scientist}')]
function FunctionMapped(Scientist $scientist): void
{
}

#[Page('/function-scalar/{name:id}')]
function FunctionMappedToScalar(int $id): void
{
}

#[Component]
#[Route('/typed/{id}/{price}/{draft}/{slug}')]
final class Typed
{
    #[Path] public int $id = 0;
    #[Path] public float $price = 0.0;
    #[Path] public bool $draft = false;
    #[Path] public string $slug = '';
    #[Prop] public string $label = 'x';
}

#[Component]
#[Route('/without/{id}')]
final class WithoutPath
{
    #[Prop] public int $id = 0;
}

#[Component]
#[Route('/state/{id}')]
final class StatePath
{
    #[Path, State] public int $id = 0;
}

#[Component]
#[Route('/scientists/{id:scientist}')]
final class EntityPath
{
    #[Path] public Scientist $scientist;
}

#[Component]
#[Route('/maybe/{scientist}')]
final class NullableEntity
{
    #[Path] public ?Scientist $scientist = null;
}

#[Component]
#[Route('/missing/{id:scientist}')]
final class MappedToNothing
{
    #[Path] public int $id = 0;
}

#[Component]
#[Route('/builtin/{slug:id}')]
final class MappedToBuiltin
{
    #[Path] public int $id = 0;
}

#[Component]
#[Route('/object/{at}')]
final class ObjectPath
{
    #[Path] public \DateTimeImmutable $at;
}

enum Sort: string
{
    case Name = 'name';
    case Date = 'date';
}

// A default value makes a route value optional, as for a controller parameter.
#[Component]
#[Page('/blog/{page}', name: 'blog')]
#[Page('/archive/{page}', name: 'archive', defaults: ['page' => 5])]
final class OptionalPage
{
    #[Path] public int $page = 1;
}

#[Page('/function-tags/{sort}/{limit<\d+>}')]
function FunctionOptional(Sort $sort = Sort::Name, int $limit = 10, \DateTimeImmutable $at = new \DateTimeImmutable('2026-01-01')): void
{
}

#[Component]
#[Page('/optional-scientists/{id:scientist}')]
final class OptionalEntity
{
    #[Path] public ?Scientist $scientist = null;
}

#[Component]
#[Page('/requirement/{id}', requirements: ['\d+'])]
final class RequirementWithoutKey
{
    #[Path] public int $id;
}

// Only the last route values of a path can be optional.
#[Component]
#[Page('/notes/{id}/edit', name: 'note_edit')]
#[Page('/notes/{id}/{tab}', name: 'note_tab')]
final class NotTrailing
{
    #[Path] public int $id = 0;
    #[Path] public string $tab = 'main';
}

// `{section}` is optional in the `en` path only, so it is required, and `{book}` before it too.
#[Page(['en' => '/books/{book}/{section}', 'es' => '/libros/{section}/todo'], name: 'book')]
function NotTrailingInAllPaths(int $book = 1, string $section = 'intro'): void
{
}

#[Component]
#[Page('/untyped/{page}')]
final class UntypedPath
{
    /** @var mixed an untyped property, for the test */
    #[Path] public $page;
}

// A page with no path: its routes are in the route files of the application.
#[Component]
#[Page]
final class RoutedInConfig
{
    #[Path] public int $id;
}

// An empty list of paths has no route: the alias goes to the next route.
#[Component]
#[Page([])]
#[Page('/empty-paths', name: 'empty_paths')]
final class EmptyPaths
{
}
