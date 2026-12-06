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

use Phem\Argument\CallableArguments;
use Phem\Manifest\ComponentDefinition;
use Phem\Manifest\ComponentKind;
use Phem\Manifest\Manifest;
use Phem\Metadata\IdMetadata;
use Phem\RedirectTo;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Renders a function page or an error page: a call with the arguments of a Symfony controller
 * (see CallableArguments).
 */
final class FunctionPageRenderer implements ComponentRenderer
{
    /**
     * @var array<string, int>|null
     */
    private ?array $pages = null;

    public function __construct(
        private readonly Manifest $manifest,
        private readonly CallableArguments $arguments = new CallableArguments(),
        private readonly ?RequestStack $requests = null,
        private readonly IdMetadata $ids = new IdMetadata(),
    ) {
    }

    public function supports(ComponentDefinition $definition): bool
    {
        $this->pages ??= array_flip([...$this->manifest->pages(), ...$this->manifest->errorPages()]);

        return (ComponentKind::FunctionComponent === $definition->kind || ComponentKind::TemplateComponent === $definition->kind)
            && isset($this->pages[$definition->fqcn]);
    }

    public function render(Fiber $fiber, array $slots): mixed
    {
        $function = $fiber->fqcn;
        if (!\is_callable($function)) {
            throw new \LogicException(\sprintf('The function page "%s" is not loaded. Run `phemc build` again.', $function));
        }

        // A page renders once in its document: it can write its ids.
        if ([] !== $this->ids->parameters($function)) {
            throw new \LogicException(\sprintf('The function page "%s" has an #[Id] parameter, but a page gets no stable id: write the ids in its markup, or move the markup to a component.', $function));
        }

        $result = $function(...$this->arguments->of($function, $this->requests?->getCurrentRequest(), path: $fiber->props));
        if ($result instanceof RedirectTo) {
            if (\in_array($function, $this->manifest->errorPages(), true)) {
                throw new \LogicException(\sprintf('The error page "%s" returns a RedirectTo, but an error page cannot redirect: it renders for the URL that failed. Return its markup.', $function));
            }

            throw new PageRedirect($result, $function);
        }

        return $result;
    }
}
