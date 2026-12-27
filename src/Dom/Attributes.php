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

namespace Phem\Dom;

use Phem\Bound;
use Twig\Markup;

/**
 * Renders the HTML attributes of the compiled markup: boolean attributes, a `style` object, and
 * the `key` of an element. ClassAttribute renders the `class` attribute.
 */
final class Attributes
{
    /**
     * Prop names → HTML attribute names.
     */
    public const ALIASES = ['className' => 'class', 'htmlFor' => 'for'];

    /**
     * The attributes that take the text "true" or "false" (lowercase). Also `aria-*` and `data-*`.
     */
    private const BOOLEANISH = ['autoreverse', 'contenteditable', 'draggable', 'externalresourcesrequired', 'focusable', 'preservealpha', 'spellcheck', 'value'];

    /**
     * The attributes with a URL that the browser opens or sends a form to: a `javascript:` URL in
     * them runs as a script (see attr()).
     */
    private const URLS = ['action', 'formaction', 'href', 'src', 'xlink:href'];

    /**
     * Unitless CSS properties (camelCase).
     */
    private const UNITLESS = [
        'animationIterationCount', 'aspectRatio', 'columnCount', 'columns', 'flex', 'flexGrow', 'flexShrink',
        'fontWeight', 'gridColumn', 'gridRow', 'lineClamp', 'lineHeight', 'opacity', 'order', 'orphans',
        'scale', 'tabSize', 'widows', 'zIndex', 'zoom',
    ];

