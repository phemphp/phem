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

use Phem\Cache\CachePurger;
use Phem\Cache\CacheTagsFormat;
use Phem\Cache\SouinCachePurger;
use Phem\DependencyInjection\CachePass;
use Phem\Tests\Fixtures\CachedComponent;
use Phem\Tests\Fixtures\ShopAlerts;
use Phem\Tests\Fixtures\ShopCachedAboutPage;
use Phem\Tests\Fixtures\ShopCachedMissingPage;
use Phem\Tests\Fixtures\ShopCachedNoAgePage;
use Phem\Tests\Fixtures\ShopCachedOrderPage;
use Phem\Tests\Fixtures\UnknownBroadcastEntity;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Filesystem\Filesystem;

require_once \dirname(__DIR__).'/Fixtures/EntityBroadcasting.php';
require_once \dirname(__DIR__).'/Fixtures/CachedPages.php';
require_once \dirname(__DIR__).'/Fixtures/InvalidBroadcasts.php';

final class CachePassTest extends TestCase
{
    private string $buildDir;

    protected function setUp(): void
    {
        $this->buildDir = sys_get_temp_dir().'/phem-cache-pass-'.bin2hex(random_bytes(4));
        mkdir($this->buildDir);
        file_put_contents($this->buildDir.'/autoload.php', '<?php');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->buildDir);
    }

    public function testThePassGivesTheCachedPagesAndTheComponentsWithEntities(): void
    {
        $container = $this->container([ShopAlerts::class => ['kind' => 'class']], [ShopCachedOrderPage::class => '', ShopCachedAboutPage::class => '']);

        new CachePass()->process($container);

        self::assertEqualsCanonicalizing([ShopCachedOrderPage::class, ShopCachedAboutPage::class, ShopAlerts::class], $container->getDefinition('phem.cache_targets')->getArgument('$names'));
        self::assertTrue($container->hasDefinition('phem.doctrine.cache_purge_listener'));
    }

    public function testThePassRemovesThePurgeWithNoCachedPage(): void
    {
        $container = $this->container([ShopAlerts::class => ['kind' => 'class']], []);

        new CachePass()->process($container);

        foreach (['phem.cache_targets', 'phem.cache_purge', 'phem.doctrine.cache_purge_listener', 'phem.listener.cache_purge_flush'] as $id) {
            self::assertFalse($container->hasDefinition($id), $id);
        }
    }

    public function testThePassRemovesThePurgeWithNoPurger(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->setParameter('phem.cache.purger', null);

        new CachePass()->process($container);

        self::assertFalse($container->hasDefinition('phem.cache_targets'));
        self::assertFalse($container->hasDefinition('phem.doctrine.cache_purge_listener'));
    }

    public function testACachedComponentFailsTheBuild(): void
    {
        $container = $this->container([CachedComponent::class => ['kind' => 'class']], []);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"'.CachedComponent::class.'" has #[Cache], but it is a component');

        new CachePass()->process($container);
    }

    public function testTheSouinPurgerNeedsSymfonyHttpClient(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->removeAlias('phem.cache.purger');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The page "'.ShopCachedOrderPage::class.'" has #[Cache], and the purger of the phem.cache.purger option is the Souin purger, which needs Symfony HttpClient: run "composer require symfony/http-client"');

        new CachePass()->process($container);
    }

    public function testTheSouinPurgerNeedsTheSurrogateKeyHeader(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->setParameter('phem.cache.tags_header', 'Cache-Tags');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('reads the cache tags of a response in the "Surrogate-Key" header, not in "Cache-Tags": set phem.cache.tags_header to "Surrogate-Key".');

        new CachePass()->process($container);
    }

    public function testTheSouinPurgerNeedsACommaBetweenTheTags(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->setParameter('phem.cache.tags_separator', ' ');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('reads the cache tags with ", " or "," between them: set phem.cache.tags_separator to ", ".');

        new CachePass()->process($container);
    }

    public function testAnotherPurgerTakesASpaceBetweenTheTags(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->setDefinition('app.cdn_purger', new Definition(\stdClass::class));
        $container->setAlias('phem.cache.purger', 'app.cdn_purger');
        $container->setParameter('phem.cache.purger', 'app.cdn_purger');
        $container->setParameter('phem.cache.tags_separator', ' ');

        new CachePass()->process($container);

        self::assertTrue($container->hasDefinition('phem.cache_targets'));
    }

    public function testAMaxAgeThatIsNotPositiveFailsTheBuild(): void
    {
        $container = $this->container([], [ShopCachedNoAgePage::class => '']);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "maxAge" argument of #[Cache] is the seconds that the shared cache keeps the page: give a number over 0, not 0.');

        new CachePass()->process($container);
    }

    public function testAClassOfOnThatDoesNotExistFailsTheBuild(): void
    {
        $container = $this->container([], [ShopCachedMissingPage::class => ''], doctrine: false);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"'.ShopCachedMissingPage::class.'" has #[Cache(on: ...)] with the class "App\Entity\Nothing", which does not exist.');

        new CachePass()->process($container);
    }

    public function testAPurgerWithAFormatChecksTheOptions(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->setDefinition('app.cdn_purger', new Definition(CdnCachePurger::class));
        $container->setAlias('phem.cache.purger', 'app.cdn_purger');
        $container->setParameter('phem.cache.purger', 'app.cdn_purger');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The page "'.ShopCachedOrderPage::class.'" has #[Cache], and the purger "'.CdnCachePurger::class.'" reads the cache tags of a response in the "Cache-Tag" header, not in "Surrogate-Key": set phem.cache.tags_header to "Cache-Tag".');

        new CachePass()->process($container);
    }

    public function testAPurgerWithNoClassHasTheClassOfItsId(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        // `App\Cache\CdnCachePurger: ~` in services.yaml: ResolveClassPass runs after the pass.
        $container->setDefinition(CdnCachePurger::class, new Definition());
        $container->setAlias('phem.cache.purger', CdnCachePurger::class);
        $container->setParameter('phem.cache.purger', CdnCachePurger::class);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('reads the cache tags of a response in the "Cache-Tag" header, not in "Surrogate-Key"');

        new CachePass()->process($container);
    }

    public function testAChildPurgerHasTheClassOfItsParent(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->setDefinition('app.base_purger', new Definition(CdnCachePurger::class));
        $container->setDefinition('app.cdn_purger', new ChildDefinition('app.base_purger'));
        $container->setAlias('phem.cache.purger', 'app.cdn_purger');
        $container->setParameter('phem.cache.purger', 'app.cdn_purger');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('reads the cache tags of a response in the "Cache-Tag" header, not in "Surrogate-Key"');

        new CachePass()->process($container);
    }

    public function testAPurgerThatIsNotAServiceFailsTheBuild(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->setAlias('phem.cache.purger', 'app.cdn_purgr');
        $container->setParameter('phem.cache.purger', 'app.cdn_purgr');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The page "'.ShopCachedOrderPage::class.'" has #[Cache], but the purger "app.cdn_purgr" of the phem.cache.purger option is not a service');

        new CachePass()->process($container);
    }

    public function testAComponentWithAnInvalidBroadcastFailsTheBuild(): void
    {
        $container = $this->container([UnknownBroadcastEntity::class => ['kind' => 'class']], [], doctrine: false);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"'.UnknownBroadcastEntity::class.'" has #[Broadcast(on: ...)] with the class "App\NoSuchEntity", which does not exist.');

        new CachePass()->process($container);
    }

    public function testAnotherPurgerTakesAnyHeader(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => '']);
        $container->setDefinition('app.cdn_purger', new Definition(\stdClass::class));
        $container->setAlias('phem.cache.purger', 'app.cdn_purger');
        $container->setParameter('phem.cache.purger', 'app.cdn_purger');
        $container->setParameter('phem.cache.tags_header', 'Cache-Tag');

        new CachePass()->process($container);

        self::assertTrue($container->hasDefinition('phem.cache_targets'));
    }

    public function testACachedComponentFailsTheBuildWithNoDoctrine(): void
    {
        $container = $this->container([CachedComponent::class => ['kind' => 'class']], [], doctrine: false);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"'.CachedComponent::class.'" has #[Cache], but it is a component');

        new CachePass()->process($container);
    }

    public function testACachedPageWithNoDoctrineHasNoPurge(): void
    {
        $container = $this->container([], [ShopCachedOrderPage::class => ''], doctrine: false);
        $container->setParameter('phem.cache.tags_header', 'Cache-Tag');

        new CachePass()->process($container);

        self::assertFalse($container->hasDefinition('phem.cache_targets'));
    }

    /**
     * @param array<string, array<string, mixed>> $components
     * @param array<string, string>               $pages
     */
    private function container(array $components, array $pages, bool $doctrine = true): ContainerBuilder
    {
        file_put_contents($this->buildDir.'/manifest.php', '<?php return '.var_export(['components' => $components, 'pages' => $pages], true).';');

        $container = new ContainerBuilder();
        $container->setParameter('phem.build_dir', $this->buildDir);
        $container->setParameter('phem.cache.purger', 'phem.cache.souin_purger');
        $container->setParameter('phem.cache.tags_header', 'Surrogate-Key');
        $container->setParameter('phem.cache.tags_separator', ', ');
        $container->setDefinition('phem.cache.souin_purger', new Definition(SouinCachePurger::class));
        $container->setAlias('phem.cache.purger', 'phem.cache.souin_purger');

        if ($doctrine) {
            $container->setDefinition('phem.cache_targets', new Definition(\stdClass::class, ['$names' => []]));
            $container->setDefinition('phem.cache_purge', new Definition(\stdClass::class));
            $container->setDefinition('phem.doctrine.cache_purge_listener', new Definition(\stdClass::class));
            $container->setDefinition('phem.listener.cache_purge_flush', new Definition(\stdClass::class));
        }

        return $container;
    }
}

final class CdnCachePurger implements CachePurger, CacheTagsFormat
{
    public static function tagsHeader(): string
    {
        return 'Cache-Tag';
    }

    public static function tagsSeparators(): array
    {
        return [','];
    }

    public function purge(array $tags): void
    {
    }
}
