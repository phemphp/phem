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

use Phem\Image\Srcset;
use Phem\ImageLayout;
use PHPUnit\Framework\TestCase;

final class SrcsetTest extends TestCase
{
    public function testAConstrainedImageHasItsWidthTwiceItsWidthAndTheSmallerScreens(): void
    {
        $srcset = new Srcset([640, 750, 1080, 1920, 3840]);

        self::assertSame([400, 640, 750, 800], $srcset->widths(ImageLayout::Constrained, 400));
        self::assertSame([640, 750, 1080, 1200, 1920], $srcset->widths(ImageLayout::Constrained, 1200, 1920), 'the screens smaller than twice the width, up to the file');
        self::assertSame('(min-width: 400px) 400px, 100vw', $srcset->sizes(ImageLayout::Constrained, 400));
    }

    public function testAFixedImageHasItsWidthAndTwiceItsWidth(): void
    {
        $srcset = new Srcset();

        self::assertSame([48, 96], $srcset->widths(ImageLayout::Fixed, 48));
        self::assertSame('48px', $srcset->sizes(ImageLayout::Fixed, 48));
    }

    public function testAFullWidthImageHasTheScreens(): void
    {
        $srcset = new Srcset([1920, 640, 1080, 640]);

        self::assertSame([640, 1080, 1920], $srcset->widths(ImageLayout::FullWidth, 800), 'sorted, once');
        self::assertSame('100vw', $srcset->sizes(ImageLayout::FullWidth, 800));
    }

    public function testNoWidthIsLargerThanTheFile(): void
    {
        $srcset = new Srcset();

        self::assertSame([400, 640, 750, 800], $srcset->widths(ImageLayout::Constrained, 400, 800), 'the file is the largest copy');
        self::assertSame([48, 60], $srcset->widths(ImageLayout::Fixed, 48, 60));
        self::assertSame([300], $srcset->widths(ImageLayout::Fixed, 400, 300), 'a file smaller than the width');
        self::assertSame([640, 750, 828, 1000], $srcset->widths(ImageLayout::FullWidth, 1000, 1000));
    }

    public function testAScreenIsAPositiveInteger(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Srcset([640, 0]);
    }
}
