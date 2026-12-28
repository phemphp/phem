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

namespace Phem\Twig;

use Phem\Async\AsyncHandlers;
use Phem\Attribute\Streamed;
use Phem\Bound;
use Phem\ClassList;
use Phem\Dom\Attributes;
use Phem\Dom\ClassAttribute;
use Phem\Dom\DomEvents;
use Phem\Feed;
use Phem\Handler\HandlerAttributes;
use Phem\Handler\HandlerCall;
use Phem\Rendering\FeedContent;
use Phem\Rendering\FeedIdentity;
use Phem\Rendering\FeedItemToken;
use Phem\Rendering\FieldError;
use Phem\Rendering\Renderer;
use Phem\Rendering\RootTag;
use Phem\Rendering\TemplateComponentRenderer;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\RuntimeExtensionInterface;
use Twig\Markup;
use Twig\Template;

/**
 * The Twig runtime of the compiled templates: `{% phem_component %}`, `phem_on()`, `phem_loading()`,
 * `phem_progress()`, `phem_cancel()`, `phem_stream()`, `phem_bind()`, `phem_error()`, `phem_class()`, `phem_attrs()`, `phem_head`
 * and `head()`.
 */
final class PhemRuntime implements RuntimeExtensionInterface, ResetInterface
{
    /**
     * @var array<int, FeedContent> the feed elements that render now, by object id of the feed
     */
    private array $feeds = [];
    /**
     * The templates of the template components of this request, by name.
     *
     * @var array<string, Template>
     */
    private array $loaded = [];

    public function __construct(
        private readonly Renderer $renderer,
        private readonly TemplateComponentRenderer $templates = new TemplateComponentRenderer(),
        private readonly ClassAttribute $classes = new ClassAttribute(),
        private readonly FeedIdentity $identity = new FeedIdentity(),
        private readonly ?FeedItemToken $tokens = null,
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
        private readonly AsyncHandlers $async = new AsyncHandlers(),
    ) {
    }

    /**
     * A render that threw before the end of a feed element leaves it here: the next request starts
     * with none. It can also have new templates (after a phemc build in debug mode).
     */
    public function reset(): void
    {
        $this->feeds = [];
        $this->loaded = [];
    }

    /**
     * @param array<string, mixed> $props
     * @param array<string, mixed> $caller
     */
    public function component(string $fqcn, array $props, mixed $key, ?Template $slots, array $caller): string
    {
        return $this->renderer->component($fqcn, $props, $key, $slots, $caller);
    }

    /**
     * The template of a template component: it loads one time in a request.
     *
     * @param \Closure(): Template $load
     */
    public function loaded(string $name, \Closure $load): Template
    {
        return $this->loaded[$name] ??= $load();
    }

    /**
     * @param array<string, mixed> $props
     * @param array<string, mixed> $caller
     * @param list<string>         $slots
     */
    public function template(Template $template, string $fqcn, array $props, mixed $key, array $caller, array $slots = []): string
    {
        $render = fn (): string => $this->renderer->template(fn (): string => $this->templates->render($template, $fqcn, $props, $key, $caller, $slots, $this->renderer->pass(...), $this->renderer->slot(...)));

        // A keyed template component: the components of its markup and of its slots belong to
        // its key, as in a keyed element.
        return null === $key ? $render() : $this->renderer->keyed($key, $fqcn, $render);
    }

    /**
     * `phem:feed={{ messages }}` → `id="<fiber>-messages" data-phem-feed` (see Phem\Feed). phemc
     * compiles the loop of the element to feedItems() and feedItem(), and its end to feedEnd().
     *
     * @param array<string, mixed> $context the Twig context: `this` is the component of the markup
     */
    public function feed(array $context, mixed $feed): Markup
    {
        if (!$feed instanceof Feed) {
            throw new \InvalidArgumentException(\sprintf('"phem:feed" needs a Feed property of the class component, "%s" given.', get_debug_type($feed)));
        }

        $owner = $context['this'] ?? null;
        if (!\is_object($owner)) {
            throw new \LogicException(\sprintf('"phem:feed" shows the feed "%s" of a class component: the markup has no component. Run `phemc build` again.', $feed->name));
        }

        $content = $this->feeds[spl_object_id($feed)] = $this->renderer->openFeed($feed, $owner);

        return new Markup(' id="'.$content->id.'" data-phem-feed', 'UTF-8');
    }

