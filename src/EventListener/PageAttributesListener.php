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

use Phem\Attribute\Cache as PhemCache;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gives the attributes of a page component (a class or a function) to the controller of its
 * requests: `#[Cache]`, `#[RateLimit]` and the other controller attributes of Symfony apply to
 * the page and to its events. PageIsGrantedListener checks `#[IsGranted]`: its subject can be a
 * #[Path] prop of the page, which is not an argument of the controller.
 *
 * The `#[Cache]` of Symfony is refused in two cases:
 *
 * - For a shared cache (`public: true`, `smaxage` or `target`, with no `noStore: true`, E070): it
 *   skips the checks of the `#[Cache]` of Phem, and the state of the page stays bound to the
 *   session cookie, so a shared cache would serve the state of one visitor to the next one.
 * - Next to the `#[Cache]` of Phem (E071): Phem sets the whole `Cache-Control` header, so the
 *   directives of Symfony would be lost.
 *
 * In debug mode the page throws, and in production the controller does not get the attribute,
 * and the logger gets an error.
 */
final class PageAttributesListener
{
    /**
     * The attributes of each page, and the message of a refused `#[Cache]` of Symfony.
     *
     * @var array<string, array{attributes: array<class-string, list<object>>, refused: string|null}>
     */
    private array $pages = [];

    public function __construct(
        private readonly bool $debug = false,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @throws \LogicException in debug mode, when the page has the #[Cache] of Symfony for a shared cache
     */
    public function onKernelController(ControllerEvent $event): void
    {
        $page = $event->getRequest()->attributes->get('_phem_page');
        if (!\is_string($page) || '' === $page) {
            return;
        }

        ['attributes' => $own, 'refused' => $refused] = $this->page($page);
        if (null !== $refused) {
            $this->refuse($refused);
        }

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
     * @return array{attributes: array<class-string, list<object>>, refused: string|null}
     */
    private function page(string $page): array
    {
        if (isset($this->pages[$page])) {
            return $this->pages[$page];
        }

        $reflection = match (true) {
            class_exists($page) => new \ReflectionClass($page),
            \function_exists($page) => new \ReflectionFunction($page),
            default => null,
        };
        if (null === $reflection) {
            return $this->pages[$page] = ['attributes' => [], 'refused' => null];
        }

        $out = [];
        $refused = null;
        $phemCache = [] !== $reflection->getAttributes(PhemCache::class);
        foreach ($reflection->getAttributes() as $attribute) {
            $class = $attribute->getName();
            if (!class_exists($class) || is_a($class, Route::class, true) || is_a($class, IsGranted::class, true)) {
                continue;
            }

            $instance = $attribute->newInstance();
            if ($instance instanceof Cache && ($phemCache || self::isShared($instance))) {
                $refused = $phemCache
                    ? \sprintf('The page "%s" has the #[Cache] of Phem and the #[Cache] of Symfony: Phem sets the whole Cache-Control header, so the directives of Symfony would be lost. Keep one of them.', $page)
                    : \sprintf('The page "%s" has the #[Cache] of Symfony for a shared cache ("public: true", "smaxage" or "target"): a shared cache would keep the state of one visitor and serve it to the next one. Use the #[Cache] of Phem (Phem\\Attribute\\Cache), which checks the page first, or keep the private directives only (maxage, etag, lastModified, vary).', $page);

                continue;
            }

            $out[$class][] = $instance;
        }

        return $this->pages[$page] = ['attributes' => $out, 'refused' => $refused];
    }

    /**
     * Whether the #[Cache] of Symfony lets a shared cache keep the response: `public: true`, an
     * `smaxage`, or a `target` (`CDN-Cache-Control`). `noStore: true` supersedes them.
     */
    private static function isShared(Cache $cache): bool
    {
        if (true === $cache->noStore) {
            return false;
        }

        // @phpstan-ignore nullCoalesce.property (Symfony 7.4 to 8.1 have no $target)
        return true === $cache->public || null !== $cache->smaxage || [] !== ($cache->target ?? []);
    }

    private function refuse(string $message): void
    {
        if ($this->debug) {
            throw new \LogicException($message);
        }

        $this->logger?->error($message);
    }
}