    public static function e(string $s): string
    {
        return htmlspecialchars($s, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * The HTML attribute name of a prop name (`className` → `class`).
     */
    public static function name(string $name): string
    {
        return self::ALIASES[$name] ?? $name;
    }

    public static function key(mixed $key): Markup
    {
        return new Markup(null === $key ? '' : 'data-phem-key="'.self::e((string) $key).'"', 'UTF-8');
    }

    /**
     * Adds `data-phem-key` to the first element of an HTML fragment.
     */
    public static function keyed(string $html, string $key): string
    {
        if (1 !== preg_match('/^\s*<[a-zA-Z][\w:-]*/', $html, $m)) {
            return $html;
        }

        return $m[0].' data-phem-key="'.self::e($key).'"'.substr($html, \strlen($m[0]));
    }

    /**
     * Whether an attribute name is valid HTML: no space, quote, `<`, `>`, `/`, `=` or control
     * character.
     */
    public static function isValidName(string $name): bool
    {
        return 1 === preg_match('/\A[^\s\x00-\x1F\x7F"\'<>\/=]+\z/', $name);
    }

    /**
     * An attribute with an invalid name (see isValidName()) is not rendered. A URL attribute with
     * a `javascript:` URL is not rendered either: a click would run it as a script.
     */
    public static function attr(string $name, mixed $value): Markup
    {
        if (\is_bool($value) && self::isBooleanish($name)) {
            $value = $value ? 'true' : 'false';
        }

        if (null === $value || false === $value || !self::isValidName($name)) {
            return new Markup('', 'UTF-8');
        }

        if (true === $value) {
            return new Markup(self::e($name), 'UTF-8');
        }

        if (\is_array($value)) {
            $value = json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        }

        $value = (string) $value;
        if (self::isScriptUrl($name, $value)) {
            return new Markup('', 'UTF-8');
        }

        return new Markup(\sprintf('%s="%s"', self::e($name), self::e($value)), 'UTF-8');
    }

    /**
     * `phem:debounce={{ 300 }}` → `data-phem-debounce="300"`, and the same for `phem:throttle`.
     * Null or false renders nothing.
     */
    public static function timing(string $kind, mixed $value): Markup
    {
        if (null === $value || false === $value) {
            return new Markup('', 'UTF-8');
        }

        if (!\in_array($kind, ['debounce', 'throttle'], true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown timing "phem:%s": use "phem:debounce" or "phem:throttle".', $kind));
        }

        if (!(\is_int($value) && $value >= 0) && !('debounce' === $kind && 'blur' === $value)) {
            throw new \InvalidArgumentException(\sprintf('"phem:%s" takes a number of milliseconds (0 or more)%s, "%s" given.', $kind, 'debounce' === $kind ? " or 'blur'" : '', get_debug_type($value)));
        }

        return new Markup(\sprintf('data-phem-%s="%s"', $kind, $value), 'UTF-8');
    }

    /**
     * The modifier directives that render the same on an element and in a spread
     * (`{{ ...rest }}`): `phem:debounce` → `data-phem-debounce="300"`, and the others. Returns
     * null for another name.
     */
    public static function modifier(string $name, mixed $value): ?Markup
    {
        $render = self::modifiers()[$name] ?? null;

        return null === $render ? null : $render($value);
    }

    /**
     * @return array<string, \Closure(mixed): Markup>
     */
    private static function modifiers(): array
    {
        static $modifiers = null;

        return $modifiers ??= [
            'phem:live' => static fn (mixed $on): Markup => self::attr('data-phem-live', true === $on ? true : null),
            'phem:debounce' => static fn (mixed $ms): Markup => self::timing('debounce', $ms),
            'phem:throttle' => static fn (mixed $ms): Markup => self::timing('throttle', $ms),
            'phem:key' => self::keyFilter(...),
            'phem:shortcut' => self::shortcut(...),
            'phem:poll' => self::poll(...),
            'phem:stop' => self::flag('data-phem-stop'),
            'phem:prevent' => self::flag('data-phem-prevent'),
            'phem:lock' => self::flag('data-phem-lock'),
            'phem:scroll-into-view' => self::flag('data-phem-scroll-into-view'),
            'phem:announce' => self::flag('data-phem-announce'),
            'phem:modal' => self::flag('data-phem-modal'),
            'phem:keep-scroll' => self::keepScroll(...),
            'phem:prefetch' => self::prefetch(...),
        ];
    }

    /**
     * A directive with no value or a bool (`phem:stop`, `phem:stop={{ on }}`): true renders the
     * attribute with no value, another value renders nothing.
     *
     * @return \Closure(mixed): Markup
     */
    private static function flag(string $attribute): \Closure
    {
        return static fn (mixed $on): Markup => new Markup(true === $on ? $attribute : '', 'UTF-8');
    }

    /**
     * `phem:keep-scroll` → `data-phem-keep-scroll`, and `'end'` → `data-phem-keep-scroll="end"`.
     * Null or false renders nothing.
     */
    public static function keepScroll(mixed $mode): Markup
    {
        return match ($mode) {
            null, false => new Markup('', 'UTF-8'),
            true => new Markup('data-phem-keep-scroll', 'UTF-8'),
            'end' => new Markup('data-phem-keep-scroll="end"', 'UTF-8'),
            default => throw new \InvalidArgumentException(\sprintf('"phem:keep-scroll" takes true, \'end\', false or null, %s given.', \is_string($mode) ? '"'.$mode.'"' : '"'.get_debug_type($mode).'"')),
        };
    }

    /**
     * `phem:prefetch` on a link: `'mount'` → `data-phem-prefetch="mount"` (the client loads the
     * page when the link is in the page), false → `data-turbo-prefetch="false"` (no prefetch).
     * `'hover'` and null render nothing: Turbo prefetches a link on hover by default.
     */
    public static function prefetch(mixed $mode): Markup
    {
        return match ($mode) {
            null, 'hover' => new Markup('', 'UTF-8'),
            'mount' => new Markup('data-phem-prefetch="mount"', 'UTF-8'),
            false => new Markup('data-turbo-prefetch="false"', 'UTF-8'),
            default => throw new \InvalidArgumentException(\sprintf('"phem:prefetch" takes \'hover\', \'mount\', false or null, %s given.', \is_string($mode) ? '"'.$mode.'"' : '"'.get_debug_type($mode).'"')),
        };
    }

    /**
     * `phem:stream="answer"` → `data-phem-stream="<fiber>.answer"`: the element that gets the
     * chunks of a #[Streamed] handler of its component (see Phem\ReplyStream). The target has the
     * fiber id of the component already (see Phem\Twig\PhemRuntime::streamTarget()), or none
     * outside a page. Null or false renders nothing.
     */
    public static function streamTarget(mixed $target): Markup
    {
        if (null === $target || false === $target) {
            return new Markup('', 'UTF-8');
        }

        if (!\is_string($target) || !self::isStreamName(preg_replace('/^phem[0-9a-f]{12}\./', '', $target) ?? '')) {
            throw new \InvalidArgumentException(\sprintf('"phem:stream" takes a name: letters, digits, "_" and "-", starting with a letter, %s given.', \is_string($target) ? '"'.$target.'"' : '"'.get_debug_type($target).'"'));
        }

        return new Markup(\sprintf('data-phem-stream="%s"', $target), 'UTF-8');
    }

    /**
     * Whether a text is a name of `phem:stream`: letters, digits, `_` and `-`, starting with a
     * letter.
     */
    public static function isStreamName(string $name): bool
    {
        return 1 === preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $name);
    }

    /**
     * `phem:poll={{ 30000 }}` → `data-phem-poll="30000"`: the interval of the `onPoll` event of
     * the element, in milliseconds. Null or false renders nothing.
     */
    public static function poll(mixed $interval): Markup
    {
        if (null === $interval || false === $interval) {
            return new Markup('', 'UTF-8');
        }

        if (!\is_int($interval) || $interval < 1) {
            throw new \InvalidArgumentException(\sprintf('"phem:poll" takes a number of milliseconds (1 or more), "%s" given.', \is_int($interval) ? $interval : get_debug_type($interval)));
        }

        return new Markup(\sprintf('data-phem-poll="%d"', $interval), 'UTF-8');
    }

    /**
     * `phem:key="Enter"` → `data-phem-key-filter="Enter"`: only these keys send the `onKeyDown` or
     * `onKeyUp` event of the element (see KeyFilter). Null or false renders nothing.
     */
    public static function keyFilter(mixed $keys): Markup
    {
        if (null === $keys || false === $keys) {
            return new Markup('', 'UTF-8');
        }

        if (!\is_string($keys)) {
            throw new \InvalidArgumentException(\sprintf('"phem:key" takes the keys, for example "Enter" or "mod+s Escape", "%s" given.', get_debug_type($keys)));
        }

        return new Markup(\sprintf('data-phem-key-filter="%s"', self::e(KeyFilter::parse($keys)->keys)), 'UTF-8');
    }

    /**
     * `phem:shortcut="mod+k"` → `data-phem-shortcut="mod+k"`: these keys on the page click the
     * element, or focus it when it is a field (see KeyFilter). Null or false renders nothing.
     */
    public static function shortcut(mixed $keys): Markup
    {
        if (null === $keys || false === $keys) {
            return new Markup('', 'UTF-8');
        }

        if (!\is_string($keys)) {
            throw new \InvalidArgumentException(\sprintf('"phem:shortcut" takes the keys, for example "mod+k" or "j ArrowDown", "%s" given.', get_debug_type($keys)));
        }

        return new Markup(\sprintf('data-phem-shortcut="%s"', self::e(KeyFilter::parse($keys, 'phem:shortcut')->keys)), 'UTF-8');
    }

    /**
     * The text of a bound value in a form field (`phem:bind`): a string, a number, the value of a
     * backed enum, or '' for null. A date has the format of the `type` of the input, in the
     * timezone of the date.
     */
    public static function bindValue(mixed $value, mixed $type = null): string
    {
        return match (true) {
            null === $value => '',
            $value instanceof Bound => self::bindValue($value->value, $type),
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format(match (\is_string($type) ? strtolower($type) : null) {
                'date' => 'Y-m-d',
                'datetime-local' => 'Y-m-d\\TH:i',
                'time' => 'H:i',
                'month' => 'Y-m',
                'week' => 'o-\\WW',
                default => \DateTimeInterface::ATOM,
            }),
            \is_scalar($value) => (string) $value,
            $value instanceof \Stringable => (string) $value,
            default => throw new \InvalidArgumentException(\sprintf('A bound field (`phem:bind`) shows a string, a number, a backed enum or a date, "%s" given.', get_debug_type($value))),
        };
    }

    /**
     * `selected` for an `<option>` of a bound `<select>` (`phem:bind`): when its value is the
     * bound value, or is in the bound list of a `<select multiple>`.
     */
    public static function selected(mixed $bound, mixed $option): Markup
    {
        $option = self::bindValue($option);
        if ($bound instanceof Bound) {
            $bound = $bound->value;
        }

        $selected = \is_array($bound)
            ? \in_array($option, array_map(self::bindValue(...), $bound), true)
            : null !== $bound && self::bindValue($bound) === $option;

        return new Markup($selected ? 'selected' : '', 'UTF-8');
    }

    private static function isScriptUrl(string $name, string $value): bool
    {
        return \in_array(strtolower($name), self::URLS, true) && 'javascript' === UrlScheme::of($value);
    }

    private static function isBooleanish(string $name): bool
    {
        $name = strtolower($name);

        return str_starts_with($name, 'aria-') || str_starts_with($name, 'data-') || \in_array($name, self::BOOLEANISH, true);
    }

    public static function style(mixed $style): Markup
    {
        if (null === $style || false === $style || [] === $style) {
            return new Markup('', 'UTF-8');
        }

        if (\is_array($style)) {
            $rules = [];
            foreach ($style as $prop => $value) {
                $prop = (string) $prop;

                // A style object can come from data: a name or a value that adds another
                // declaration (`red; position: fixed`) is not rendered.
                if (null === $value || false === $value || 1 !== preg_match('/\A-?-?[a-zA-Z][\w-]*\z/', $prop) || !self::isCssValue((string) $value)) {
                    continue;
                }

                $css = str_starts_with($prop, '--') ? $prop : strtolower(preg_replace('/[A-Z]/', '-$0', $prop) ?? $prop);
                if ((\is_int($value) || \is_float($value)) && 0 != $value && !\in_array($prop, self::UNITLESS, true)) {
                    $value .= 'px';
                }

                $rules[] = $css.': '.$value;
            }

            $style = implode('; ', $rules);
        }

        return new Markup('style="'.self::e((string) $style).'"', 'UTF-8');
    }

    /**
     * Whether a CSS value is one value: no `;`, `{` or `}` outside of quotes and parentheses, and
     * the quotes and parentheses are closed. A backslash that is not a hex escape (`\f101`), a
     * comment and a control character are refused: the browser reads them in a way that this
     * check does not (`red\" ; position: fixed` is two declarations for the browser). A hex escape
     * is a character of a name or a string, as this check reads it.
     */
    private static function isCssValue(string $value): bool
    {
        if (1 === preg_match('~\\\\(?![0-9a-fA-F])|[\x00-\x1F\x7F]|/\*~', $value)) {
            return false;
        }

        $quote = null;
        $depth = 0;
        for ($i = 0, $n = \strlen($value); $i < $n; ++$i) {
            $c = $value[$i];
            if (null !== $quote) {
                if ($c === $quote) {
                    $quote = null;
                }
            } elseif ('"' === $c || "'" === $c) {
                $quote = $c;
            } elseif ('(' === $c) {
                ++$depth;
            } elseif (')' === $c) {
                if (--$depth < 0) {
                    return false;
                }
            } elseif (0 === $depth && (';' === $c || '{' === $c || '}' === $c)) {
                return false;
            }
        }

        return null === $quote && 0 === $depth;
    }
}
