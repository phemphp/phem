<?php

namespace App\Shop;

enum Product: string
{
    case Coffee = 'coffee';
    case Tea = 'tea';
    case Cookies = 'cookies';

    public function title(): string
    {
        return match ($this) {
            self::Coffee => 'Coffee beans',
            self::Tea => 'Green tea',
            self::Cookies => 'Oat cookies',
        };
    }

    /** In euros. */
    public function price(): int
    {
        return match ($this) {
            self::Coffee => 12,
            self::Tea => 8,
            self::Cookies => 5,
        };
    }
}
