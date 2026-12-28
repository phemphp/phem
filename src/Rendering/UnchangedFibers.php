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

use Phem\State\TreeShape;

/**
 * The HTML of a changed fiber for the browser, with a placeholder for each fiber in it that
 * rendered again and gave the same HTML. The browser keeps the element of a placeholder, as for a
 * fiber that did not render (see Fiber::KEPT): the answer of the event is smaller, and the morph
 * does not compare these elements.
 *
 * @internal
 */
final class UnchangedFibers
{
    /**
     * A form field with no `phem:bind`. The user changes its value, and the morph gives it the
     * value of the server render again: for example, the field of a form is empty after its submit.
     * A bound field needs no morph (see resetRejected() in the phem controller).
     */
    private const FIELD = '/<(?:input|select|textarea)\b(?![^>]*\sdata-phem-bind=)/i';

    /**
     * @param Tree $tree   the tree of the fiber, after its last pass
     * @param bool $fields whether the user can have changed a form field with the event: then a
     *                     fiber with a field with no `phem:bind` gets no placeholder
     */
    public function html(Fiber $fiber, Tree $tree, bool $fields): string
    {
        $unchanged = [];
        $this->collect($fiber, $tree, $fields, $unchanged);

        return OwnHtml::of($fiber->wrapped(), $unchanged, Fiber::KEPT);
    }

    /**
     * Whether a fiber and all the fibers in it are unchanged. When they are not, adds the highest
     * unchanged fibers in it to a list.
     *
     * @param list<Fiber> $unchanged
     */
    private function collect(Fiber $fiber, Tree $tree, bool $fields, array &$unchanged): bool
    {
        $same = true;
        $children = [];
        foreach ($fiber->children as $child) {
            // A missing child has no element, so it is not in the element of this fiber. When this
            // fiber prints it now, its own HTML changed.
            if ($child->kept || $tree->shape->isMissing($child->id)) {
                continue;
            }

            if ($this->collect($child, $tree, $fields, $unchanged)) {
                $children[] = $child;
            } else {
                $same = false;
            }
        }

        if ($same && self::isUnchanged($fiber, $tree, $fields)) {
            return true;
        }

        array_push($unchanged, ...$children);

        return false;
    }

    /**
     * Whether the element of a fiber in the browser is the one of this render, without the fibers
     * in it. The own HTML does not have the items of a feed and the signed state of a persistent
     * fiber, and a push can change the element of a stale fiber.
     */
    private static function isUnchanged(Fiber $fiber, Tree $tree, bool $fields): bool
    {
        $own = $fiber->ownHtml[$tree->pass] ?? '';

        return !$fiber->refreshed
            && [] === $fiber->feeds
            && '' === $fiber->persist
            && $tree->shape->hashOf($fiber->id) === TreeShape::hash($own)
            && (!$fields || 0 === preg_match(self::FIELD, $own));
    }
}
