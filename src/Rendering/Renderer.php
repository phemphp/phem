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

namespace Phem\Rendering;

use Phem\Binding\PropError;
use Phem\Event;
use Phem\Feed;
use Phem\Handler\HandlerFingerprint;
use Phem\Handler\HandlerInvoker;
use Phem\Html;
use Phem\Manifest\ComponentDefinition;
use Phem\Manifest\Manifest;
use Phem\Metadata\ComponentMetadata;
use Phem\Node;
use Phem\Reply;
use Phem\Root;
use Phem\Slot;
use Phem\State\StateObjects;
use Phem\Stream\BroadcastKeys;
use Phem\Twig\LoopSnapshot;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Error\Error as TwigError;
use Twig\Template;

/**
 * Renders component trees. The Renderer keeps the fibers: their ids, their props and slots, and
 * the HTML of each pass.
 */
final class Renderer implements ResetInterface
{
    private ?Tree $tree = null;
    private ?RenderScope $scope = null;
    /**
     * The owner of the components that render now (see Fiber::$owner). Null in the template of
     * the page.
     */
    private ?Fiber $owner = null;
    /**
     * The depth of the markup that renders now: two more in each component, and one more in the
     * content of a slot (see head()).
     */
    private int $depth = 0;
    /**
     * The render pass now: each render(), rerender() and detached() starts one (see Phem\Slot).
     */
    private int $pass = 0;
    /**
     * The number of the passes so far: each pass has its own number.
     */
    private int $passes = 0;
    /**
     * The depth of the feed items that render now (see enterFeedItem()).
     */
    private int $feedItems = 0;
    /**
     * The search of the first pass of an event for its handler, or null in the other passes.
     */
    private ?HandlerSearch $search = null;
    /**
     * The keyed elements that the markups render now (see openKey()).
     */
    private readonly KeyScopes $keys;

    /**
     * @param iterable<ComponentRenderer> $renderers
     */
    public function __construct(
        private readonly Manifest $manifest,
        private readonly MarkupResolver $markup,
        private readonly iterable $renderers,
        private readonly HandlerInvoker $handlers = new HandlerInvoker(),
        private readonly HandlerFingerprint $fingerprints = new HandlerFingerprint(),
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly ?RenderProfiler $profiler = null,
        private readonly ContextResolver $contexts = new ContextResolver(),
        private readonly BroadcastKeys $broadcasts = new BroadcastKeys(),
        private readonly RootElement $rootElement = new RootElement(),
        private readonly FieldErrors $fieldErrors = new FieldErrors(),
        private readonly ?PersistentLayout $persistent = null,
        private readonly LoopSnapshot $loops = new LoopSnapshot(),
    ) {
        $this->keys = new KeyScopes();
    }

    /**
     * Renders the page of a tree. Call it again for a second pass with the new state.
     *
     * @param RenderScope|null $scope the fibers that render, or null for all of them
     */
    public function render(Tree $tree, ?RenderScope $scope = null): string
    {
        $tree->begin();
        $this->pass = ++$this->passes;

        $html = $this->within($tree, fn (): string => $this->renderComponent($tree, $tree->page, $tree->props, null, null, []), $scope);

        // A scoped pass of an event renders only some fibers: the browser keeps its <head>.
        if (null !== $scope) {
            return $html;
        }

        return $tree->head->fill($html, null !== $tree->rootFiber && '' !== $tree->page ? $tree->page : null);
    }

    /**
     * The first pass of an event with one handler: a scoped pass that ends when it finds the handler
     * (see HandlerSearch).
     */
    public function find(string $handler, Tree $tree, RenderScope $scope): void
    {
        $previous = [$this->search, $this->feedItems];
        $this->search = new HandlerSearch($handler, $tree->shape);

        try {
            $this->render($tree, $scope);
        } catch (\Throwable $e) {
            if (!FirstPassEnd::in($e)) {
                throw $e;
            }
        } finally {
            [$this->search, $this->feedItems] = $previous;
        }
    }

    /**
     * A new pass that renders only some fibers of the last pass, with their subtrees (see
     * UpdateScope).
     *
     * @param list<Fiber> $fibers fibers of the last pass, with no fiber in the subtree of another
     */
    public function rerender(Tree $tree, array $fibers, RenderScope $scope): void
    {
        $tree->begin();
        $this->pass = ++$this->passes;

        $this->within($tree, function () use ($tree, $fibers): void {
            foreach ($fibers as $fiber) {
                $fiber->refreshed = $tree->refreshes($fiber);
                $this->renderFiber($tree, $fiber, $this->manifest->component($fiber->fqcn) ?? throw new PropError(\sprintf('Unknown component "%s".', $fiber->fqcn)));
            }
        }, $scope);
    }

