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

namespace Phem\Tests\Argument;

use Phem\Argument\CallableArguments;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\ServiceValueResolver;

/**
 * The Symfony ServiceValueResolver finds the services of a method by the class of the object,
 * also for a method that the class inherits.
 */
final class CallableArgumentsTest extends TestCase
{
    public function testAnInheritedMethodGetsTheServicesOfTheClassOfTheObject(): void
    {
        $component = new InheritingComponent();

        self::assertSame([$this->greeter()], $this->arguments()->of($component->mount(...)));
        self::assertSame([$this->greeter()], $this->arguments()->of($component->greet(...)), 'an inherited handler');
    }

    private function arguments(): CallableArguments
    {
        $services = new ServiceLocator([
            InheritingComponent::class.'::mount' => fn (): ServiceLocator => new ServiceLocator(['greeter' => $this->greeter(...)]),
            InheritingComponent::class.'::greet' => fn (): ServiceLocator => new ServiceLocator(['greeter' => $this->greeter(...)]),
        ]);

        return new CallableArguments(new ArgumentResolver(null, [new ServiceValueResolver($services)]));
    }

    private function greeter(): \stdClass
    {
        static $greeter = new \stdClass();

        return $greeter;
    }
}

abstract class ParentComponent
{
    public function mount(\stdClass $greeter): void
    {
    }

    public function greet(\stdClass $greeter): void
    {
    }
}

final class InheritingComponent extends ParentComponent
{
}