    /**
     * The items of a feed element that render now: each item of the request one time (see
     * Phem\Feed::items()). A component in an item throws (see Renderer::enterFeedItem()).
     *
     * @return \Generator<int, object>
     */
    public function feedItems(Feed $feed): \Generator
    {
        foreach ($feed->items() as $item) {
            $this->renderer->enterFeedItem();

            try {
                yield $item;
            } finally {
                $this->renderer->leaveFeedItem();
            }
        }
    }

    /**
     * `{% do phem_key_scope(key, site) %}` at the start of the content of an element with a `key`:
     * the components in it get the site and the key in their fiber id (see
     * Phem\Rendering\KeyScopes). The site is the place of the element in the templates.
     */
    public function keyScope(mixed $key, string $site): void
    {
        $this->renderer->openKey($key, $site);
    }

    /**
     * `{% do phem_key_scope_end() %}` at the end of the content of an element with a `key`.
     */
    public function keyScopeEnd(): void
    {
        $this->renderer->closeKey();
    }

    /**
     * The children of a `<Head>` (`{% apply phem_head %}`): a template that the page puts in its
     * `<head>` (see Phem\Head).
     */
    public function head(string $html): string
    {
        return $this->renderer->head($html);
    }

    /**
     * `{{ head() }}`: the place of the tags of the `<Head>` tags of the page, in the `<head>` of
     * the document. The render of the page fills it.
     */
    public function headTags(): string
    {
        return $this->renderer->headToken();
    }

    /**
     * The HTML of an item (the `{% apply %}` around the body of the loop): its element gets the id
     * of the item and the signed item (see FeedItemToken). The feed element keeps it, and the loop
     * gives no HTML.
     */
    public function feedItem(string $html, Feed $feed, object $item): string
    {
        $content = $this->feeds[spl_object_id($feed)] ?? throw new \LogicException(\sprintf('An item of the feed "%s" renders outside its "phem:feed" element. Run `phemc build` again.', $feed->name));
        $tokens = $this->tokens ?? throw new \LogicException('A feed needs the phem.feed_item_token service.');
        $root = RootTag::find($html);
        if (null === $root) {
            throw new \LogicException(\sprintf('An item of the feed "%s" renders "%s": an item is one element.', $feed->name, mb_strimwidth(trim($html), 0, 80, '…')));
        }

        [$element, $end] = $root;
        if (1 === preg_match('/\sid\s*=/i', RootTag::withoutValues(substr($element, 0, $end)))) {
            throw new \LogicException(\sprintf('An item of the feed "%s" has its own `id`: Phem gives the element of an item the id of the item. Remove the `id`.', $feed->name));
        }
        [$class, $identifier] = $this->identity->of($feed->name, $item);
        $attributes = ' id="'.$this->identity->elementId($content->id, $feed->name, $item).'" data-phem-item="'.$tokens->sign($content->scope, $content->component, $feed->name, $class, $identifier).'"';
        $content->add($item, substr_replace($element, $attributes, $end, 0));

        return '';
    }

    /**
     * The end of a feed element: the marker of its items (see FeedContent).
     */
    public function feedEnd(Feed $feed): Markup
    {
        $content = $this->feeds[spl_object_id($feed)] ?? null;
        unset($this->feeds[spl_object_id($feed)]);

        return new Markup($content?->marker() ?? '', 'UTF-8');
    }

