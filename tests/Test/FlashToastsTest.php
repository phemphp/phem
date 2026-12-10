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
use Phem\ToastType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The toasts of the flash bag in the answer of an event, and in the page that a test visits
 * (env `flash`, see Ui/Flash).
 */
final class FlashToastsTest extends KernelTestCase
{
    use InteractsWithPhem;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'flash']);
    }

    public function testAFlashOfAHandlerShowsInTheAnswer(): void
    {
        $this->visit('/flash/profile')
            ->click('#save')
            ->assertToast('Profile saved.', ToastType::Success);

        $this->visit('/flash/shop')->assertNotDispatched('toast');
    }

    public function testAnEventOfTheBrowserDoesNotTakeTheFlashes(): void
    {
        $page = $this->visit('/flash/profile')
            ->poll('#status')
            ->assertNotDispatched('toast');

        $this->visit('/flash/shop', cookies: $page->cookies())->assertToast('Checked.', ToastType::Info);
    }

    public function testARedirectToATwigPagePutsTheToastsInTheFlashBag(): void
    {
        $this->visit('/flash/profile')
            ->click('#leave')
            ->assertRedirect('/flash/legacy')
            ->assertNotDispatched('toast')
            ->assertNotDispatched('left')
            ->followRedirect()
            ->assertSelectorTextContains('.alert-success', 'You left.');
    }

    public function testARedirectToAPhemPageKeepsTheToastsInTheBrowser(): void
    {
        $this->visit('/flash/profile')
            ->click('#stay')
            ->assertRedirect('/flash/shop')
            ->assertToast('You stay.');
    }

    public function testAVisitShowsTheToastsOfThePage(): void
    {
        $this->visit('/flash/welcome')->assertToast('Welcome back.', ToastType::Info);
        $this->visit('/flash/guard')->followRedirect()->assertToast('Your cart is empty.', ToastType::Warning);
    }
}