    /**
     * Renders a fiber of the last pass again, in the same pass, with what its parent gave it: a
     * `<Suspense>` boundary of the stream of the page (see SuspenseStream).
     */
    public function resume(Tree $tree, Fiber $fiber): void
    {
        $definition = $this->manifest->component($fiber->fqcn) ?? throw new PropError(\sprintf('Unknown component "%s".', $fiber->fqcn));

        // Its handlers of this pass get their ids again.
        $tree->forget($fiber);

        $this->within($tree, fn () => $this->renderFiber($tree, $fiber, $definition));
    }

    /**
     * Runs an event handler of the last pass (see Tree::handler()) through the handler middleware.
     *
     * @return mixed the result of the handler (for example a Phem\RedirectTo)
     */
    public function dispatch(Tree $tree, \Closure $handler, Event $event, Reply $reply, ?Request $request = null): mixed
    {
        return $this->within($tree, fn (): mixed => $this->handlers->invoke($handler, $event, $reply, $request));
    }

    /**
     * Renders markup outside the page, for a push (see Phem\Stream\Streams): a component in it
     * renders with no fiber id. An event handler, a `phem:bind`, a `phem:loading` and a
     * `<Suspense>` throw: they need a fiber of the page.
     *
     * @param string|null $idScope the scope of the stable ids of a push that changes its target in
     *                             place, so that the next push of the target gets the same ids (see
     *                             StableIds), or null for a random scope
     * @param string|null $streams the id of the component whose handler streams the markup: it gets
     *                             the `phem:stream` elements of the markup, or null for a push
     */
    public function detached(Node $markup, ?string $idScope = null, ?string $streams = null): string
    {
        // A push goes into a page that other pushes changed: a random scope keeps its stable ids
        // apart. The markup of a push gets no events, so its ids do not need to stay the same.
        $tree = new Tree(detached: true, idScope: $idScope ?? bin2hex(random_bytes(6)), streams: $streams);
        $tree->begin();

        // Its own pass, inside the pass of the page (a push in mount()): the slots of the page
        // render one time in the pass of the page.
        $pass = $this->pass;
        $this->pass = ++$this->passes;

        try {
            $html = $this->within($tree, fn (): string => $this->markup->html($markup, $this->pass(...)));
        } finally {
            $this->pass = $pass;
        }

        // Markup that rendered in the page before (a slot) has the fibers and the handlers of
        // this page. Only the names of the attributes count: a text or a value of the user can
        // have the same words.
        if (self::hasPageMarker($html)) {
            $this->notDetached('a component or a handler of this page (markup that rendered in the page before, such as a slot)', true);
        }

        return $html;
    }

    /**
     * The render pass now (see Phem\Slot).
     */
    public function pass(): int
    {
        return $this->pass;
    }

    public function reset(): void
    {
        $this->tree = null;
        $this->owner = null;
        $this->feedItems = 0;
        $this->keys->reset();
    }

    // --- Called by the compiled templates (through the Twig runtime) ---------------------

    /**
     * An element with a `key` starts (`{% do phem_key_scope(key, site) %}`): a component in it,
     * with no key of its own, gets the site and the key in its fiber id (see KeyScopes).
     */
    public function openKey(mixed $key, string $site): void
    {
        $this->keys->open($this->tree?->top(), $site, $key);
    }

    /**
     * The element of the last openKey() ends (`{% do phem_key_scope_end() %}`).
     */
    public function closeKey(): void
    {
        $this->keys->close();
    }

    /**
     * Renders the markup of a keyed template component in a key scope: the components of its
     * markup and of its slots belong to its key (see KeyScopes).
     *
     * @param \Closure(): string $render
     */
    public function keyed(mixed $key, string $site, \Closure $render): string
    {
        $depth = $this->keys->depth();
        $this->openKey($key, $site);

        try {
            return $render();
        } finally {
            $this->keys->restore($depth);
        }
    }

