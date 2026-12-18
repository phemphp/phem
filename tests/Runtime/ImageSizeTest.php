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

use Phem\Image\ImageSize;
use PHPUnit\Framework\TestCase;

final class ImageSizeTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
    }

    public function testItReadsTheSizeOfAPng(): void
    {
        $file = $this->file('png', self::png(320, 200));

        self::assertEquals(new ImageSize(320, 200), ImageSize::of($file));
    }

    public function testAFileThatIsNotAnImageHasNoSize(): void
    {
        self::assertNull(ImageSize::of($this->file('txt', 'hello')));
        self::assertNull(ImageSize::of(sys_get_temp_dir().'/phem-no-such-image.png'));
    }

    public function testItReadsTheSizeOfAnSvg(): void
    {
        self::assertEquals(new ImageSize(120, 40), ImageSize::of($this->file('svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="120px" height="40"></svg>')));
        self::assertEquals(new ImageSize(24, 24), ImageSize::svg('<svg viewBox="0 0 24 24"></svg>'), 'the viewBox');
        self::assertEquals(new ImageSize(48, 24), ImageSize::svg("<svg width='48' viewBox='0,0,100,50'></svg>"), 'the width and the ratio of the viewBox');
        self::assertEquals(new ImageSize(100, 50), ImageSize::svg('<svg width="100%" height="2em" viewBox="0 0 100 50"></svg>'), 'another unit than pixels');
        self::assertNull(ImageSize::svg('<svg width="100%"></svg>'));
        self::assertNull(ImageSize::svg('<html></html>'));
    }

    public function testAJpegTurnedByItsExifOrientationHasItsSidesSwapped(): void
    {
        self::assertEquals(new ImageSize(300, 400), ImageSize::of($this->file('jpg', self::jpeg(400, 300, 6))), 'a photo of a phone: turned by a quarter');
        self::assertEquals(new ImageSize(300, 400), ImageSize::of($this->file('jpg', self::jpeg(400, 300, 8, 'MM'))), 'big endian');
        self::assertEquals(new ImageSize(400, 300), ImageSize::of($this->file('jpg', self::jpeg(400, 300, 3))), 'upside down');
        self::assertEquals(new ImageSize(400, 300), ImageSize::of($this->file('jpg', self::jpeg(400, 300, null))), 'no orientation');
    }

    /**
     * The signature and the IHDR chunk of a PNG: getimagesize() reads only them.
     */
    public static function png(int $width, int $height): string
    {
        $ihdr = 'IHDR'.pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr));
    }

    /**
     * The segments of a JPEG that getimagesize() and ImageSize read: an XMP and an EXIF APP1
     * segment (with the orientation), and the SOF0 segment (with the size).
     */
    private static function jpeg(int $width, int $height, ?int $orientation, string $order = 'II'): string
    {
        [$short, $long] = 'II' === $order ? ['v', 'V'] : ['n', 'N'];
        $entries = null !== $orientation ? pack($short.$short.$long.$short.$short, 0x0112, 3, 1, $orientation, 0) : '';
        $tiff = $order.pack($short.$long.$short, 42, 8, null !== $orientation ? 1 : 0).$entries.pack($long, 0);
        $segments = [
            ["\xE1", "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta/>"],
            ["\xE1", "Exif\0\0".$tiff],
            ["\xC0", pack('CnnC', 8, $height, $width, 3)."\x01\x22\x00\x02\x11\x01\x03\x11\x01"],
        ];

        $jpeg = "\xFF\xD8";
        foreach ($segments as [$marker, $data]) {
            $jpeg .= "\xFF".$marker.pack('n', 2 + \strlen($data)).$data;
        }

        return $jpeg."\xFF\xD9";
    }

    private function file(string $extension, string $content): string
    {
        $file = sys_get_temp_dir().'/phem-image-'.bin2hex(random_bytes(4)).'.'.$extension;
        file_put_contents($file, $content);
        $this->files[] = $file;

        return $file;
    }
}