    /**
     * `onClick={{ f }}` → `data-phem-on-click="<handler id>"`. `$off` has the values of the
     * `disabled` and `inert` attributes of the element: when one of them renders the attribute,
     * an event for the handler runs no handler (see Tree::isOff()). An #[Async] handler adds its
     * timeout: `data-phem-async-click="120"`.
     */
    public function on(string $event, mixed $handler, mixed ...$off): Markup
    {
        if (null === $handler || false === $handler) {
            return new Markup('', 'UTF-8');
        }

        // Only a Closure: a string or an array can also be callable (`'system'`), and it can come
        // from data in a spread.
        if (!$handler instanceof \Closure) {
            throw new \InvalidArgumentException(\sprintf('The "%s" handler must be a function, "%s" given. Pass the function (`$this->name(...)`, `fn () => ...`), do not call it.', $event, get_debug_type($handler)));
        }

        $event = DomEvents::name($event);
        $callable = DomEvents::sentToDisabled($event) || [] === array_filter($off, static fn (mixed $value): bool => null !== $value && false !== $value);
        $id = $this->renderer->addHandler($handler, $callable) ?? 'static';

        // The browser sends the event of an #[Async] handler at once, not after the events before it.
        $async = $this->async->of($handler);

        return new Markup(\sprintf('data-phem-on-%s="%s"', $event, Attributes::e($id)).(null !== $async ? \sprintf(' data-phem-async-%s="%d"', $event, $async->timeout) : ''), 'UTF-8');
    }

    /**
     * `<form onSubmit={{ save }}>` → `data-phem-on-submit="<handler id>" method="post"`, for a
     * form with no `method`. The browser submits the form itself before the client starts: with
     * the default method (`get`), it would put the fields in the URL, also a password. The page
     * answers this POST with a redirect to itself (see EventController).
     */
    public function onSubmit(mixed $handler, mixed ...$off): Markup
    {
        $attribute = $this->on('submit', $handler, ...$off);

        return '' === (string) $attribute ? $attribute : new Markup($attribute.' method="post"', 'UTF-8');
    }

    /**
     * `phem:loading={{ save }}` → `data-phem-loading="<scope>" hidden`: the browser shows the
     * element only while a `save` event of this component (or of a component in it) runs.
     */
    public function loading(mixed $handler): Markup
    {
        return $this->handlerScope('loading', $handler);
    }

    /**
     * `phem:progress={{ save }}` → `data-phem-progress="<scope>" hidden`: while the files of a
     * `save` event upload, the browser shows the element with the progress.
     */
    public function progress(mixed $handler): Markup
    {
        return $this->handlerScope('progress', $handler);
    }

    /**
     * `phem:cancel={{ ask }}` → `data-phem-cancel="<scope>"`: a click on the element stops the
     * stream of an `ask` event of this component in the browser, with no request (see
     * Phem\StreamClosed). Only a #[Streamed] handler can stop: another handler runs to its end on
     * the server.
     *
     * @throws \LogicException for a handler without #[Streamed]
     */
    public function cancel(mixed $handler): Markup
    {
        if ($handler instanceof \Closure) {
            $function = HandlerCall::unwrap($handler)[0];
            if ([] === $this->attributes->of($function, Streamed::class)) {
                throw new \LogicException(\sprintf('"phem:cancel" stops a #[Streamed] handler: add #[Streamed] to `%s()`, or remove "phem:cancel".', new \ReflectionFunction($function)->getName()));
            }
        }

        return $this->handlerScope('cancel', $handler, false);
    }

    /**
     * `phem:stream="answer"` → `data-phem-stream="<fiber>.answer"`: the element gets the chunks
     * that a #[Streamed] handler of its component sends to `answer` (see Phem\ReplyStream).
     */
    public function stream(mixed $target, ?object $component = null): Markup
    {
        return Attributes::streamTarget($this->streamTarget($target, $component));
    }

    /**
     * `<Bubble phem:stream="answer">` → the target with the fiber id of the component of the
     * markup (`this`), so the element of the child gets the chunks of this component. A target that
     * has its fiber id stays the same, and stream() refuses a value that is not a name.
     */
    public function streamTarget(mixed $target, ?object $component = null): mixed
    {
        if (!\is_string($target) || !Attributes::isStreamName($target)) {
            return $target;
        }

        $fiber = $this->renderer->streamFiber($component);

        return null !== $fiber ? $fiber.'.'.$target : $target;
    }

    private function handlerScope(string $name, mixed $handler, bool $hidden = true): Markup
    {
        if (null === $handler || false === $handler) {
            return new Markup('', 'UTF-8');
        }

        if (!$handler instanceof \Closure) {
            throw new \InvalidArgumentException(\sprintf('The "phem:%s" handler must be a function, "%s" given. Pass the function (`$this->name(...)`), do not call it.', $name, get_debug_type($handler)));
        }

        $scope = $this->renderer->handlerScope($handler) ?? 'static';

        return new Markup(\sprintf('data-phem-%s="%s"%s', $name, Attributes::e($scope), $hidden ? ' hidden' : ''), 'UTF-8');
    }