    /**
     * Renders a function or class component (`{% phem_component %}`).
     *
     * @param array<string, mixed> $props
     * @param array<string, mixed> $caller the Twig context of the caller (for slots)
     */
    public function component(string $fqcn, array $props, mixed $key, ?Template $slots, array $caller): string
    {
        if (null === $this->tree) {
            // A component in a Twig template outside a page: a static render in its own tree. It
            // gets no events, so a random scope keeps its stable ids apart from the ones of the
            // other trees of the document, also of a fragment that renders in another request.
            $tree = new Tree(idScope: bin2hex(random_bytes(6)));
            $tree->begin();

            return $this->within($tree, fn (): string => $this->renderComponent($tree, $fqcn, $props, $key, $slots, $caller));
        }

        return $this->renderComponent($this->tree, $fqcn, $props, $key, $slots, $caller);
    }

    /**
     * The template of a `<Head>` (`{% apply phem_head %}`, see HeadTags), with the depth of the
     * markup that renders it. The content of a slot is one deeper than the component that prints
     * it, and a component in this content is two deeper. So the page, which gives the content of
     * its document and its layouts, wins over them, and a component in this content wins over
     * the page.
     */
    public function head(string $html): string
    {
        return HeadTags::template($this->depth, $html);
    }

    /**
     * Renders the markup of a template component (a component with no fiber), two deeper.
     *
     * @param \Closure(): string $render
     */
    public function template(\Closure $render): string
    {
        return $this->deeper(2, $render);
    }

    /**
     * Renders the content of a slot of a template component, one deeper.
     *
     * @param \Closure(): string $render
     */
    public function slot(\Closure $render): string
    {
        return $this->deeper(1, $render);
    }

    /**
     * The placeholder of `{{ head() }}` in the current tree, or '' outside a page.
     */
    public function headToken(): string
    {
        return $this->tree?->head->token() ?? '';
    }

    /**
     * Registers an event handler of the current fiber (see Tree::addHandler()). Null outside a
     * page.
     */
    public function addHandler(\Closure $handler, bool $callable = true): ?string
    {
        $this->notDetached('an event handler');

        if (null === $this->tree) {
            return null;
        }

        $id = $this->tree->addHandler($handler, $this->fingerprints->of($handler), $callable, $this->owner);
        if ($callable) {
            $this->search?->registered($id, $handler, $this->tree);
        }

        return $id;
    }

    /**
     * Registers a bound #[State] property of a component (`phem:bind={{ query }}`), or a path in
     * it, and returns its key (see Tree::addBind()). The owner is the component of the markup.
     * Null outside a page.
     *
     * @param string|list<mixed> $target the property, or the property and the keys of a path
     *
     * @throws \LogicException when the property is not a #[State] property of the component, or
     *                         when its value has no key of the path
     */
    public function addBind(string|array $target, ?object $owner = null): ?string
    {
        $this->notDetached('a "phem:bind"');

        [$property, $path] = self::split($target, 'phem:bind');
        $tree = $this->tree;
        $fiber = null !== $owner ? $tree?->fiberOf($owner) : $tree?->top();

        if (null === $tree || null === $fiber) {
            return null;
        }

        $instance = $fiber->instance;
        if (null === $instance || [] === array_filter($this->metadata->stateProperties($instance::class), static fn (\ReflectionProperty $p): bool => $p->getName() === $property)) {
            throw new \LogicException(\sprintf('"phem:bind" binds a #[State] property of the class component, but "%s" has no #[State] property "%s".', $fiber->fqcn, $property));
        }

        $keys = [];
        $reflection = new \ReflectionProperty($instance, $property);
        $value = [] !== $path ? $reflection->getValue($instance) : null;
        // Only a property of a class keeps objects (see Phem\State\StateObjects).
        $objects = null !== StateObjects::classOf($reflection->getType());
        foreach ($path as $segment) {
            // A property of an object: BoundValues sets only a property that can be written.
            if (\is_object($value)) {
                if ($value instanceof \UnitEnum) {
                    throw new \LogicException(\sprintf('"phem:bind" binds a path in the #[State] property "%s::$%s", but the value at "%s" is the enum %s. Bind the enum itself: `phem:bind={{ %s }}`.', $fiber->fqcn, $property, implode('.', [$property, ...$keys]), $value::class, implode('.', [$property, ...$keys])));
                }

                if (!$objects) {
                    throw new \LogicException(\sprintf('"phem:bind" binds a path in the #[State] property "%s::$%s", but the value at "%s" is a %s object. A path goes into an object only in a property whose type is a class: keep the object in a draft class.', $fiber->fqcn, $property, implode('.', [$property, ...$keys]), $value::class));
                }

                if (!\is_string($segment) || !property_exists($value, $segment)) {
                    throw new \LogicException(\sprintf('"phem:bind" binds a value of the #[State] property "%s::$%s", but its %s object has no property "%s".', $fiber->fqcn, $property, $value::class, \is_scalar($segment) ? $segment : get_debug_type($segment)));
                }

                $keys[] = $segment;
                $nested = new \ReflectionProperty($value, $segment);
                $value = $nested->isInitialized($value) ? $nested->getValue($value) : null;

                continue;
            }

            if (\is_string($segment) || \is_int($segment)) {
                // As PHP keys: "3" is 3.
                $segment = array_key_first([$segment => true]);
            }

            if (!\is_array($value) || (!\is_int($segment) && !\is_string($segment)) || !\array_key_exists($segment, $value)) {
                throw new \LogicException(\sprintf('"phem:bind" binds a value of the #[State] property "%s::$%s", but it has no key %s. Give the property all the keys of its bound fields.', $fiber->fqcn, $property, implode('', array_map(static fn (mixed $k): string => '['.(\is_int($k) || \is_string($k) ? json_encode($k, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) : get_debug_type($k)).']', [...$keys, $segment]))));
            }

            $keys[] = $segment;
            $value = $value[$segment];
        }

        return $tree->addBind($property, $fiber, $keys);
    }

