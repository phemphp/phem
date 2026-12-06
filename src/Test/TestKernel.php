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

namespace Phem\Test;

use Phem\PhemBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\StimulusBundle\StimulusBundle;

/**
 * A Symfony application to test the `.phem` components of a Composer package:
 * `final class Kernel extends \Phem\Test\TestKernel {}` in `tests/Kernel.php`, as the
 * KERNEL_CLASS of PHPUnit. When the kernel boots, it compiles the test application
 * (`tests/app/src`) and the package with phemc, one time in each test run. Without phemc, the
 * test is skipped.
 */
abstract class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @var array<string, true> the builds of phemc in this process: the project dir, the source
     *                          dir, the build dir and the examples of each build
     */
    private static array $built = [];

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new TwigBundle(), new StimulusBundle(), new PhemBundle()];
    }

    public function boot(): void
    {
        $this->compileSources();

        parent::boot();
    }

    /**
     * The `.phem` sources of the test application, relative to the project dir.
     */
    protected function sourceDir(): string
    {
        return 'tests/app/src';
    }

    /**
     * The phemc output (`phemc build --out`, and the `phem.build_dir` option), relative to the
     * project dir.
     */
    protected function buildDir(): string
    {
        return 'var/phem';
    }

    /**
     * The Composer packages whose examples phemc compiles too (`phemc build --examples-of`), for
     * the tests of the examples of a package.
     *
     * @return list<string>
     */
    protected function examplesOf(): array
    {
        return [];
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test-secret',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phem', ['build_dir' => '%kernel.project_dir%/'.$this->buildDir()]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('routing.controllers');
    }

    /**
     * Compiles the project with phemc, one time in each process.
     */
    private function compileSources(): void
    {
        $projectDir = $this->getProjectDir();
        $build = implode("\0", [$projectDir, $this->sourceDir(), $this->buildDir(), ...$this->examplesOf()]);
        if (isset(self::$built[$build])) {
            return;
        }

        $phemc = $this->phemc($projectDir);
        if (null === $phemc) {
            TestCase::markTestSkipped('phemc is not installed (install phem/phem, build phemc with cargo, or set PHEMC_BIN).');
        }

        $examples = implode('', array_map(static fn (string $package): string => ' --examples-of '.escapeshellarg($package), $this->examplesOf()));

        // --no-xdebug: the build of the tests leaves the Xdebug map of the app as it is.
        exec(\sprintf('cd %s && %s build %s --out %s --no-warmup --no-xdebug%s 2>&1', escapeshellarg($projectDir), escapeshellarg($phemc), escapeshellarg($this->sourceDir()), escapeshellarg($this->buildDir()), $examples), $out, $code);
        if (0 !== $code) {
            TestCase::fail("phemc build failed:\n".implode("\n", $out));
        }

        // The cache of all the environments: the phemc output is in var/phem.
        (new Filesystem())->remove($projectDir.'/var/cache');
        self::$built[$build] = true;
    }

    private function phemc(string $projectDir): ?string
    {
        if ('' !== $bin = (string) getenv('PHEMC_BIN')) {
            return $bin;
        }

        if (is_file($projectDir.'/vendor/bin/phemc')) {
            return $projectDir.'/vendor/bin/phemc';
        }

        $bin = trim((string) shell_exec('command -v phemc'));

        return '' !== $bin ? $bin : null;
    }
}
