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

/** An item of a list in a draft (see PetDraft::$toys). */
final class PetToy
{
    #[Assert\NotBlank(message: 'Give a toy.')]
    public string $name = '';

    #[Assert\Positive(message: 'Give a count above 0.')]
    public int $count = 1;

    public ?\DateTimeImmutable $bought = null;
}