    /**
     * The validation error of a bound #[State] property of a component, or of a path in it
     * (`phem:error={{ email }}`), or null (see FieldErrors).
     *
     * @param string|list<mixed> $target the property, or the property and the keys of a path
     */
    public function fieldError(string|array $target, ?object $owner = null): ?FieldError
    {
        $this->notDetached('a "phem:error"');

        if (null === $owner) {
            return null;
        }

        [$property, $path] = self::split($target, 'phem:error');
        $fiber = $this->tree?->fiberOf($owner);

        return $this->fieldErrors->of($owner, $fiber->id ?? 'x', $property, $path);
    }

    /**
     * Renders markup in the current fiber, for a boundary (see Phem\Suspense). When the render
     * throws, the fibers that it made are not in the tree, and the exception is the result.
     */
    public function catching(Html $markup): string|\Throwable
    {
        $tree = $this->tree;
        $fiber = $tree?->top();
        $count = \count($fiber->children ?? []);
        $keys = $this->keys->depth();

        try {
            return (string) $markup;
        } catch (\Throwable $e) {
            // The keyed elements that the exception left open: the fallback is not in them.
            $this->keys->restore($keys);

            // A state that does not fit loads the page again, and the pass can end in the boundary:
            // these are not errors of the boundary.
            if (null !== StaleState::in($e) || FirstPassEnd::in($e)) {
                throw $e;
            }

            if (null !== $tree && null !== $fiber) {
                foreach (array_splice($fiber->children, $count) as $child) {
                    $tree->drop($child);
                }
            }

            return $e;
        }
    }

    /**
     * How the current tree loads the `<Suspense>` boundaries that show their fallback.
     */
    public function suspenseLoad(): SuspenseLoad
    {
        return $this->tree->suspense ?? SuspenseLoad::Event;
    }

    /**
     * Puts a `<Suspense>` boundary in the queue of the stream of the page (see Tree::defer()).
     */
    public function defer(Fiber $fiber): void
    {
        $this->tree?->defer($fiber);
    }

    /**
     * The fiber of a component instance in the current tree. Null outside a page.
     */
    public function fiberOf(object $instance): ?Fiber
    {
        return $this->tree?->fiberOf($instance);
    }

    /**
     * The id of the fiber that gets the chunks of a `phem:stream` element that renders now: the
     * component of its markup, not the component around it (a `<Bubble>` prints the children of
     * another component). Null outside a page.
     *
     * @param object|null $component the class component of the markup, or null in a function
     */
    public function streamFiber(?object $component = null): ?string
    {
        if (null === $this->tree) {
            return null;
        }

        // The fibers of a detached tree are not in the page.
        if ($this->tree->detached) {
            return $this->tree->streams;
        }

        $fiber = (null !== $component ? $this->tree->fiberOf($component) : null) ?? $this->owner;

        return $fiber?->id;
    }

