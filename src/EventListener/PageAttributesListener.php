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

namespace Phem\EventListener;

use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gives the attributes of a page component (a class or a function) to the controller of its
 * requests: `#[Cache]`, `#[RateLimit]` and the other controller attributes of Symfony apply to
 * the page and to its events. PageIsGrantedListener checks `#[IsGranted]`: its subject can be a
 * #[Path] prop of the page, which is not an argument of the controller.
 */
final class PageAttributesListener
{
    /**
     * @var array<string, array<class-string, list<object>>>
     */
    private array $attributes = [];

    public function onKernelController(ControllerEvent $event): void
    {
        $page = $event->getRequest()->attributes->get('_phem_page');
        if (!\is_string($page) || '' === $page) {
            return;
        }

        $own = $this->attributesOf($page);
        if (Kernel::VERSION_ID >= 80100) {
            // Symfony 8.1 takes a flat list of attributes.
            $event->setController($event->getController(), [...array_merge(...array_values($own)), ...$event->getAttributes('*')]);

            return;
        }

        $attributes = $event->getAttributes();
        foreach ($own as $class => $instances) {
            $attributes[$class] = [...$instances, ...($attributes[$class] ?? [])];
        }

        // @phpstan-ignore argument.type (Symfony 7.4 and 8.0 take the attributes grouped by class)
        $event->setController($event->getController(), $attributes);
    }

    /**
     * @return array<class-string, list<object>>
     */
    private function attributesOf(string $page): array
    {
        if (isset($this->attributes[$page])) {
            return $this->attributes[$page];
        }

        $reflection = match (true) {
            class_exists($page) => new \ReflectionClass($page),
            \function_exists($page) => new \ReflectionFunction($page),
            default => null,
        };
        if (null === $reflection) {
            return $this->attributes[$page] = [];
        }

        $out = [];
        foreach ($reflection->getAttributes() as $attribute) {
            $class = $attribute->getName();
            if (!class_exists($class) || is_a($class, Route::class, true) || is_a($class, IsGranted::class, true)) {
                continue;
            }

            $out[$class][] = $attribute->newInstance();
        }

        return $this->attributes[$page] = $out;
    }
}
