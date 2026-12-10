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

namespace Phem\Tests\Test\Internal;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Phem\Handler\ObjectIdentifier;
use Phem\Path\EntityFinder;
use Phem\Test\Internal\EntityProps;
use Phem\Tests\Fixtures\Shop\ShopTag;
use PHPUnit\Framework\TestCase;

final class EntityPropsTest extends TestCase
{
    public function testAnEntityPropIsFoundAgain(): void
    {
        $found = self::tag(1);
        $props = self::props([1 => $found])->reload(['tag' => self::tag(1), 'title' => 'Tags']);

        self::assertSame(['tag' => $found, 'title' => 'Tags'], $props);
    }

    public function testAnEntityInAListPropIsFoundAgain(): void
    {
        $one = self::tag(1);
        $two = self::tag(2);
        $props = self::props([1 => $one, 2 => $two])->reload(['tags' => [self::tag(1), self::tag(2)]]);

        self::assertSame(['tags' => [$one, $two]], $props);
    }

    public function testAnEntityInACollectionPropIsFoundAgain(): void
    {
        $one = self::tag(1);
        $new = self::tag(null);
        $props = self::props([1 => $one])->reload(['tags' => new ArrayCollection(['a' => self::tag(1), 'b' => $new])]);

        self::assertInstanceOf(Collection::class, $props['tags']);
        self::assertSame(['a' => $one, 'b' => $new], $props['tags']->toArray());
    }

    public function testAValueThatIsNotAnEntityStays(): void
    {
        $value = new \stdClass();
        $new = self::tag(null);
        $props = ['value' => $value, 'count' => 3, 'new' => $new];

        self::assertSame($props, self::props([])->reload($props));
    }

    public function testAnEntityThatIsNotFoundStays(): void
    {
        $tag = self::tag(1);

        self::assertSame(['tag' => $tag], self::props([])->reload(['tag' => $tag]));
    }

    public function testAnObjectThatTheFinderDoesNotSupportStays(): void
    {
        // The identifier knows the object, but the finder does not (an app with its own identifier).
        $identifier = new class implements ObjectIdentifier {
            public function identify(object $value): array
            {
                return ['id' => 1];
            }
        };
        $value = new \stdClass();
        $props = new EntityProps($identifier, self::finder([1 => self::tag(1)]));

        self::assertSame(['value' => $value], $props->reload(['value' => $value]));
    }

    public function testNoIdentifierOrNoFinderKeepsTheProps(): void
    {
        $props = ['tag' => self::tag(1)];

        self::assertSame($props, new EntityProps()->reload($props));
        self::assertSame($props, new EntityProps(self::identifier())->reload($props));
        self::assertSame($props, new EntityProps(finder: self::finder([1 => self::tag(1)]))->reload($props));
    }

    /**
     * @param array<int, object> $entities
     */
    private static function props(array $entities): EntityProps
    {
        return new EntityProps(self::identifier(), self::finder($entities));
    }

    private static function identifier(): ObjectIdentifier
    {
        return new class implements ObjectIdentifier {
            public function identify(object $value): ?array
            {
                return $value instanceof ShopTag ? ['id' => $value->id] : null;
            }
        };
    }

    /**
     * @param array<int, object> $entities
     */
    private static function finder(array $entities): EntityFinder
    {
        return new class($entities) implements EntityFinder {
            /**
             * @param array<int, object> $entities
             */
            public function __construct(private readonly array $entities)
            {
            }

            public function supports(string $class): bool
            {
                return ShopTag::class === $class;
            }

            public function find(string $class, mixed $id): ?object
            {
                return \is_array($id) && \is_int($id['id'] ?? null) ? $this->entities[$id['id']] ?? null : null;
            }
        };
    }

    private static function tag(?int $id): ShopTag
    {
        $tag = new ShopTag();
        $tag->id = $id;

        return $tag;
    }
}
