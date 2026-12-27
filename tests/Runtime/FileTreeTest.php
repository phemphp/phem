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

use Phem\Http\FileTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class FileTreeTest extends TestCase
{
    public function testAFileGoesAtTheKeysOfItsFieldName(): void
    {
        $tree = FileTree::insert([], 'photo', 'a');
        $tree = FileTree::insert($tree, 'photos[]', 'b');
        $tree = FileTree::insert($tree, 'photos[]', 'c');
        $tree = FileTree::insert($tree, 'doc[cover][file]', 'd');

        self::assertSame(['photo' => 'a', 'photos' => ['b', 'c'], 'doc' => ['cover' => ['file' => 'd']]], $tree);
    }

    public function testANameWithTooManyKeysIsRefused(): void
    {
        $name = static fn (int $keys): string => 'a'.str_repeat('[b]', $keys);

        self::assertArrayHasKey('a', FileTree::insert([], $name(64), 'file'));

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('The name of a file field can have a maximum of 64 keys.');

        FileTree::insert([], $name(65), 'file');
    }
}
