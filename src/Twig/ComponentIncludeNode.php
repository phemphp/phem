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
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\IncludeNode;

/**
 * The include form of `{% phem_component %}`.
 */
#[YieldReady]
class ComponentIncludeNode extends IncludeNode
{
    public function __construct(string $fqcn, string $kind, ?string $template, ?AbstractExpression $variables, ?AbstractExpression $key, int $lineno)
    {
        parent::__construct(new ConstantExpression($template ?? 'not_used', $lineno), $variables, true, false, $lineno);
        $this->setAttribute('fqcn', $fqcn);
        $this->setAttribute('kind', $kind);

        if (null !== $key) {
            $this->setNode('key', $key);
        }
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->addDebugInfo($this);
        $compiler->write('yield $this->env->getRuntime(')->string(PhemRuntime::class)->raw(')');

        if ('template' === $this->getAttribute('kind')) {
            $compiler->raw('->template(');
            $this->addTemplate($compiler);
            $compiler->raw(', ');
        } else {
            $compiler->raw('->component(');
        }

        $compiler->string($this->getAttribute('fqcn'))->raw(', ');
        $this->addProps($compiler);
        $compiler->raw(', ');
        $this->addKey($compiler);

        if ('template' === $this->getAttribute('kind')) {
            $compiler->raw(', $context');
            $this->addSlotNames($compiler);
        } else {
            $compiler->raw(', ');
            $this->addSlots($compiler);
            $compiler->raw(', $context');
        }

        $compiler->raw(");\n");
    }

    /**
     * The template of a template component. The runtime keeps it for the request: Twig makes the key
     * of the template again for each load, which is slow for a component in a list.
     */
    protected function addTemplate(Compiler $compiler): void
    {
        $compiler->raw('$this->env->getRuntime(')->string(PhemRuntime::class)->raw(')->loaded(')
            ->subcompile($this->getNode('expr'))
            ->raw(', fn () => ');
        $this->addGetTemplate($compiler);
        $compiler->raw(')');
    }

    /**
     * The slots of a function or class component: the embedded template, or null.
     */
    protected function addSlots(Compiler $compiler): void
    {
        $compiler->raw('null');
    }

    /**
     * The names of the slots that the caller gives to a template component.
     */
    protected function addSlotNames(Compiler $compiler): void
    {
    }

    protected function addProps(Compiler $compiler): void
    {
        if ($this->hasNode('variables')) {
            $compiler->raw('\Twig\Extension\CoreExtension::toArray(')->subcompile($this->getNode('variables'))->raw(')');
        } else {
            $compiler->raw('[]');
        }
    }

    protected function addKey(Compiler $compiler): void
    {
        if ($this->hasNode('key')) {
            $compiler->subcompile($this->getNode('key'));
        } else {
            $compiler->raw('null');
        }
    }
}
