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

/**
 * Finds the root element of the HTML of a fiber: the HTML is one element, with only whitespace
 * around it. The fiber id goes on this element (see Fiber::wrapped()).
 *
 * @internal
 */
final class RootTag
{
    /**
     * The void elements of HTML: they have no end tag.
     */
    public const VOID = ['area' => true, 'base' => true, 'br' => true, 'col' => true, 'embed' => true, 'hr' => true, 'img' => true, 'input' => true, 'link' => true, 'meta' => true, 'source' => true, 'track' => true, 'wbr' => true];
    private const RAW_TEXT = ['script' => true, 'style' => true, 'textarea' => true, 'title' => true];
    private const WHITESPACE = " \t\n\r\f";
    /**
     * The next tag or the start of the next comment. It passes the text, a `<` of the text, a
     * `<!…>` and a `<?…>`. The groups of a tag: the `/` of a close tag, the name, and the rest up
     * to its `>` (a quoted value can have a `>`), which is not there when the tag has no `>`.
     */
    private const NEXT = '~<(?:(/?+)([a-z][a-z0-9-]*+)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)?+|!--)~i';

    /**
     * The attributes of a tag, up to its `>`.
     */
    private const ATTRIBUTES = '(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+';
    /**
     * One element with balanced tags, as find() counts them, in one match: much faster than a match
     * for each tag. A void element, a self-closing tag, an element with raw text, or an element with
     * its content: text, elements and comments. It does not know all the HTML that find() knows (a
     * `<` in the text), and PCRE has a depth limit.
     */
    private const ELEMENT = '~\A(<(?:'
        .'(?:area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr)(?![a-z0-9-])'.self::ATTRIBUTES.'>'
        .'|[a-z][a-z0-9-]*+(?:[^>"\'/]++|"[^"]*+"|\'[^\']*+\'|/(?!>))*+/>'
        .'|(script|style|textarea|title)(?![a-z0-9-])'.self::ATTRIBUTES.'(?<!/)>(?>(?s:.*?)</\g{2})[a-z0-9-]*+'.self::ATTRIBUTES.'>'
        .'|(?!(?:area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr|script|style|textarea|title)(?![a-z0-9-]))[a-z][a-z0-9-]*+'.self::ATTRIBUTES.'(?<!/)>'
        .'(?:[^<]++|(?1)|<!--(?s:.*?)-->)*+</[a-z][a-z0-9-]*+'.self::ATTRIBUTES.'>'
        .'))\z~i';

    /**
     * The root element of the HTML, or null when the HTML is not one element or when its root is
     * another fiber. The scan reads `$own` when it is given: the same HTML with a short
     * placeholder for each child fiber (see Fiber::$ownHtml).
     *
     * @return array{0: string, 1: int}|null the element, and the end of the attributes of its open tag
     */
    public static function find(string $html, ?string $own = null): ?array
    {
        $element = trim($own ?? $html, self::WHITESPACE);
        if (1 !== preg_match('/^<([a-zA-Z][a-zA-Z0-9-]*)/', $element, $m)) {
            return null;
        }

        if ('phem-c' === strtolower($m[1])) {
            return null;
        }

        $attributesEnd = 0;
        $length = \strlen($element);
        $depth = 0;
        $offset = 0;

        while (1 === preg_match(self::NEXT, $element, $tag, \PREG_OFFSET_CAPTURE, $offset)) {
            $start = $tag[0][1];
            $end = $start + \strlen($tag[0][0]);

            // A comment.
            if (!isset($tag[2])) {
                $end = strpos($element, '-->', $end);
                if (false === $end) {
                    return null;
                }

                $offset = $end + 3;

                continue;
            }

            // A tag with no `>`.
            if (!isset($tag[3])) {
                return null;
            }

            $tagName = strtolower($tag[2][0]);
            $selfClosing = '/' === $element[$end - 2];

            if (0 === $start) {
                if (1 === preg_match('/\sdata-phem-(?:c|keep)[\s=>\/]/', self::withoutValues($tag[0][0]))) {
                    return null;
                }

                // Before the `>` or the `/>`, after the attributes.
                $attributesEnd = $selfClosing ? $end - 2 : $end - 1;
                while (ctype_space($element[$attributesEnd - 1])) {
                    --$attributesEnd;
                }

                // Most often the HTML is one element. If not, or if the pattern cannot tell, the
                // loop reads each tag.
                if (1 === preg_match(self::ELEMENT, $element)) {
                    return [null !== $own ? trim($html, self::WHITESPACE) : $element, $attributesEnd];
                }
            }

            if ('/' === $tag[1][0]) {
                --$depth;
            } elseif (!$selfClosing && !isset(self::VOID[$tagName])) {
                ++$depth;

                if (isset(self::RAW_TEXT[$tagName])) {
                    $offset = stripos($element, '</'.$tagName, $end);
                    if (false === $offset) {
                        return null;
                    }

                    continue;
                }
            }

            if (0 === $depth) {
                return $end === $length ? [null !== $own ? trim($html, self::WHITESPACE) : $element, $attributesEnd] : null;
            }

            $offset = $end;
        }

        return null;
    }

    /**
     * An open tag with an empty value for each quoted attribute value, for a check of the names
     * of its attributes: a value is text of the user (`title="my id=5"`).
     */
    public static function withoutValues(string $tag): string
    {
        return preg_replace('/"[^"]*"|\'[^\']*\'/', '""', $tag) ?? $tag;
    }
}
