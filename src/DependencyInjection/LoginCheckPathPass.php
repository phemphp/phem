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

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Gives the `check_path` of each `form_login` and `json_login` of the firewalls to
 * Phem\Routing\LoginCheckPaths, which checks it against the page routes. SecurityBundle makes one
 * authenticator service for each login of a firewall: `security.authenticator.form_login.main`,
 * with its options as the fifth argument.
 */
final class LoginCheckPathPass implements CompilerPassInterface
{
    public const ID = 'phem.login_check_paths';

    private const LOGINS = ['form_login', 'json_login'];

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::ID)) {
            return;
        }

        $logins = [];
        foreach ($container->getDefinitions() as $id => $definition) {
            foreach (self::LOGINS as $login) {
                $prefix = 'security.authenticator.'.$login.'.';
                if (!str_starts_with($id, $prefix) || $definition->isAbstract()) {
                    continue;
                }

                $options = $container->getParameterBag()->resolveValue($definition->getArgument(4));
                if (!\is_array($options) || !\is_string($options['check_path'] ?? null)) {
                    continue;
                }

                $logins[] = [
                    'firewall' => substr($id, \strlen($prefix)),
                    'login' => $login,
                    'check_path' => $options['check_path'],
                    'form_only' => (bool) ($options['form_only'] ?? false),
                ];
            }
        }

        $container->getDefinition(self::ID)->replaceArgument('$logins', $logins);
    }
}
