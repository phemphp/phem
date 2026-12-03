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

use Phem\Binding\PropBinder;
use Phem\Dom\Attributes;
use Phem\Slot;
use Twig\Template;

/**
 * Renders a template component: plain Twig, with no fiber and no PHP call.
 */
final class TemplateComponentRenderer
{
    public function __construct(private readonly PropBinder $props = new PropBinder())
    {
    }

    /**
     * With children or slots, $template is the embedded template of the caller, and its
     * blocks are the slots.
     *
     * @param array<string, mixed>   $props
     * @param array<string, mixed>   $caller the Twig context of the caller (for slots)
     * @param list<string>           $slots  the slots that the caller gives
     * @param (\Closure(): int)|null $pass   the render pass now (see Phem\Slot)
     * @param (\Closure(\Closure(): string): string)|null $within renders the content of a slot (see Renderer::slot())
     */
    public function render(Template $template, string $fqcn, array $props, mixed $key, array $caller, array $slots = [], ?\Closure $pass = null, ?\Closure $within = null): string
    {
        $given = [];
        foreach ($slots as $name) {
            $block = static fn (): string => $template->renderBlock($name, ['_phem_caller' => $caller]);
            $given[$name] = new Slot(null !== $within ? static fn (): string => $within($block) : $block, $pass);
        }

        $vars = $this->props->templateContext($fqcn, $props, $given);
        $vars['_phem_caller'] = $caller;
        $parent = [] !== $slots ? $template->getParent($vars) : false;
        $html = ($parent ?: $template)->render($vars);

        return null === $key ? $html : Attributes::keyed($html, (string) $key);
    }
}
