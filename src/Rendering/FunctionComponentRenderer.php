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
use Phem\Manifest\ComponentDefinition;
use Phem\Manifest\ComponentKind;

/**
 * Renders a function component: a call with the props (and slots), the contexts (see
 * ContextResolver) and the stable ids (see StableIds) as named arguments.
 */
final class FunctionComponentRenderer implements ComponentRenderer
{
    public function __construct(
        private readonly PropBinder $props = new PropBinder(),
        private readonly ContextResolver $contexts = new ContextResolver(),
        private readonly StableIds $ids = new StableIds(),
    ) {
    }

    public function supports(ComponentDefinition $definition): bool
    {
        return ComponentKind::FunctionComponent === $definition->kind || ComponentKind::TemplateComponent === $definition->kind;
    }

    public function render(Fiber $fiber, array $slots): mixed
    {
        $function = $fiber->fqcn;
        if (!\is_callable($function)) {
            throw new \LogicException(\sprintf('The function component "%s" is not loaded. Run `phemc build` again.', $function));
        }

        // An `id` that the parent gives to the rest props wins over the stable id. A rest prop with
        // the name of a context gives way to the context: a named argument can come only once.
        $props = $this->props->arguments($function, $fiber->props, $slots);
        $ids = $this->ids->arguments($function, $fiber, $props);
        $contexts = $this->contexts->arguments($function, $fiber);

        return $function(...array_diff_key($props, $ids, $contexts), ...$contexts, ...$ids);
    }
}
