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

use Phem\Test\TestKernel;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * How Phem\Test\TestKernel finds and runs phemc: PHEMC_BIN, then `vendor/bin/phemc` of the
 * project, then `phemc` in the PATH. The fake phemc scripts fail, so the build fails with their
 * output.
 */
final class TestKernelTest extends TestCase
{
    private string $dir;

    /** @var array<string, string|false> */
    private array $env = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/phem-test-kernel-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/src', 0o777, true);
        $this->env = ['PHEMC_BIN' => getenv('PHEMC_BIN'), 'PATH' => getenv('PATH')];
        putenv('PHEMC_BIN');
    }

    protected function tearDown(): void
    {
        foreach ($this->env as $name => $value) {
            putenv(false === $value ? $name : $name.'='.$value);
        }

        (new Filesystem())->remove($this->dir);
    }

    public function testTheVendorPhemcOfTheProjectBuilds(): void
    {
        $this->script('vendor/bin/phemc', 'vendor phemc');

        self::assertSame("phemc build failed:\nvendor phemc build src --out var/phem --no-warmup --no-xdebug", $this->bootFailure());
    }

    public function testPhemcBinComesFirst(): void
    {
        $this->script('vendor/bin/phemc', 'vendor phemc');
        putenv('PHEMC_BIN='.$this->script('bin/phemc', 'env phemc'));

        self::assertSame("phemc build failed:\nenv phemc build src --out var/phem --no-warmup --no-xdebug", $this->bootFailure());
    }

    public function testTheBuildGoesToTheBuildDirOfTheKernel(): void
    {
        $this->script('vendor/bin/phemc', 'vendor phemc');

        self::assertSame("phemc build failed:\nvendor phemc build src --out build/phem --no-warmup --no-xdebug", $this->bootFailure('build/phem'));
    }

    public function testTheBuildCompilesTheExamplesOfThePackages(): void
    {
        $this->script('vendor/bin/phemc', 'vendor phemc');

        self::assertSame("phemc build failed:\nvendor phemc build src --out var/phem --no-warmup --no-xdebug --examples-of acme/ui --examples-of acme/icons", $this->bootFailure(examples: ['acme/ui', 'acme/icons']));
    }

    public function testAKernelWithOtherExamplesBuildsAgain(): void
    {
        // A phemc that works: it writes its arguments in a log.
        $log = $this->dir.'/phemc.log';
        $phemc = $this->dir.'/vendor/bin/phemc';
        (new Filesystem())->dumpFile($phemc, "#!/bin/sh\necho \"\$*\" >> {$log}\n");
        chmod($phemc, 0o755);

        foreach ([[], ['acme/ui'], ['acme/ui']] as $examples) {
            try {
                $this->kernel(examples: $examples)->boot();
            } catch (\Throwable) {
                // The fake phemc writes no build: only the compile counts.
            }
        }

        self::assertSame("build src --out var/phem --no-warmup --no-xdebug\nbuild src --out var/phem --no-warmup --no-xdebug --examples-of acme/ui\n", file_get_contents($log));
    }

    public function testNoPhemcSkipsTheTest(): void
    {
        putenv('PATH=/nonexistent');

        try {
            $this->kernel()->boot();
            self::fail('The boot needs phemc.');
        } catch (SkippedWithMessageException $e) {
            self::assertStringStartsWith('phemc is not installed', $e->getMessage());
        }
    }

    /**
     * @param list<string> $examples
     */
    private function bootFailure(string $buildDir = 'var/phem', array $examples = []): string
    {
        try {
            $this->kernel($buildDir, $examples)->boot();
        } catch (AssertionFailedError $e) {
            return $e->getMessage();
        }

        self::fail('The build of the fake phemc fails.');
    }

    /** A script that prints its name and its arguments, and fails. */
    private function script(string $file, string $name): string
    {
        $path = $this->dir.'/'.$file;
        (new Filesystem())->dumpFile($path, "#!/bin/sh\necho \"{$name} \$*\"\nexit 3\n");
        chmod($path, 0o755);

        return $path;
    }

    /**
     * @param list<string> $examples
     */
    private function kernel(string $buildDir = 'var/phem', array $examples = []): TestKernel
    {
        return new class('test', false, $this->dir, $buildDir, $examples) extends TestKernel {
            /**
             * @param list<string> $examples
             */
            public function __construct(string $environment, bool $debug, private readonly string $dir, private readonly string $build, private readonly array $examples)
            {
                parent::__construct($environment, $debug);
            }

            public function getProjectDir(): string
            {
                return $this->dir;
            }

            protected function sourceDir(): string
            {
                return 'src';
            }

            protected function buildDir(): string
            {
                return $this->build;
            }

            protected function examplesOf(): array
            {
                return $this->examples;
            }
        };
    }
}
