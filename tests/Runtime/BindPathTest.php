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

use Phem\State\BindPath;
use Phem\Tests\Fixtures\Size;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The path of a bound field in a #[State] property.
 */
final class BindPathTest extends TestCase
{
    public function testTheKeysOfAPathArePhpKeys(): void
    {
        self::assertSame([], self::keys('rows', []));
        self::assertSame([1, 'name'], self::keys('rows', ['1', 'name']));
        self::assertSame(['address', 'city'], self::keys('contact', ['address', 'city']), 'the properties of objects');
        self::assertSame(['tags', 0], self::keys('contact', ['tags', 0]), 'an array in an object');
    }

    /** @param list<mixed> $path */
    #[DataProvider('wrongPaths')]
    public function testAPathWithNoValueThrows(string $property, array $path, string $message): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        self::keys($property, $path);
    }

    /** @return iterable<string, array{string, list<mixed>, string}> */
    public static function wrongPaths(): iterable
    {
        yield 'a key that the array does not have' => ['rows', [1, 'email'], 'binds a value of the #[State] property "App\Ui\Form::$rows", but it has no key [1]["email"].'];
        yield 'a key of a text' => ['rows', [1, 'name', 'first'], 'it has no key [1]["name"]["first"].'];
        yield 'a key that is not a key' => ['rows', [null], 'it has no key [null].'];
        yield 'a property that the object does not have' => ['contact', ['phone'], 'but its '.BoundContact::class.' object has no property "phone".'];
        yield 'an enum' => ['contact', ['size', 'value'], 'the value at "contact.size" is the enum '.Size::class.'. Bind the enum itself: `phem:bind={{ contact.size }}`.'];
        yield 'an object in an array' => ['contacts', [0, 'address'], 'the value at "contacts.0" is a '.BoundContact::class.' object. A path goes into an object only in a property whose type is a class'];
    }

    /**
     * @param list<mixed> $path
     *
     * @return list<int|string>
     */
    private static function keys(string $property, array $path): array
    {
        return BindPath::keys(new BoundForm(), $property, $path, 'App\Ui\Form');
    }
}

final class BoundForm
{
    /** @var list<array{name: string}> */
    public array $rows = [['name' => 'Ada'], ['name' => 'Grace']];
    public BoundContact $contact;
    /** @var list<BoundContact> */
    public array $contacts;

    public function __construct()
    {
        $this->contact = new BoundContact(new BoundAddress());
        $this->contacts = [$this->contact];
    }
}

final class BoundContact
{
    /** @var list<string> */
    public array $tags = ['a'];
    public Size $size = Size::Small;

    public function __construct(public BoundAddress $address)
    {
    }
}

final class BoundAddress
{
    public string $city = '';
}
