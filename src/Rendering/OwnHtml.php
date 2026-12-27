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

    /**
     * @param iterable<Fiber> $children the children that rendered or that are kept in this pass
     */
    public static function of(string $html, iterable $children): string
    {
        $outputs = [];
        foreach ($children as $child) {
            $output = $child->output();
            if ('' === $output) {
                continue;
            }

            if ($child->holdsRoot && !$child->kept) {
                // The page or its document: its HTML has no fiber id. A fiber has one such child at most.
                $html = str_replace($output, self::placeholder($child->id), $html);

                continue;
            }

            $outputs[$child->id] = $output;
        }

        if ([] === $outputs) {
            return $html;
        }

        $own = '';
        // The end of the last child, and the start of the next search.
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
            // The markup changed the HTML of the child (a Twig filter): it is a part of the own HTML.
            if ($start < $end || 0 !== substr_compare($html, $output, $start, \strlen($output))) {
                continue;
            }

            $own .= substr($html, $end, $start - $end).self::placeholder($id);
            $end = $offset = $start + \strlen($output);
        }

        return $own.substr($html, $end);
    }

    private static function placeholder(string $id): string
    {
        return '<phem-c id="'.$id.'"></phem-c>';
    }
}
