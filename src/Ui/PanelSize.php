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
 * A size of a ResizablePanel: a percent of its group (`25`, `"25"` or `"25%"`), or a CSS length
 * (`"240px"`, `"15rem"`).
 */
final readonly class PanelSize implements \Stringable
{
    private function __construct(
        public float $value,
        public string $unit,
    ) {
    }

    /** The size of a prop. */
    public static function of(float|string $size): self
    {
        if (1 !== preg_match('/^(\d*\.?\d+)(%|px|rem|em|vw|vh)?$/D', trim((string) $size), $match)) {
            throw new \InvalidArgumentException(\sprintf('A size of a ResizablePanel must be a percent ("25%%") or a length in px, rem, em, vw or vh ("240px"), "%s" given.', $size));
        }

        return new self((float) $match[1], $match[2] ?? '%');
    }

    /**
     * The sizes of a cookie of the `phem-resizable` controller, by the id of the panel: a percent, a
     * length in px or `collapsed`. The user can change a cookie: another value does not count.
     *
     * @return array<string, self|'collapsed'>
     */
    public static function stored(?string $cookie): array
    {
        $sizes = json_decode($cookie ?? '', true);
        $stored = [];

        foreach (\is_array($sizes) ? $sizes : [] as $id => $size) {
            if ('collapsed' === $size) {
                $stored[$id] = $size;
            } elseif ((\is_int($size) || \is_float($size)) && $size >= 0) {
                $stored[$id] = new self((float) $size, '%');
            } elseif (\is_string($size) && 1 === preg_match('/^\d+(\.\d+)?px$/D', $size)) {
                $stored[$id] = new self((float) $size, 'px');
            }
        }

        return $stored;
    }

    public function isPercent(): bool
    {
        return '%' === $this->unit;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value && ($this->unit === $other->unit || 0.0 === $this->value);
    }

    /** The size in CSS. */
    public function __toString(): string
    {
        return $this->value.$this->unit;
    }
}