    /**
     * Starts the render of a feed element of a component (`phem:feed={{ messages }}`, see
     * Phem\Feed): its id is the fiber id and the name of the feed.
     *
     * @throws \LogicException when the feed is not a feed property of the component, or when it renders outside a page
     */
    public function openFeed(Feed $feed, object $owner): FeedContent
    {
        $this->notDetached('a "phem:feed"');

        $tree = $this->tree;
        $fiber = $tree?->fiberOf($owner);
        if (null === $tree || null === $fiber) {
            throw new \LogicException(\sprintf('The feed "%s" renders outside a page: a feed element is in the markup of a component of a page.', $feed->name));
        }

        if (!property_exists($owner, $feed->name) || $feed !== new \ReflectionProperty($owner, $feed->name)->getValue($owner)) {
            throw new \LogicException(\sprintf('"phem:feed" shows a feed property of the component, but "%s" has no feed "%s" with this value.', $fiber->fqcn, $feed->name));
        }

        $content = new FeedContent($fiber->id.'-'.$feed->name, $feed, $fiber->fqcn, $tree->feedScope($fiber));

        return $fiber->feeds[$content->id] = $content;
    }

    /**
     * An item of a feed renders now, until leaveFeedItem(): a component in it throws.
     */
    public function enterFeedItem(): void
    {
        ++$this->feedItems;
    }

    public function leaveFeedItem(): void
    {
        $this->feedItems = max(0, $this->feedItems - 1);
    }

    /**
     * The scope of a handler for `phem:loading` (see Tree::handlerScope()).
     */
    public function handlerScope(\Closure $handler): ?string
    {
        $this->notDetached('a "phem:loading" or a "phem:progress"');

        return $this->tree?->handlerScope($this->fingerprints->of($handler));
    }

    // -------------------------------------------------------------------------------------

