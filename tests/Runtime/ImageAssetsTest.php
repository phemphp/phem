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

use Phem\Image\ImageAssets;
use Phem\Image\ImageSize;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\PathPackage;
use Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy;
use Symfony\Component\AssetMapper\MapperAwareAssetPackage;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class ImageAssetsTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(static fn (string $file): bool => @unlink($file), $this->files);
    }

    public function testAnAssetHasItsUrlAndTheSizeOfItsFile(): void
    {
        $file = $this->png(640, 480);
        $assets = new ImageAssets(new ImageMapper(['images/hero.png' => $file]));

        $asset = $assets->find('images/hero.png');

        self::assertNotNull($asset);
        self::assertSame('/assets/images/hero.png-'.md5($file).'.png', $asset->url);
        self::assertEquals(new ImageSize(640, 480), $asset->size);
        self::assertNull($assets->find('images/missing.png'), 'not an asset');
        self::assertNull(new ImageAssets()->find('images/hero.png'), 'no AssetMapper');
    }

    public function testTheUrlIsTheUrlOfAsset(): void
    {
        $file = $this->png(640, 480);
        $mapper = new ImageMapper(['images/hero.png' => $file]);
        $packages = new Packages(new MapperAwareAssetPackage(new PathPackage('/shop', new EmptyVersionStrategy()), $mapper));

        self::assertSame('/shop/assets/images/hero.png-'.md5($file).'.png', new ImageAssets($mapper, new ArrayAdapter(), $packages)->find('images/hero.png')?->url, 'the base path of an app in a subdirectory');
    }

    public function testTheSizeStaysInThePool(): void
    {
        $file = $this->png(640, 480);
        $mapper = new ImageMapper(['images/hero.png' => $file]);
        $pool = new ArrayAdapter();
        new ImageAssets($mapper, $pool)->find('images/hero.png');

        unlink($file);

        self::assertEquals(new ImageSize(640, 480), new ImageAssets($mapper, $pool)->find('images/hero.png')?->size, 'the pool has the size of the URL');
        self::assertSame(1, $mapper->reads, 'the file is read once');
    }

    public function testAFileThatIsNotAnImageHasNoSize(): void
    {
        $file = sys_get_temp_dir().'/phem-image-'.bin2hex(random_bytes(4)).'.txt';
        file_put_contents($file, 'hello');
        $this->files[] = $file;

        self::assertNull(new ImageAssets(new ImageMapper(['notes.txt' => $file]))->find('notes.txt')?->size);
    }

    private function png(int $width, int $height): string
    {
        $file = sys_get_temp_dir().'/phem-image-'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($file, ImageSizeTest::png($width, $height));
        $this->files[] = $file;

        return $file;
    }
}
