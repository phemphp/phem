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

use Phem\Attribute\Component;
use Phem\Attribute\Page;
use Phem\Metadata\ComponentMetadata;
use PHPUnit\Framework\TestCase;

final class ComponentMetadataTest extends TestCase
{
    public function testReplacesIsTheComponentInTheAttribute(): void
    {
        $metadata = new ComponentMetadata();

        self::assertSame('Acme\\Ui\\Button', $metadata->replaces((new #[Component(replaces: 'Acme\\Ui\\Button')] class {})::class));
        self::assertSame('Acme\\Ui\\Button', $metadata->replaces((new #[Component('\\Acme\\Ui\\Button')] class {})::class), 'a positional argument, with a leading backslash');
        self::assertNull($metadata->replaces((new #[Component(replaces: null)] class {})::class));
        self::assertNull($metadata->replaces((new #[Component] class {})::class));
        self::assertNull($metadata->replaces((new class {})::class), 'not a component');
        self::assertNull($metadata->replaces('App\\Missing'));
    }

    public function testPersistentIsTheOptionOfTheAttribute(): void
    {
        $metadata = new ComponentMetadata();

        self::assertTrue($metadata->persistent((new #[Component(persistent: true)] class {})::class));
        self::assertFalse($metadata->persistent((new #[Component(persistent: false)] class {})::class));
        self::assertFalse($metadata->persistent((new #[Component] class {})::class));
        self::assertFalse($metadata->persistent((new #[Component(persistent: true), Page('/persistent')] class {})::class), 'a page');
        self::assertFalse($metadata->persistent((new class {})::class), 'not a component');
        self::assertFalse($metadata->persistent('App\\Missing'));
    }

    public function testAnAbstractClassIsNotAComponent(): void
    {
        $metadata = new ComponentMetadata();

        self::assertFalse($metadata->isComponent(AbstractComponent::class), 'its children declare #[Component]');
        self::assertTrue($metadata->isComponent(ConcreteComponent::class));
    }
}

#[Component]
abstract class AbstractComponent
{
}

#[Component]
final class ConcreteComponent extends AbstractComponent
{
}
