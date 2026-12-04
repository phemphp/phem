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

use Phem\DependencyInjection\TailwindClassMap;
use Phem\DependencyInjection\TailwindTheme;
use Phem\Dom\TailwindClassMerger;
use Phem\Dom\TailwindMerge\TailwindMerge;
use Phem\Dom\UniqueClassMerger;
use Phem\PhemBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class ClassMergerConfigTest extends TestCase
{
    private const UI_THEME = __DIR__.'/../../assets/ui/theme.css';

    public function testTheDefaultMergerIsTheTailwindMergerWithTheThemeOfTheComponents(): void
    {
        $container = self::load([]);

        self::assertSame('phem.class_merger.tailwind', (string) $container->getAlias('phem.class_merger'));
        self::assertSame(TailwindClassMerger::class, $container->getDefinition('phem.class_merger.tailwind')->getClass());
        self::assertEquals(new Reference('phem.class_merger'), $container->getDefinition('phem.class_attribute')->getArgument(0));

        $tailwind = $container->getDefinition('phem.class_merger.tailwind.merge');
        self::assertSame(TailwindMerge::class, $tailwind->getClass());
        self::assertSame(['theme' => self::uiTheme()], $tailwind->getArgument(0));
        self::assertNull($tailwind->getArgument(1));

        $resources = array_map(strval(...), $container->getResources());
        self::assertContains(realpath(self::UI_THEME), $resources, 'a change of the theme rebuilds the container');
    }

    public function testTheThemeOfTheComponentsHasTheirTokens(): void
    {
        $theme = self::uiTheme();

        self::assertContains('control', $theme['radius']);
        self::assertContains('popup', $theme['shadow']);
    }

    public function testTheTailwindMergerTakesItsOptions(): void
    {
        $container = self::load(['class_merger' => ['tailwind' => ['prefix' => 'tw', 'cache' => 'app.psr16_cache']]]);

        $tailwind = $container->getDefinition('phem.class_merger.tailwind.merge');
        self::assertSame(['prefix' => 'tw', 'theme' => self::uiTheme()], $tailwind->getArgument(0));
        self::assertEquals(new Reference('app.psr16_cache'), $tailwind->getArgument(1));
    }

    public function testADisabledTailwindMergerRemovesTheDuplicatesOnly(): void
    {
        $container = self::load(['class_merger' => ['tailwind' => false]]);

        self::assertSame('phem.class_merger.unique', (string) $container->getAlias('phem.class_merger'));
        self::assertSame(UniqueClassMerger::class, $container->getDefinition('phem.class_merger.unique')->getClass());
        self::assertFalse($container->hasDefinition('phem.class_merger.tailwind.merge'));
    }

    public function testTheTailwindMergerTakesTheTheme(): void
    {
        $container = self::load(['class_merger' => ['tailwind' => ['theme' => ['text' => ['caption', 'price-lg'], 'font-weight' => ['heavy']]]]]);

        self::assertSame(['theme' => [...self::uiTheme(), 'text' => ['caption', 'price-lg'], 'font-weight' => ['heavy']]], $container->getDefinition('phem.class_merger.tailwind.merge')->getArgument(0), 'the names of the configuration replace the names of the theme');
    }

    public function testTheTailwindMergerReadsTheThemeOfTheCss(): void
    {
        $css = __DIR__.'/../Fixtures/tailwind/app.css';
        $container = self::load(['class_merger' => ['tailwind' => ['prefix' => 'tw', 'css' => $css, 'theme' => ['text' => ['label'], 'spacing' => []]]]]);

        self::assertSame(['prefix' => 'tw', 'theme' => [
            'font-weight' => ['heavy'],
            'text' => ['label'],
            'text-shadow' => ['glow'],
            'animate' => ['wiggle'],
            'radius' => ['card'],
        ]], $container->getDefinition('phem.class_merger.tailwind.merge')->getArgument(0), 'the names of the configuration replace the names of the CSS, and an empty list removes them');

        $resources = array_map(strval(...), $container->getResources());
        self::assertContains(realpath($css), $resources, 'a change of the CSS rebuilds the container');
        self::assertContains(realpath(__DIR__.'/../Fixtures/tailwind/theme.css'), $resources, 'a change of an import rebuilds the container');
    }

    public function testTheCssOfTheTailwindMergerMustExist(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid configuration for path "phem.class_merger.tailwind.css": The CSS file "assets/styles/missing.css" does not exist.');

        self::load(['class_merger' => ['tailwind' => ['css' => 'assets/styles/missing.css']]]);
    }

    public function testAnUnknownThemeKey(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The theme key "txt" is not a key of tailwind-merge.');

        self::load(['class_merger' => ['tailwind' => ['theme' => ['txt' => ['caption']]]]]);
    }

    public function testTheMergerOfTheApplication(): void
    {
        $container = self::load(['class_merger' => ['service' => 'app.class_merger']]);

        self::assertSame('app.class_merger', (string) $container->getAlias('phem.class_merger'));
    }

    public function testTheMergerOfTheApplicationReplacesTheTailwindMerger(): void
    {
        $container = self::load(['class_merger' => ['service' => 'app.class_merger']]);

        self::assertSame('app.class_merger', (string) $container->getAlias('phem.class_merger'));
        self::assertFalse($container->hasDefinition('phem.class_merger.tailwind.merge'));
    }

    public function testTheMergerOfTheApplicationAndTheOptionsOfTheTailwindMerger(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Configure phem.class_merger.service or the options of phem.class_merger.tailwind, not both.');

        self::load(['class_merger' => ['tailwind' => ['prefix' => 'tw'], 'service' => 'app.class_merger']]);
    }

    public function testTheContainerHasTheClassMapOfTheTheme(): void
    {
        $tailwind = self::load([])->getDefinition('phem.class_merger.tailwind.merge');

        self::assertEquals(TailwindClassMap::compile(self::uiTheme()), $tailwind->getArgument(2));
        self::assertSame('rounded', $tailwind->getArgument(2)['literals']['rounded-control'] ?? null, 'a name of the theme is in the class map');
        self::assertNull(self::load(['class_merger' => ['tailwind' => ['css' => __DIR__.'/../Fixtures/tailwind/empty.css']]])->getDefinition('phem.class_merger.tailwind.merge')->getArgument(2), 'no theme: TailwindMerge uses its own precompiled class map');
    }

    /**
     * @return array<string, list<string>>
     */
    private static function uiTheme(): array
    {
        return TailwindTheme::fromCss(self::UI_THEME)->names;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', []);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $extension = (new PhemBundle())->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
