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

namespace Phem\Tests\Runtime;

use Phem\DependencyInjection\LoginCheckPathPass;
use Phem\Routing\LoginCheckPaths;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class LoginCheckPathPassTest extends TestCase
{
    public function testTheCheckPathOfEachLoginOfTheFirewalls(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('app.check_path', '/login');
        $container->register(LoginCheckPathPass::ID, LoginCheckPaths::class)->setArgument('$logins', []);

        // As SecurityBundle makes them: an abstract parent, and a child for each firewall.
        $container->register('security.authenticator.form_login')->setArguments([null, null, null, null, []])->setAbstract(true);
        $container->setDefinition('security.authenticator.form_login.main', new ChildDefinition('security.authenticator.form_login'))
            ->replaceArgument(4, ['check_path' => '%app.check_path%', 'post_only' => true, 'form_only' => true]);
        $container->setDefinition('security.authenticator.json_login.api', new ChildDefinition('security.authenticator.json_login'))
            ->replaceArgument(4, ['check_path' => 'api_login']);

        (new LoginCheckPathPass())->process($container);

        self::assertSame([
            ['firewall' => 'main', 'login' => 'form_login', 'check_path' => '/login', 'form_only' => true],
            ['firewall' => 'api', 'login' => 'json_login', 'check_path' => 'api_login', 'form_only' => false],
        ], $container->getDefinition(LoginCheckPathPass::ID)->getArgument('$logins'));
    }

    public function testNoServiceNoCheck(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('security.authenticator.form_login.main', new ChildDefinition('security.authenticator.form_login'))
            ->replaceArgument(4, ['check_path' => '/login']);

        (new LoginCheckPathPass())->process($container);

        self::assertFalse($container->hasDefinition(LoginCheckPathPass::ID));
    }
}