    /**
     * `phem:bind={{ query }}` on a form field: the current value of the #[State] property, and
     * `data-phem-bind="<fiber>.<property>"`. A null Bound prop binds nothing: the field is a plain
     * field, with its own `value` (`$fallback`).
     *
     * @param string|list<mixed>|Bound|null $property
     */
    public function bind(string|array|Bound|null $property, mixed $value, string $tag, mixed $type = null, mixed $option = null, ?object $owner = null, mixed $describedBy = null, mixed $fallback = null): Markup
    {
        $describedBy = \is_scalar($describedBy) && '' !== trim((string) $describedBy) ? trim((string) $describedBy) : null;
        $type = \is_string($type) ? strtolower($type) : 'text';

        if (null === $property) {
            return new Markup(implode(' ', $this->plainField($tag, $type, $fallback, $describedBy)), 'UTF-8');
        }

        if ($property instanceof Bound) {
            [$property, $value, $owner] = [$property->target, $property->value, $property->owner];
        }

        $key = $this->renderer->addBind($property, $owner);
        $error = $this->renderer->fieldError($property, $owner);
        $out = null !== $key ? [\sprintf('data-phem-bind="%s"', Attributes::e($key))] : [];

        if ('input' === strtolower($tag)) {
            if ('checkbox' === $type && \is_array($value)) {
                $out[] = 'data-phem-bind-list';
                if (\in_array(Attributes::bindValue($option ?? 'on'), array_map(Attributes::bindValue(...), $value), true)) {
                    $out[] = 'checked';
                }
            } elseif ('checkbox' === $type) {
                if (true === $value) {
                    $out[] = 'checked';
                }
            } elseif ('radio' === $type) {
                if (null !== $value && Attributes::bindValue($value) === Attributes::bindValue($option ?? 'on')) {
                    $out[] = 'checked';
                }
            } else {
                $out[] = \sprintf('value="%s"', Attributes::e(Attributes::bindValue($value, $type)));

                // A hidden input has no default value of its own: the browser compares with the
                // value of the server render (see phem_controller.js).
                if ('hidden' === $type) {
                    $out[] = \sprintf('data-phem-value="%s"', Attributes::e(Attributes::bindValue($value, $type)));
                }
            }
        }

        if (null !== $error) {
            $out[] = 'aria-invalid="true"';
            $describedBy = null !== $describedBy ? $describedBy.' '.$error->id : $error->id;
        }

        if (null !== $describedBy) {
            $out[] = \sprintf('aria-describedby="%s"', Attributes::e($describedBy));
        }

        return new Markup(implode(' ', $out), 'UTF-8');
    }

    /**
     * The attributes of a field with a null Bound prop: its own `value` or `checked`, and the
     * `aria-describedby` of the markup.
     *
     * @return list<string>
     */
    private function plainField(string $tag, string $type, mixed $fallback, ?string $describedBy): array
    {
        $out = [];
        if ('input' === strtolower($tag) && null !== $fallback && false !== $fallback) {
            $out[] = \in_array($type, ['checkbox', 'radio'], true) ? 'checked' : \sprintf('value="%s"', Attributes::e(Attributes::bindValue($fallback, $type)));
        }

        if (null !== $describedBy) {
            $out[] = \sprintf('aria-describedby="%s"', Attributes::e($describedBy));
        }

        return $out;
    }

    /**
     * `phem:error={{ email }}`: the validation error of a bound #[State] property of the
     * component of the markup (`this`), or of a Bound prop. Null when the field has no error, or
     * for a null Bound prop.
     *
     * @param string|list<mixed>|Bound|null $property
     */
    public function error(string|array|Bound|null $property, ?object $owner = null): ?FieldError
    {
        if (null === $property) {
            return null;
        }

        if ($property instanceof Bound) {
            [$property, $owner] = [$property->target, $property->owner];
        }

        return $this->renderer->fieldError($property, $owner);
    }

