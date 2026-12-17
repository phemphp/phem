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

namespace Phem\Ui;

/**
 * The sort of a Table, as one string for the URL: `total` sorts by the key `total` up, and
 * `-total` sorts it down. Keep the string in a `#[State, Url]` property, and parse it with the
 * keys that the app can sort by: the query string comes from the user.
 *
 *     $sort = Sort::parse($this->sort, ['ref', 'total']) ?? new Sort('ref');
 *     $rows = $orders->findBy([], [$sort->key => $sort->direction->value]);
 */
final readonly class Sort implements \Stringable
{
    public function __construct(
        public string $key,
        public SortDirection $direction = SortDirection::Ascending,
    ) {
    }

    /**
     * The sort of a string, or null for an empty string or a key that is not in `$keys`.
     *
     * @param list<string> $keys the keys that the app can sort by
     */
    public static function parse(string $value, array $keys): ?self
    {
        $descending = str_starts_with($value, '-');
        $key = $descending ? substr($value, 1) : $value;

        if ('' === $key || !\in_array($key, $keys, true)) {
            return null;
        }

        return new self($key, $descending ? SortDirection::Descending : SortDirection::Ascending);
    }

    /** The same key in the other direction: the next click on the sorted head. */
    public function reversed(): self
    {
        return new self($this->key, $this->direction->reversed());
    }

    public function __toString(): string
    {
        return (SortDirection::Descending === $this->direction ? '-' : '').$this->key;
    }
}