    /**
     * Whether an open tag of the HTML has an attribute of a fiber or a handler of the page.
     */
    private static function hasPageMarker(string $html): bool
    {
        // A quoted value can have a `>` (raw markup): the tag ends at a `>` out of the quotes.
        preg_match_all('/<[a-zA-Z](?:"[^"]*+"|\'[^\']*+\'|[^>"\']++)*+>/', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (1 === preg_match('/\sdata-phem-(?:c|on-[\w-]+|bind|load|loading|progress|feed|item)[\s=>\/]/', RootTag::withoutValues($tag))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The property and the keys of a bound target: `'email'` or `['address', 'city']`.
     *
     * @param string|list<mixed> $target
     *
     * @return array{string, list<mixed>}
     */
    private static function split(string|array $target, string $directive): array
    {
        $path = \is_array($target) ? $target : [$target];
        $property = array_shift($path);

        if (!\is_string($property)) {
            throw new \LogicException(\sprintf('"%s" binds a #[State] property: a path starts with its name.', $directive));
        }

        return [$property, $path];
    }

    private function notDetached(string $what, bool $always = false): void
    {
        if ($always || (null !== $this->tree && $this->tree->detached)) {
            throw new \LogicException(\sprintf('A pushed stream is plain markup, but it has %s: it renders outside the page, so the browser cannot send its events. Push a refresh() of the component instead: each browser renders it again with a normal event.', $what));
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $callback
     *
     * @return T
     */
    private function within(Tree $tree, \Closure $callback, ?RenderScope $scope = null): mixed
    {
        $previous = [$this->tree, $this->scope, $this->owner, $this->depth];
        $this->tree = $tree;
        $this->scope = $scope;
        $this->owner = null;
        $this->depth = 0;

        try {
            return $callback();
        } catch (TwigError $e) {
            // An HTTP exception of a child component gives its status, as the one of the page.
            throw WrappedHttpException::in($e) ?? $e;
        } finally {
            [$this->tree, $this->scope, $this->owner, $this->depth] = $previous;
        }
    }

    /**
     * @param array<string, mixed> $props
     * @param array<string, mixed> $caller
     */
    private function renderComponent(Tree $tree, string $fqcn, array $props, mixed $key, ?Template $slots, array $caller): string
    {
        $def = $this->manifest->component($fqcn) ?? throw new PropError(\sprintf('Unknown component "%s".', $fqcn));
        $root = Root::class === $def->fqcn;

        if ($this->feedItems > 0) {
            throw new \LogicException(\sprintf('An item of a feed renders the component "%s". The items of a feed are not in the state of the page, so a component in an item cannot keep its state or get its events: use a template component (a function that only returns markup), or move the component out of the item.', $fqcn));
        }

        if ($root && '' === $tree->page) {
            throw new \LogicException('A <Root> is the root element of a page: render it in the document of a page, not in a Twig template.');
        }

        if ($root && null !== $tree->rootFiber) {
            throw new \LogicException(\sprintf('The page "%s" renders more than one <Root>: render one, in the document of the page.', $tree->page));
        }

        $parent = $tree->top();
        $scope = null !== $parent ? $this->keys->of($parent) : '';
        $index = match (true) {
            null !== $key => '@'.$key,
            // In a keyed element: the index counts in the item, so the fiber stays with its item.
            // `%` keeps it apart from a key of the component (`@`).
            null !== $parent && '' !== $scope => '%'.$scope.'#'.$parent->nextIndex($fqcn.'%'.$scope),
            null !== $parent => '#'.$parent->nextIndex($fqcn),
            default => '#'.$tree->nextRootIndex(),
        };
        $path = ($parent->path ?? '').'/'.$fqcn.$index;
        $id = Fiber::idOf($path);

        // A new persistent fiber of a visit starts from the state that the browser sent.
        $keyString = null !== $key ? (string) $key : null;
        $fiber = $tree->fiber($id, function (?array $restored) use ($tree, $id, $path, $fqcn, $keyString): Fiber {
            $persisted = null === $restored ? $this->persistent?->restored($tree, $fqcn, $keyString) : null;

            return new Fiber($id, $path, $fqcn, $restored ?? $persisted, $tree->query, $tree->idScope, $keyString, null !== $persisted);
        });

        // What the parent gave the fiber in the pass before, if the fiber got to that pass.
        $previous = $fiber->pass > 0 && $fiber->pass === $tree->pass - 1 ? $fiber->inputs() : null;
        $fiber->parent = $parent;
        $fiber->owner = $this->owner;
        $fiber->depth = $this->depth + 2;
        $fiber->props = $props;
        $fiber->slots = $slots;
        // A later render of the fiber alone gets the `loop` of now.
        $fiber->caller = $this->loops->of($caller);

        if (null !== $parent) {
            $parent->children[] = $fiber;
        }

        $fiber->refreshed = $tree->refreshes($fiber);

        // The browser cannot keep an element that it does not have (see TreeShape::withMissing()).
        if (null !== $this->scope && !$this->scope->renders($fiber, $previous) && !$tree->shape->isMissing($fiber->id)) {
            $fiber->keep($tree->pass);

            if ($root) {
                $this->holdRoot($tree, $fiber);
            } elseif ($tree->shape->has($fiber->id) && null === $tree->shape->hashOf($fiber->id)) {
                // Around the root element in the last render (see TreeShape): so are its ancestors.
                for ($p = $fiber; null !== $p; $p = $p->parent) {
                    $p->holdsRoot = true;
                }
            }

            return $root ? $this->rootElement->render($props, $tree->rootToken(), $fiber->wrapped()) : $fiber->output();
        }

        // This render uses the live `loop`: in Twig 4, `loop.changed()` compares with the last item.
        [$kept, $fiber->caller] = [$fiber->caller, $caller];

        try {
            $this->renderFiber($tree, $fiber, $def);
        } finally {
            $fiber->caller = $kept;
        }

        if ($tree->detached) {
            return $fiber->html;
        }

        return $root ? $this->rootElement->render($props, $tree->rootToken(), $fiber->wrapped()) : $fiber->output();
    }

    /**
     * Renders a fiber with the props, slots and caller that it has, and keeps its HTML.
     */
    private function renderFiber(Tree $tree, Fiber $fiber, ComponentDefinition $def): void
    {
        if (null === $this->profiler) {
            $this->renderFiberNow($tree, $fiber, $def);

            return;
        }

        $this->profiler->profile($tree, $fiber, fn () => $this->renderFiberNow($tree, $fiber, $def));
    }

    private function renderFiberNow(Tree $tree, Fiber $fiber, ComponentDefinition $def): void
    {
        $root = Root::class === $def->fqcn;
        $renderer = $root ? null : $this->renderer($def);
        $fiber->begin($tree->pass);
        if ($root) {
            $this->holdRoot($tree, $fiber);
        }

        // The depth of the fiber: a new pass of an event can start at it.
        $tree->push($fiber);
        [$owner, $depth, $keys] = [$this->owner, $this->depth, $this->keys->depth()];
        [$this->owner, $this->depth] = [$fiber, $fiber->depth];
        try {
            $slots = $this->slots($fiber);
            $out = null !== $renderer ? $renderer->render($fiber, $slots) : ($slots['children'] ?? null);
            // After the render: the props of a class component are set.
            $fiber->broadcast = $tree->detached ? [] : $this->broadcasts->ofFiber($fiber);
            // The markup is not rendered yet: the children read the contexts of this pass.
            $this->contexts->provide($fiber);
            $html = $this->markup->html($out, $this->pass(...));
        } finally {
            [$this->owner, $this->depth] = [$owner, $depth];
            // A markup that threw (an error boundary renders on) leaves its scopes open.
            $this->keys->restore($keys);
            $tree->pop();
        }

        $own = OwnHtml::of($html, $fiber->children);
        // The state of a persistent fiber (see PersistentLayout) and the broadcast keys are in the
        // hash of its own HTML: they are attributes of its element.
        $fiber->ownHtml[$tree->pass] = $own.($this->persistent?->mark($tree, $fiber) ?? '').$fiber->broadcastAttribute();

        if (null !== $fiber->instance) {
            $this->checkFeeds($fiber, $fiber->instance);
        }

        // The items of a feed are not in the own HTML: its hash does not change with them. The
        // browser gets them in the HTML only when it has no feed element yet (see FeedContent).
        foreach ($fiber->feeds as $content) {
            $content->inline = !$tree->shape->has($fiber->id);
            $html = $content->fill($html);
        }

        // The root element is in the own HTML: the scan does not read the HTML of the children
        // again for each ancestor, so a deep tree takes a linear time.
        $fiber->rendered($html, $own);
        $this->search?->rendered($fiber);
    }

    /**
     * Each feed of a component renders its element in each render (see Phem\Feed).
     *
     * @throws \LogicException when a feed of the component has no element in this render
     */
    private function checkFeeds(Fiber $fiber, object $component): void
    {
        $rendered = array_map(static fn (FeedContent $c): string => $c->feed->name, $fiber->feeds);
        foreach ($this->metadata->feedProperties($component::class) as $property) {
            if (!\in_array($property->getName(), $rendered, true)) {
                throw new \LogicException(\sprintf('The component "%s" renders no element for its feed "%s". A feed element renders in each render of its component: the browser keeps the items, so a feed element that shows later has no items. Hide it with CSS or the `hidden` attribute, not with `{%% if %%}`.', $fiber->fqcn, $property->getName()));
            }
        }
    }

    /**
     * The page and the document around the root element have no fiber id.
     */
    private function holdRoot(Tree $tree, Fiber $fiber): void
    {
        $tree->rootFiber = $fiber;
        for ($p = $fiber->parent; null !== $p; $p = $p->parent) {
            $p->holdsRoot = true;
        }
    }

    private function renderer(ComponentDefinition $definition): ComponentRenderer
    {
        foreach ($this->renderers as $renderer) {
            if ($renderer->supports($definition)) {
                return $renderer;
            }
        }

        throw new \LogicException(\sprintf('No component renderer renders the %s component "%s".', $definition->kind->value, $definition->fqcn));
    }

    /**
     * The slots that the caller gives: each block of its embedded template. The components in a
     * slot belong to the owner of the fiber, not to the fiber (see Fiber::$owner).
     *
     * @return array<string, Html>
     */
    private function slots(Fiber $fiber): array
    {
        $template = $fiber->slots;
        if (null === $template) {
            return [];
        }

        $caller = $fiber->caller;
        $owner = $fiber->owner;
        $out = [];

        foreach ($template->getBlockNames([]) as $name) {
            $out[$name] = new Slot(fn (): string => $this->owned($owner, static fn (): string => $template->renderBlock($name, ['_phem_caller' => $caller])), $this->pass(...));
        }

        return $out;
    }

    /**
     * @param \Closure(): string $render
     */
    private function owned(?Fiber $owner, \Closure $render): string
    {
        $previous = $this->owner;
        $this->owner = $owner;

        try {
            return $this->deeper(1, $render);
        } finally {
            $this->owner = $previous;
        }
    }

    /**
     * @param \Closure(): string $render
     */
    private function deeper(int $levels, \Closure $render): string
    {
        $depth = $this->depth;
        $this->depth += $levels;

        try {
            return $render();
        } finally {
            $this->depth = $depth;
        }
    }
}
