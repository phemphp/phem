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

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Expression\AbstractExpression;

/**
 * The embed form of `{% phem_component %}`. The body is an embedded template whose blocks are the
 * children and the named slots.
 *
 * The `loop` node is not compiled: it shows Twig that the slots read the `loop` of the caller (see
 * LoopReads).
 */
#[YieldReady]
final class ComponentEmbedNode extends ComponentIncludeNode
{
    /**
     * @param list<string> $slots the names of the blocks
     */
    public function __construct(string $fqcn, string $kind, string $name, int $index, array $slots, ?AbstractExpression $variables, ?AbstractExpression $key, ?AbstractExpression $loop, int $lineno)
    {
        parent::__construct($fqcn, $kind, null, $variables, $key, $lineno);
        $this->setAttribute('name', $name);
        $this->setAttribute('index', $index);
        $this->setAttribute('slots', $slots);

        if (null !== $loop) {
            $this->setNode('loop', $loop);
        }
    }

    protected function addGetTemplate(Compiler $compiler, string $template = ''): void
    {
        $compiler
            ->raw('$this->load(')
            ->string($this->getAttribute('name'))
            ->raw(', ')
            ->repr($this->getTemplateLine())
            ->raw(', ')
            ->repr($this->getAttribute('index'))
            ->raw(')');
    }

    /**
     * An embedded template is in the class file of its caller: Twig loads it with no key.
     */
    protected function addTemplate(Compiler $compiler): void
    {
        $this->addGetTemplate($compiler);
    }

    protected function addSlots(Compiler $compiler): void
    {
        $this->addGetTemplate($compiler);
    }

    protected function addSlotNames(Compiler $compiler): void
    {
        $compiler->raw(', ')->repr($this->getAttribute('slots'));
    }
}
