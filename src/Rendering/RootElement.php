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

use Phem\ClassList;
use Phem\Dom\Attributes;
use Phem\Dom\ClassAttribute;
use Phem\Dom\DomEvents;
use Phem\Dom\TagName;

/**
 * The root element of a page (see Phem\Root): the attributes of the `phem` Stimulus controller
 * around the content.
 *
 * @internal
 */
final class RootElement
{
    /**
     * The attributes that the application cannot change.
     */
    private const OWN = ['data-phem-state-value' => true, 'data-phem-signature-value' => true, 'data-phem-query-value' => true, 'data-phem-state-inline-value' => true, 'data-phem-stream-value' => true, 'data-phem-streaming' => true, 'data-phem-flash' => true, 'data-phem-hot-value' => true];

    public function __construct(private readonly ClassAttribute $classes = new ClassAttribute())
    {
    }

    /**
     * The `data-controller` and `data-action` values of the application come after the values of
     * Phem. The `id` is `phem-root` (null removes it).
     *
     * @param array<string, mixed> $props the props of `<Root>`: `tag` and the attributes, as in a component
     * @param string               $state the state attributes (see state()), or the token that PageRenderer replaces with them
     */
    public function render(array $props, string $state, string $content): string
    {
        $tag = $props['tag'] ?? 'div';
        if (!TagName::isValid($tag)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid tag name for the root of a page.', \is_string($tag) ? $tag : get_debug_type($tag)));
        }

        unset($props['tag']);
        $attributes = [];
        foreach ($props as $name => $value) {
            $name = Attributes::name((string) $name);
            $attributes[$name] = 'class' === $name && \array_key_exists($name, $attributes) ? ClassList::merge($attributes[$name], $value) : $value;
        }

        $html = [];
        foreach ([
            'id' => \array_key_exists('id', $attributes) ? $attributes['id'] : 'phem-root',
            'data-controller' => self::join('phem', $attributes['data-controller'] ?? null),
            'data-action' => self::join(DomEvents::stimulusActions(), $attributes['data-action'] ?? null),
        ] as $name => $value) {
            $html[] = (string) Attributes::attr($name, $value);
        }

        $html[] = $state;

        foreach (array_diff_key($attributes, ['id' => true, 'data-controller' => true, 'data-action' => true, 'key' => true] + self::OWN) as $name => $value) {
            $html[] = (string) match (true) {
                'class' === $name => $this->classes->render($value),
                'style' === $name => Attributes::style($value),
                // No event handler: the root element dispatches the events of the page.
                0 === stripos($name, 'on') => '',
                default => Attributes::attr($name, $value),
            };
        }

        return \sprintf('<%s %s>%s</%1$s>', $tag, implode(' ', array_filter($html, static fn (string $a): bool => '' !== $a)), $content);
    }

    /**
     * The state attributes of the root element.
     *
     * @param array{values: array<string, string|array<array-key, mixed>|null>, push: list<string>}|null $query  the query of the #[Url] properties, or null for none
     * @param int|null                                                                                   $inline the size under which an event sends the state, or null to send it always
     */
    public static function state(string $state, string $signature, ?array $query = null, ?int $inline = null): string
    {
        $html = Attributes::attr('data-phem-state-value', $state).' '.Attributes::attr('data-phem-signature-value', $signature);
        if (null !== $query && [] !== $query['values']) {
            $html .= ' '.Attributes::attr('data-phem-query-value', json_encode(['values' => (object) $query['values'], 'push' => $query['push']], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
        }

        if (null !== $inline) {
            $html .= ' '.Attributes::attr('data-phem-state-inline-value', (string) $inline);
        }

        return $html;
    }

    /**
     * The attribute of the browser events that the page shows after a page-load redirect (see
     * Phem\Http\FlashedEvents), or an empty string for no events.
     *
     * @param list<array{name: string, detail: mixed}> $events
     */
    public static function flash(array $events): string
    {
        if ([] === $events) {
            return '';
        }

        return ' '.Attributes::attr('data-phem-flash', json_encode($events, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
    }

    private static function join(string $own, mixed $app): string
    {
        return trim($own.' '.(\is_string($app) ? $app : ''));
    }
}
