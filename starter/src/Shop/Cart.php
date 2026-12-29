<?php

namespace App\Shop;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The cart of the visitor. It keeps the quantities in the session, so the app needs no database.
 */
final class Cart
{
    private const string KEY = 'cart';

    public function __construct(
        private readonly RequestStack $requests,
    ) {
    }

    public function add(Product $product): void
    {
        $quantities = $this->quantities();
        $quantities[$product->value] = $this->quantity($product) + 1;

        $this->requests->getSession()->set(self::KEY, $quantities);
    }

    public function clear(): void
    {
        $this->requests->getSession()->remove(self::KEY);
    }

    public function quantity(Product $product): int
    {
        return $this->quantities()[$product->value] ?? 0;
    }

    public function count(): int
    {
        return array_sum($this->quantities());
    }

    public function total(): int
    {
        return array_sum(array_map(fn (Product $product) => $product->price() * $this->quantity($product), $this->products()));
    }

    /**
     * @return list<Product>
     */
    public function products(): array
    {
        return array_map(Product::from(...), array_keys($this->quantities()));
    }

    /**
     * @return array<string, int>
     */
    private function quantities(): array
    {
        $quantities = $this->requests->getSession()->get(self::KEY, []);

        // The session can have a product that you removed from the enum.
        return array_filter($quantities, static fn (string $key) => null !== Product::tryFrom($key), \ARRAY_FILTER_USE_KEY);
    }
}
