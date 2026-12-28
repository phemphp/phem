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
 * The own HTML of a fiber: its HTML with a short placeholder in the place of each child fiber.
 * The same for the HTML that goes to the browser, with the placeholders of the fibers that the
 * browser keeps (see UnchangedFibers).
 *
 * One pass over the HTML: it finds the fiber id of a child, and goes on after the child. A strtr()
 * with the HTML of the children as keys reads the HTML again for each length between the shortest
 * and the longest child, at each tag.
 *
 * @internal
 */
final class OwnHtml
{
    /**
     * The fiber id of a component, or of the placeholder of a kept one (see Fiber::wrapped()).
     */
    private const ID = '/ data-phem-(?:c|keep)="(phem[0-9a-f]{12})"/';

    private const PLACEHOLDER = '<phem-c id="%s"></phem-c>';

    /**
     * A child in an own HTML: its placeholder, or its fiber id when the markup changed its HTML.
     */
    private const CHILD = '/(?:<phem-c id| data-phem-(?:c|keep))="(phem[0-9a-f]{12})"/';

    /**
     * @param iterable<Fiber> $fibers      the fibers in the HTML that rendered or that are kept in this pass
     * @param string          $placeholder the format of a placeholder, with the fiber id
     */
    public static function of(string $html, iterable $fibers, string $placeholder = self::PLACEHOLDER): string
    {
        $outputs = [];
        foreach ($fibers as $fiber) {
            $output = $fiber->output();
            if ('' === $output) {
                continue;
            }

            if ($fiber->holdsRoot && !$fiber->kept) {
                // The page or its document: its HTML has no fiber id. A fiber has one such child at most.
                $html = str_replace($output, \sprintf($placeholder, $fiber->id), $html);

                continue;
            }

            $outputs[$fiber->id] = $output;
        }

        if ([] === $outputs) {
            return $html;
        }

        $own = '';
        // The end of the last fiber, and the start of the next search.
        $end = $offset = 0;
        while (1 === preg_match(self::ID, $html, $match, \PREG_OFFSET_CAPTURE, $offset)) {
            [[$attribute, $position], [$id]] = $match;
            $offset = $position + \strlen($attribute);

            // The id of another fiber, for example of a child of a child that a filter changed.
            if (!isset($outputs[$id])) {
                continue;
            }

            $output = $outputs[$id];
            $start = $position - (int) strpos($output, $attribute);
            // The markup changed the HTML of the fiber (a Twig filter): it is a part of the own HTML.
            if ($start < $end || 0 !== substr_compare($html, $output, $start, \strlen($output))) {
                continue;
            }

            $own .= substr($html, $end, $start - $end).\sprintf($placeholder, $id);
            $end = $offset = $start + \strlen($output);
        }

        return $own.substr($html, $end);
    }

    /**
     * The children in an own HTML.
     *
     * @return array<string, true> by fiber id
     */
    public static function ids(string $own): array
    {
        preg_match_all(self::CHILD, $own, $matches);

        return array_fill_keys($matches[1], true);
    }
}
