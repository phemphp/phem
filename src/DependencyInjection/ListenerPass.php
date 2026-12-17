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

namespace Phem\DependencyInjection;

use Phem\Listener\ListenerMetadata;
use Phem\Manifest\Manifest;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Checks the #[On] of the components of the phemc manifest, so a wrong one fails when the
 * container builds, and adds the middleware that hears the messages (see Phem\Listener\HeardEvents)
 * to each Messenger bus. It runs before MessengerPass, which reads the middleware of the buses.
 * The bus has it also with no #[On] yet: a new #[On] does not need a new container.
 */
final class ListenerPass implements CompilerPassInterface
{
    /**
     * The service of Phem\Listener\HeardMessagesMiddleware. Its class is not loaded here: it
     * needs symfony/messenger.
     */
    public const MIDDLEWARE = 'phem.messenger.heard_messages';

    /**
     * The middleware of a bus that keeps the messages with a DispatchAfterCurrentBusStamp until
     * the message of the bus ran: the middleware of Phem goes after it.
     */
    private const AFTER = 'dispatch_after_current_bus';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('phem.heard_events')) {
            return;
        }

        $buildDir = $container->getParameterBag()->resolveValue($container->getParameter('phem.build_dir'));
        $manifest = new Manifest($buildDir);
        if ($manifest->exists()) {
            $metadata = new ListenerMetadata();
            foreach ($manifest->components() as $def) {
                $metadata->of($def->fqcn);
            }
        }

        if (!$container->hasDefinition(self::MIDDLEWARE)) {
            return;
        }

        foreach (array_keys($container->findTaggedServiceIds('messenger.bus')) as $bus) {
            if ($container->hasParameter($parameter = $bus.'.middleware')) {
                $container->setParameter($parameter, self::withHeard((array) $container->getParameter($parameter)));
            }
        }
    }

    /**
     * The middleware of a bus with the one of Phem after `dispatch_after_current_bus`, or first
     * when the bus has no default middleware.
     *
     * @param array<array-key, mixed> $middleware
     *
     * @return list<mixed>
     */
    private static function withHeard(array $middleware): array
    {
        $middleware = array_values($middleware);

        $at = 0;
        foreach ($middleware as $i => $item) {
            $id = \is_array($item) ? $item['id'] ?? null : null;
            if (self::MIDDLEWARE === $id) {
                return $middleware;
            }

            if (self::AFTER === $id || 'traceable' === $id) {
                $at = $i + 1;
            }
        }

        array_splice($middleware, $at, 0, [['id' => self::MIDDLEWARE]]);

        return $middleware;
    }
}
