<?php

namespace App\Tests\Ui;

use Phem\Test\InteractsWithPhem;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class HomePageTest extends KernelTestCase
{
    use InteractsWithPhem;

    public function testAClickUpdatesTheProductTheCartAndTheCounter(): void
    {
        $this->visit('/')
            ->assertSee('Cart: 0')
            ->assertSee('It is empty.')
            ->click('#product-tea button')
            ->click('#product-tea button')
            ->assertSee('Add another (2 in cart)')
            ->assertSee('2 × Green tea')
            ->assertSee('Total €16')
            ->assertSee('Cart: 2');
    }

    public function testEmptyTheCart(): void
    {
        $this->visit('/')
            ->click('#product-coffee button')
            ->assertSee('Cart: 1')
            ->click('#cart button')
            ->assertSee('Cart: 0')
            ->assertSee('It is empty.');
    }
}
