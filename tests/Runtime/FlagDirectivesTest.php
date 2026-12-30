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

use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * `phem:x={{ c }}` on an element renders the bare `data-phem-x` only when the value is `true`.
 * The client checks only the presence of the attribute, so `data-phem-x="false"` would turn
 * the directive on.
 */
final class FlagDirectivesTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see it).
    private const FLAGS = 'App\Ui\Flags\Flags';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[DataProvider('flags')]
    public function testAFalseFlagRendersNoAttribute(string $name): void
    {
        $this->mount(self::FLAGS, ['on' => false])
            ->assertSelectorExists('#'.$name)
            ->assertSelectorNotExists('[data-phem-'.$name.']');
    }

    #[DataProvider('flags')]
    public function testATrueFlagRendersTheBareAttribute(string $name): void
    {
        $element = $this->mount(self::FLAGS, ['on' => true])
            ->document()
            ->getElementById($name);

        // The bare attribute, as the static form and the spread (was `="true"`).
        self::assertNotNull($element);
        self::assertSame('', $element->getAttribute('data-phem-'.$name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function flags(): iterable
    {
        yield 'phem:stop' => ['stop'];
        yield 'phem:prevent' => ['prevent'];
        yield 'phem:lock' => ['lock'];
        yield 'phem:scroll-into-view' => ['scroll-into-view'];
        yield 'phem:announce' => ['announce'];
        yield 'phem:modal' => ['modal'];
        yield 'phem:live' => ['live'];
    }
}