    /**
     * `<TextField phem:bind={{ query }} />` → the Bound prop of the child: the #[State] property
     * of the component of the markup (`this`), or a path in it, with its current value.
     *
     * @param string|list<mixed> $property
     */
    public function bound(string|array $property, mixed $value, ?object $owner = null): Bound
    {
        return new Bound($property, $value, $owner);
    }

    /**
     * `className={{ x }}` → `class="…"`: a string, a `class` array or a ClassList (see
     * ClassAttribute).
     */
    public function class(mixed $value): Markup
    {
        return $this->classes->render($value);
    }

    /**
     * The attributes of an HTML element with a spread: `<button type="button" {{ ...rest }}>`
     * → `phem_attrs({'type': 'button'}, rest)`. A later value replaces an earlier value of the
     * same attribute. A spread can contain data, so its names are not trusted: an invalid name is
     * not rendered, and an `on*` name is never an inline script (`onclick="..."`).
     */
    public function attrs(mixed ...$groups): Markup
    {
        return $this->renderAttrs(self::mergeAttrs($groups));
    }

    /**
     * phem_attrs() of a form control (`<button>`, `<input>`, `<select>`, `<textarea>`): the
     * handlers of a disabled control are not callable either (see on()).
     */
    public function controlAttrs(mixed ...$groups): Markup
    {
        $attrs = self::mergeAttrs($groups);

        return $this->renderAttrs($attrs, $attrs['disabled'] ?? null);
    }

    /**
     * phem_attrs() of a `<form>`: with a submit handler and no `method`, its method is `post` (see
     * onSubmit()).
     */
    public function formAttrs(mixed ...$groups): Markup
    {
        $attrs = self::mergeAttrs($groups);
        if (!\in_array($attrs['onSubmit'] ?? null, [null, false], true)) {
            $attrs['method'] ??= 'post';
        }

        return $this->renderAttrs($attrs);
    }

    /**
     * @param array<mixed> $groups
     *
     * @return array<string, mixed> the values by HTML attribute name (a handler: `onClick`)
     */
    private static function mergeAttrs(array $groups): array
    {
        $merged = [];
        foreach ($groups as $attrs) {
            if (null !== $attrs && !is_iterable($attrs)) {
                // Not (array) $object: that gives all of its properties, also the private ones.
                throw new \InvalidArgumentException(\sprintf('A spread (`{{ ...attrs }}`) needs a hash of attributes, "%s" given.', get_debug_type($attrs)));
            }

            foreach ($attrs ?? [] as $name => $value) {
                $name = Attributes::name((string) $name);
                $merged[$name] = 'class' === $name && \array_key_exists($name, $merged) ? ClassList::merge($merged[$name], $value) : $value;
            }
        }

        return $merged;
    }

    /**
     * @param array<string, mixed> $attrs
     * @param mixed                $disabled the `disabled` of a form control, which turns off its handlers
     */
    private function renderAttrs(array $attrs, mixed $disabled = null): Markup
    {
        $off = [$attrs['inert'] ?? null, $disabled];

        $out = [];
        foreach ($attrs as $name => $value) {
            $out[] = (string) match (true) {
                'key' === $name => Attributes::key($value),
                'class' === $name => $this->classes->render($value),
                'style' === $name => Attributes::style($value),
                'phem:loading' === $name => $this->loading($value),
                'phem:progress' === $name => $this->progress($value),
                'phem:cancel' === $name => $this->cancel($value),
                'phem:stream' === $name => $this->stream($value),
                'phem:bind' === $name => throw new \InvalidArgumentException('"phem:bind" cannot come from a spread: write it on the element, with the name of a #[State] property.'),
                'phem:error' === $name => throw new \InvalidArgumentException('"phem:error" cannot come from a spread: write it on the element, with the name of a #[State] property.'),
                'phem:feed' === $name => throw new \InvalidArgumentException('"phem:feed" cannot come from a spread: write it on the element, with the name of a Feed property.'),
                null !== ($modifier = Attributes::modifier($name, $value)) => $modifier,
                1 === preg_match('/^on[A-Z]/', $name) => $this->on(strtolower(substr($name, 2)), $value, ...$off),
                0 === stripos($name, 'on') => '',
                default => Attributes::attr($name, $value),
            };
        }

        return new Markup(implode(' ', array_filter($out)), 'UTF-8');
    }
}
