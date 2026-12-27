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

use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\ForNode;
use Twig\Node\IncludeNode;
use Twig\Node\Node;
use Twig\Template;

/**
 * Finds the reads of `loop` in the slots of a component.
 *
 * Twig sets `loop` only in a `{% for %}` whose body reads it. The slots are an embedded template,
 * so Twig does not see their reads. ComponentEmbedNode has the expression of this class as a child:
 * Twig sees it in the body of the loop, and sets `loop`.
 *
 * @internal
 */
final class LoopReads
{
    /**
     * An expression that reads the loops of the caller that the slots read, or null when they
     * read none.
     */
    public function in(Node $slots): ?AbstractExpression
    {
        $line = $slots->getTemplateLine();
        if ($this->readsOuterLoops($slots)) {
            // For `loop.parent`, Twig sets the `loop` of all the loops around it.
            return new GetAttrExpression(new ContextVariable('loop', $line), new ConstantExpression('parent', $line), null, Template::ANY_CALL, $line);
        }

        return $this->readsLoop($slots) ? new ContextVariable('loop', $line) : null;
    }

    /**
     * Whether a node reads the `loop` around it. The body and the `else` of a `{% for %}` have
     * their own `loop`.
     */
    private function readsLoop(Node $node): bool
    {
        if (self::isVariable($node, 'loop')) {
            return true;
        }

        foreach ($node as $name => $child) {
            $own = $node instanceof ForNode && \in_array($name, ['body', 'else'], true);
            if (!$own && $this->readsLoop($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a node can read more loops than the one around it: with `loop.parent`, with an
     * attribute of `loop` that is not a constant, or with the whole context.
     */
    private function readsOuterLoops(Node $node): bool
    {
        if ($node instanceof GetAttrExpression && self::isVariable($node->getNode('node'), 'loop')) {
            $attribute = $node->getNode('attribute');
            if (!$attribute instanceof ConstantExpression || 'parent' === $attribute->getAttribute('value')) {
                return true;
            }
        }

        if (self::isVariable($node, '_context')
            || ($node instanceof IncludeNode && !$node->getAttribute('only'))
            || ($node instanceof FunctionExpression && 'include' === $node->getAttribute('name'))) {
            return true;
        }

        foreach ($node as $child) {
            if ($this->readsOuterLoops($child)) {
                return true;
            }
        }

        return false;
    }

    private static function isVariable(Node $node, string $name): bool
    {
        return $node instanceof ContextVariable && $name === $node->getAttribute('name');
    }
}
