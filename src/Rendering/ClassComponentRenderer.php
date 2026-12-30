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

use Phem\Argument\CallableArguments;
use Phem\Attribute\Page;
use Phem\Binding\PropBinder;
use Phem\Html;
use Phem\Manifest\ComponentDefinition;
use Phem\Manifest\ComponentKind;
use Phem\Metadata\ComponentMetadata;
use Phem\RedirectTo;
use Phem\State\StateAccessor;
use Phem\State\UrlQuery;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;

/**
 * Renders a class component. The first time a fiber renders in a request, the factory makes its
 * instance. Each render writes the props, the contexts and the stable ids again and calls
 * `render()`.
 */
final class ClassComponentRenderer implements ComponentRenderer
{
    public function __construct(
        private readonly ComponentFactory $factory,
        private readonly PropBinder $props = new PropBinder(),
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly UrlQuery $url = new UrlQuery(),
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly ContextResolver $contexts = new ContextResolver(),
        private readonly FeedBinder $feeds = new FeedBinder(),
        private readonly StableIds $ids = new StableIds(),
        private readonly CallableArguments $arguments = new CallableArguments(),
        private readonly ?RequestStack $requests = null,
    ) {
    }

    public function supports(ComponentDefinition $definition): bool
    {
        return ComponentKind::ClassComponent === $definition->kind;
    }

    public function render(Fiber $fiber, array $slots): mixed
    {
        $component = $fiber->instance;
        if (null === $component) {
            $component = $fiber->instantiate($this->create($fiber, $slots));

            if (null !== $fiber->restored && !$this->restore($component, $fiber)) {
                // A persisted state that the class cannot take since a deploy: a new instance
                // starts fresh.
                $component = $fiber->instantiate($this->create($fiber, $slots));
                $this->mountWithQuery($component, $fiber);
            } elseif (null === $fiber->restored) {
                $this->mountWithQuery($component, $fiber);
            }

            $this->feeds->load($component, $fiber);
        } elseif ($this->props->changesReadonly($component, $fiber->props, $slots)) {
            // A readonly prop cannot change: a new instance gets the props, and the state of the
            // old one. As in the first render, mount() runs when the browser sent no state.
            $state = $this->state->export($component);
            $component = $fiber->instantiate($this->factory->create($fiber->fqcn));
            $this->props->assign($component, $fiber->props, $slots);
            $this->contexts->assign($component, $fiber);
            $this->ids->assign($component, $fiber);
            $this->feeds->bind($component);
            $this->state->initialize($component);

            if (null === $fiber->restored) {
                $this->mount($component, $fiber);
            }

            $this->state->restore($component, $state);
            $this->feeds->load($component, $fiber);
        } else {
            $this->props->assign($component, $fiber->props, $slots);
            $this->contexts->assign($component, $fiber);
            $this->ids->assign($component, $fiber);

            if ($this->metadata->mountsEachRender($fiber->fqcn)) {
                // No state in the browser: mount() reads its data again in each render.
                $this->mount($component, $fiber);
            }
        }

        if (!method_exists($component, 'render')) {
            throw new \LogicException(\sprintf('The class component "%s" has no render() method. Run `phemc build` again.', $fiber->fqcn));
        }

        return $component->render();
    }

    /**
     * A new instance of the class of a fiber, with its props, its contexts, its stable ids, its
     * feeds and the initial values of its state.
     *
     * @param array<string, Html> $slots
     */
    private function create(Fiber $fiber, array $slots): object
    {
        $component = $this->factory->create($fiber->fqcn);
        $this->props->assign($component, $fiber->props, $slots);
        $this->contexts->assign($component, $fiber);
        $this->ids->assign($component, $fiber);
        $this->feeds->bind($component);
        $this->state->initialize($component);

        return $component;
    }

    /**
     * Puts the state that the browser sent into a new instance. Returns false when a persisted
     * state does not fit the class (see Fiber::$persisted): an enum case or an entity that is
     * gone, or a #[State] object of another shape. A page state that does not fit (the class
     * changed in a deploy) loads the page again.
     *
     * @throws StaleState when a page state does not fit the class
     */
    private function restore(object $component, Fiber $fiber): bool
    {
        if (!$fiber->persisted) {
            try {
                $this->state->restore($component, $fiber->restored ?? []);
            } catch (\ValueError|\TypeError|\UnexpectedValueException|SerializerException $e) {
                throw new StaleState($component::class, $e);
            }

            return true;
        }

        try {
            $this->state->restore($component, $fiber->restored ?? []);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * Mounts a new component with the #[Url] values of the query string. `mount()` sees them, so
     * it can load the data of `?page=3`. A second read after `mount()` keeps the URL values over
     * a value that `mount()` sets, like the default of a property with no default value (`except`),
     * or a map that it fills.
     *
     * @throws PageRedirect when the `mount()` of the page returns a RedirectTo
     */
    private function mountWithQuery(object $component, Fiber $fiber): void
    {
        $this->url->read($component, $fiber->query);
        $this->mount($component, $fiber);
        $this->url->read($component, $fiber->query);
    }

    /**
     * Calls `mount()` with the arguments of a Symfony controller (see CallableArguments): the
     * request of the page or of the event, the services, #[Autowire] and #[CurrentUser]. The
     * route values go to the #[Path] properties, not to the parameters.
     *
     * @throws PageRedirect      when the `mount()` of the page returns a RedirectTo
     * @throws \RuntimeException when no value resolver gives a value to a parameter of `mount()`
     */
    private function mount(object $component, Fiber $fiber): void
    {
        if (!method_exists($component, 'mount')) {
            return;
        }

        $result = $this->metadata->mountTakesArguments($fiber->fqcn)
            ? $component->mount(...$this->arguments->of($component->mount(...), $this->mountRequest()))
            : $component->mount();
        if (!$result instanceof RedirectTo) {
            return;
        }

        if ([] === new \ReflectionClass($component)->getAttributes(Page::class)) {
            throw new \LogicException(\sprintf('The mount() of "%s" returns a RedirectTo, but the component is not a page. Only the mount() of a page can redirect: return the RedirectTo from an event handler, or from the mount() of the page.', $fiber->fqcn));
        }

        throw new PageRedirect($result, $fiber->fqcn);
    }

    /**
     * The current request without its route values: a parameter of `mount()` with the name of
     * a route value does not get the raw string. The #[Path] properties have the values.
     */
    private function mountRequest(): ?Request
    {
        $request = $this->requests?->getCurrentRequest();
        $routeValues = $request?->attributes->get('_route_params');
        if (null === $request || !\is_array($routeValues)) {
            return $request;
        }

        $routeValues = array_filter($routeValues, static fn (string|int $name): bool => !str_starts_with((string) $name, '_'), \ARRAY_FILTER_USE_KEY);
        if ([] === $routeValues) {
            return $request;
        }

        return $request->duplicate(attributes: array_diff_key($request->attributes->all(), $routeValues));
    }
}
