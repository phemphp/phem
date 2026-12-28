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

namespace Phem\Metadata;

use Phem\Attribute\Component;
use Phem\Attribute\Page;

/**
 * The #[Component] attribute of a class or a function.
 */
final class ComponentMetadata
{
    /**
     * @var array<string, bool>
     */
    private array $components = [];

    /**
     * @var array<string, string|null>
     */
    private array $replaces = [];

    /**
     * @var array<string, bool>
     */
    private array $persistents = [];

    /**
     * Whether a name is a component that is not a page: it has #[Component] and no #[Page]. An
     * abstract class is not a component.
     */
    public function isComponent(string $name): bool
    {
        if (isset($this->components[$name])) {
            return $this->components[$name];
        }

        $reflection = ReflectedName::of($name);
        if (null === $reflection || ($reflection instanceof \ReflectionClass && $reflection->isAbstract())) {
            return $this->components[$name] = false;
        }

        return $this->components[$name] = [] !== $reflection->getAttributes(Component::class) && [] === $reflection->getAttributes(Page::class);
    }

    /**
     * The component that a component replaces (`#[Component(replaces: ...)]`), or null.
     */
    public function replaces(string $name): ?string
    {
        if (\array_key_exists($name, $this->replaces)) {
            return $this->replaces[$name];
        }

        $attribute = ReflectedName::of($name)?->getAttributes(Component::class)[0] ?? null;
        $replaces = $attribute?->newInstance()->replaces;

        return $this->replaces[$name] = null !== $replaces ? ltrim($replaces, '\\') : null;
    }

    /**
     * Whether a component keeps its state and its element between the visits of pages that
     * render it (`#[Component(persistent: true)]`). A page is never persistent.
     */
    public function persistent(string $name): bool
    {
        if (isset($this->persistents[$name])) {
            return $this->persistents[$name];
        }

        if (!$this->isComponent($name)) {
            return $this->persistents[$name] = false;
        }

        $attribute = ReflectedName::of($name)?->getAttributes(Component::class)[0] ?? null;

        return $this->persistents[$name] = true === $attribute?->newInstance()->persistent;
    }
}
