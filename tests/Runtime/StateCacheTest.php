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

use Phem\PhemBundle;
use Phem\State\StateCache;
use Phem\State\StateCodec;
use Phem\State\StateJson;
use Phem\Tests\Fixtures\Many;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

final class StateCacheTest extends TestCase
{
    use FixtureApp;

    public function testCacheFindsTheStateOfASignature(): void
    {
        $pool = new ArrayAdapter();
        $cache = new StateCache($pool, 0);
        [$json, $signature] = new StateCodec('secret')->encode(['phem1' => ['n' => 1]], 'App\\A');
        $cache->save($signature, $json);

        self::assertSame([hash('xxh128', $signature)], array_keys($pool->getValues()), 'the key is a hash of the signature');
        self::assertSame($json, $cache->find($signature));
        self::assertNull($cache->find(new StateCodec('secret')->encode(['phem1' => ['n' => 2]], 'App\\A')[1]), 'another state');
    }

    /** The signature of a state for an empty session has two HMACs (see StateCodec). */
    public function testCacheFindsTheStateOfASignatureWithTwoHmacs(): void
    {
        $cache = new StateCache(new ArrayAdapter(), 0);
        $mac = str_repeat('a', 64);
        $cache->save('1700000000.'.$mac.'.'.$mac, '{}');

        self::assertSame('{}', $cache->find('1700000000.'.$mac.'.'.$mac));
        self::assertNull($cache->find('1700000000.'.$mac.'.'.$mac.'.'.$mac), 'not a signature');
    }

    public function testCacheDoesNotKeepAStateUnderItsMinimumSize(): void
    {
        $pool = new ArrayAdapter();
        $cache = new StateCache($pool, 64);
        [$small, $signature] = new StateCodec('secret')->encode(['phem1' => ['n' => 1]], 'App\\A');
        $cache->save($signature, $small);

        self::assertLessThan(64, \strlen($small));
        self::assertSame([], $pool->getValues());

        [$large, $signature] = new StateCodec('secret')->encode(['phem1' => ['text' => str_repeat('a', 64)]], 'App\\A');
        $cache->save($signature, $large);
        self::assertSame($large, $cache->find($signature));

        self::assertSame(64, $cache->inlineSize(), 'the browser sends a smaller state with each event');
        self::assertNull(new StateCache(null, 64)->inlineSize(), 'with no pool, the browser always sends the state');
    }

    /** A page with a large state: the cache keeps the state of the page render and of each event. */
    public function testAppCachesALargeState(): void
    {
        $cache = $this->service('phem.state_cache', StateCache::class);
        Many::$rows = 200;

        try {
            $html = (string) $this->request('GET', '/many')->getContent();
            self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)" data-phem-state-inline-value="4096"/', $html, $m));
            $state = html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5);
            self::assertGreaterThanOrEqual(4096, \strlen($state));
            self::assertSame($state, $cache->find(html_entity_decode($m[2], \ENT_QUOTES | \ENT_HTML5)), 'the page render');

            self::assertSame(1, preg_match('/id="bump" data-phem-on-click="([^"]+)"/', $html, $handler));
            $response = $this->event('/many', ['signature' => html_entity_decode($m[2], \ENT_QUOTES | \ENT_HTML5), 'handler' => $handler[1], 'event' => ['type' => 'click'], 'bound' => new \stdClass()]);
            self::assertSame(200, $response->getStatusCode(), 'only the signature');

            $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertSame(StateJson::apply($state, $data['changes']), $cache->find($data['signature']), 'the event');
        } finally {
            Many::$rows = 3;
        }
    }

    /** @return iterable<string, array{string}> */
    public static function provideNoSignature(): iterable
    {
        yield 'empty' => [''];
        yield 'the HMAC alone' => [str_repeat('a', 64)];
        yield 'no time' => ['.'.str_repeat('a', 64)];
        yield 'a short HMAC' => ['1.'.str_repeat('a', 63)];
        yield 'upper case' => ['1.'.str_repeat('A', 64)];
        yield 'reserved characters of PSR-6' => ['1.{}()/\\@:'.str_repeat('a', 55)];
        yield 'a line break at the end' => ['1.'.str_repeat('a', 64)."\n"];
    }

    /** A value from the browser that is not a signature is not a key of the pool. */
    #[DataProvider('provideNoSignature')]
    public function testValueThatIsNotASignatureIsNotAKey(string $signature): void
    {
        $pool = new ArrayAdapter();
        $cache = new StateCache($pool);
        $cache->save($signature, '{}');

        self::assertNull($cache->find($signature));
        self::assertSame([], $pool->getValues());
    }

    public function testCacheWithNoPoolKeepsNothing(): void
    {
        $cache = new StateCache();
        $cache->save('1.'.str_repeat('a', 64), '{}');

        self::assertNull($cache->find('1.'.str_repeat('a', 64)));
    }

    public function testEntryThatIsNotAStringIsNotFound(): void
    {
        $pool = new ArrayAdapter();
        $signature = '1.'.str_repeat('a', 64);
        $pool->save($pool->getItem(hash('xxh128', $signature))->set(['a' => 1]));

        self::assertNull(new StateCache($pool)->find($signature));
    }

    public function testBundleGivesThePoolToTheCache(): void
    {
        $argument = $this->load([])->getDefinition('phem.state_cache')->getArgument('$pool');

        self::assertInstanceOf(Reference::class, $argument);
        self::assertSame(StateCache::POOL, (string) $argument);
        self::assertSame(4096, $this->load([])->getDefinition('phem.state_cache')->getArgument('$minSize'));
        self::assertSame(0, $this->load(['state_cache_min_size' => 0])->getDefinition('phem.state_cache')->getArgument('$minSize'), 'the option sets the minimum size');
        self::assertNull($this->load(['state_cache' => false])->getDefinition('phem.state_cache')->getArgument('$pool'), 'the option turns the cache off');
    }

    public function testBundlePrependsThePool(): void
    {
        $builder = new ContainerBuilder();
        $extension = new PhemBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($builder);

        $pools = array_merge(...array_map(static fn (array $c): array => $c['cache']['pools'] ?? [], $builder->getExtensionConfig('framework')));
        self::assertSame(['adapter' => 'cache.app', 'default_lifetime' => 3600], $pools[StateCache::POOL] ?? null);
    }

    public function testAppHasThePool(): void
    {
        $pool = $this->service(StateCache::POOL, CacheItemPoolInterface::class);
        $pool->save($pool->getItem('a')->set('{}'));

        self::assertTrue($pool->hasItem('a'));
        $pool->clear();
    }

    /** @param array<string, mixed> $config */
    private function load(array $config): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.bundles', []);
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.debug', false);
        $builder->setParameter('kernel.project_dir', sys_get_temp_dir());

        $extension = new PhemBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $builder);

        return $builder;
    }
}
