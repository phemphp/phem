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

use Symfony\Component\Validator\Constraints as Assert;

/** The object of a #[MapDetail] detail: the drop of a card, `{"id": "b", "index": 0, "list": "done"}`. */
final class MoveCard
{
    public function __construct(
        #[Assert\NotBlank] public readonly string $id,
        #[Assert\PositiveOrZero] public readonly int $index,
        #[Assert\NotBlank] public readonly string $list = 'todo',
        #[Assert\NotBlank(groups: ['strict'])] public readonly string $note = '',
    ) {
    }
}
