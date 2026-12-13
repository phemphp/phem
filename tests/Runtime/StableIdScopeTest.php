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

use Phem\Rendering\Renderer;
use PHPUnit\Framework\TestCase;
use Twig\Environment;

/**
 * The stable ids of the trees outside a page: a Twig template and a push (see
 * Phem\Rendering\StableIds).
 */
final class StableIdScopeTest extends TestCase
{
    use FixtureApp;

    private const string ID = '/ id="(phem-[0-9a-f]{12})"/';

    public function testTwoComponentsInATwigTemplateGetDifferentIds(): void
    {
        $twig = $this->service('twig', Environment::class);
        $html = $twig->createTemplate("{% phem_component 'App\\\\Ui\\\\Ids\\\\Hint' with {text: 'a'} %}{% phem_component 'App\\\\Ui\\\\Ids\\\\Hint' with {text: 'b'} %}")->render();

        self::assertSame(2, preg_match_all(self::ID, $html, $m));
        self::assertNotSame($m[1][0], $m[1][1]);
    }

    public function testTwoPushesGetDifferentIds(): void
    {
        $renderer = $this->service('phem.renderer', Renderer::class);

        self::assertSame(1, preg_match(self::ID, $renderer->detached(\App\Ui\Ids\PushedHint()), $first));
        self::assertSame(1, preg_match(self::ID, $renderer->detached(\App\Ui\Ids\PushedHint()), $second));
        self::assertNotSame($first[1], $second[1]);
    }

    public function testAPushThatChangesItsTargetInPlaceKeepsItsIds(): void
    {
        $renderer = $this->service('phem.renderer', Renderer::class);

        self::assertSame(1, preg_match(self::ID, $renderer->detached(\App\Ui\Ids\PushedHint(), 'push:#hint'), $first));
        self::assertSame(1, preg_match(self::ID, $renderer->detached(\App\Ui\Ids\PushedHint(), 'push:#hint'), $second));
        self::assertSame($first[1], $second[1]);
    }
}
