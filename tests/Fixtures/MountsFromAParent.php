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

namespace Phem\Tests\Fixtures;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The parent class of a page whose mount() it declares: the page gets the services of its own
 * class (tests/Fixtures/app/src/Ui/Arguments/InheritedMountPage.phem). The parameter with the
 * name of a route value does not get it.
 */
abstract class MountsFromAParent
{
    public function mount(UrlGeneratorInterface $urls, ?string $slug = null): void
    {
        $this->mounted($urls->generate('arguments_mount').' '.($slug ?? 'no route value'));
    }

    abstract protected function mounted(string $log): void;
}
