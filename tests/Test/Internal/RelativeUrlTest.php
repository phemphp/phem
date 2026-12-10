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

use Phem\Test\Internal\RelativeUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RelativeUrlTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function urls(): iterable
    {
        yield 'no page' => ['', 'about', 'about'];
        yield 'absolute' => ['https://shop.example/a/b?x=1', 'http://other.example/c', 'http://other.example/c'];
        yield 'other scheme' => ['https://shop.example/a', 'mailto:ada@example.com', 'mailto:ada@example.com'];
        yield 'scheme relative' => ['https://shop.example/a', '//cdn.example/c', 'https://cdn.example/c'];
        yield 'absolute path' => ['https://shop.example:8080/a/b?x=1', '/c?y=2', 'https://shop.example:8080/c?y=2'];
        yield 'absolute path of a path page' => ['/a/b', '/c', '/c'];
        yield 'query' => ['https://shop.example/a/b?x=1#f', '?y=2', 'https://shop.example/a/b?y=2'];
        yield 'fragment' => ['https://shop.example/a/b?x=1', '#top', 'https://shop.example/a/b?x=1'];
        yield 'empty' => ['https://shop.example/a/b?x=1', '', 'https://shop.example/a/b?x=1'];
        yield 'relative path' => ['https://shop.example/a/b?x=1', 'c/d', 'https://shop.example/a/c/d'];
        yield 'relative path of a path page' => ['/plain', 'plain/results', '/plain/results'];
        yield 'parent segment' => ['https://shop.example/a/b/form', '../login?x=1#f', 'https://shop.example/a/login?x=1#f'];
        yield 'dot segment' => ['https://shop.example/a/b', './c', 'https://shop.example/a/c'];
        yield 'parent segment above the root' => ['https://shop.example/a', '/../../c', 'https://shop.example/c'];
        yield 'trailing parent segment' => ['https://shop.example/a/b/c', '..', 'https://shop.example/a/'];
        yield 'dots in the query stay' => ['https://shop.example/a', '/b?next=../c', 'https://shop.example/b?next=../c'];
    }

    #[DataProvider('urls')]
    public function testAUrlResolvesAsALinkOfThePage(string $from, string $uri, string $expected): void
    {
        self::assertSame($expected, RelativeUrl::resolve($from, $uri));
    }

    public function testTheOriginOfAUrl(): void
    {
        self::assertSame('https://app.test:8443', RelativeUrl::origin('https://app.test:8443/login?x=1'));
        self::assertSame('http://localhost', RelativeUrl::origin('http://localhost/'));
        self::assertSame('', RelativeUrl::origin('/login'), 'a path has no origin');
    }
}
