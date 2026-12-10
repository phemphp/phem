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

namespace Phem\Tests\Test;

use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The #[MapUploadedFile] handlers (tests/Fixtures/app/src/Ui/MapUploadedFile/MapUploadedFilePage.phem),
 * with the services of the container.
 */
final class MapUploadedFileTest extends KernelTestCase
{
    use InteractsWithPhem;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAValidUploadGivesTheFilesToTheHandler(): void
    {
        [$a, $b] = self::files(['a.txt' => 'alpha', 'b.txt' => 'beta']);

        $this->visit('/map-uploaded-file')
            ->upload('#gallery input[type=file]', [$a, $b])
            ->submit('#gallery')
            ->assertSelectorTextContains('#stored', '2 files stored')
            ->assertState('stored', ['a.txt', 'b.txt'], in: '#gallery')
            ->assertSelectorNotExists('#files-error');
    }

    public function testAFileWithAnErrorShowsTheErrorAndTheHandlerDoesNotRun(): void
    {
        [$a, $big] = self::files(['a.txt' => 'alpha', 'big.txt' => 'a long text']);

        $this->visit('/map-uploaded-file')
            ->upload('#gallery input[type=file]', [$a, $big])
            ->submit('#gallery')
            ->assertSelectorTextContains('#files-error', 'The file is too large')
            ->assertSelectorTextContains('#stored', '0 files stored')
            ->assertNotDispatched('toast');
    }

    public function testTheNextValidSubmitRemovesTheError(): void
    {
        [$a, $big] = self::files(['a.txt' => 'alpha', 'big.txt' => 'a long text']);

        $this->visit('/map-uploaded-file')
            ->upload('#gallery input[type=file]', $big)
            ->submit('#gallery')
            ->assertSelectorExists('#files-error')
            ->upload('#gallery input[type=file]', $a)
            ->submit('#gallery')
            ->assertSelectorTextContains('#stored', '1 files stored')
            ->assertSelectorNotExists('#files-error');
    }

    public function testWithoutAValidationPropertyTheErrorIsAToast(): void
    {
        [$a, $big] = self::files(['a.txt' => 'alpha', 'big.txt' => 'a long text']);

        $this->visit('/map-uploaded-file')
            ->submit('#quick')
            ->assertDispatched('toast', ['message' => 'This value should not be blank.', 'type' => 'error'])
            ->upload('#quick input[type=file]', $big)
            ->submit('#quick')
            ->assertDispatched('toast')
            ->assertSelectorTextContains('#quick-stored', '')
            ->upload('#quick input[type=file]', $a)
            ->submit('#quick')
            ->assertNotDispatched('toast')
            ->assertSelectorTextContains('#quick-stored', 'a.txt');
    }

    public function testNoFileGivesNullToANullableParameter(): void
    {
        [$a] = self::files(['me.png' => 'me']);

        $this->visit('/map-uploaded-file')
            ->submit('#avatar')
            ->assertSelectorTextContains('#avatar-name', 'none')
            ->upload('#avatar input[type=file]', $a)
            ->submit('#avatar')
            ->assertSelectorTextContains('#avatar-name', 'me.png');
    }

    public function testADropGivesAllTheDroppedFiles(): void
    {
        [$a, $b, $big] = self::files(['a.txt' => 'alpha', 'b.txt' => 'beta', 'big.txt' => 'a long text']);

        $this->visit('/map-uploaded-file')
            ->drop('#zone', [$a, $b])
            ->assertSelectorTextContains('#dropped', 'a.txt, b.txt')
            ->drop('#zone', [$big])
            ->assertSelectorTextContains('#images-error', 'The file is too large')
            ->assertSelectorTextContains('#dropped', 'a.txt, b.txt');
    }

    /**
     * @param array<string, string> $contents name => content
     *
     * @return list<string>
     */
    private static function files(array $contents): array
    {
        $dir = sys_get_temp_dir().'/'.uniqid('phem-upload-');
        mkdir($dir);

        $paths = [];
        foreach ($contents as $name => $content) {
            file_put_contents($paths[] = $dir.'/'.$name, $content);
        }

        return $paths;
    }
}
