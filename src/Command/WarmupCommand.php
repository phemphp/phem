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

namespace Phem\Command;

use Phem\Twig\TemplateWarmer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Routing\RouterInterface;

#[AsCommand('phem:warmup', 'Compiles the phemc templates into the Twig cache and dumps the router cache (phemc build runs it)')]
final class WarmupCommand
{
    public function __construct(
        private readonly TemplateWarmer $warmer,
        private readonly RouterInterface $router,
        private readonly string $cacheDir,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        $start = hrtime(true);
        $n = $this->warmer->compile();
        $errorOutput->writeln(\sprintf('phem: compiled %d template(s) into the Twig cache in %d ms', $n, (hrtime(true) - $start) / 1e6));

        // The router cache (url_generating_routes.php): the language server reads its routes.
        if (!$this->router instanceof WarmableInterface) {
            $errorOutput->writeln(\sprintf('phem: the router (%s) cannot dump its cache: the editors show only the routes of the pages and of the controllers', get_debug_type($this->router)));

            return Command::SUCCESS;
        }

        $start = hrtime(true);
        $this->router->warmUp($this->cacheDir);
        $errorOutput->writeln(\sprintf('phem: dumped the router cache in %d ms', (hrtime(true) - $start) / 1e6));

        return Command::SUCCESS;
    }
}
