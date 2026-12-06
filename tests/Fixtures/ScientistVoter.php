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

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Gives SCIENTIST_VIEW on a Scientist to the user with its name (see PageIsGrantedTest).
 *
 * @extends Voter<string, Scientist>
 */
final class ScientistVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return 'SCIENTIST_VIEW' === $attribute && $subject instanceof Scientist;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $subject->name === $token->getUserIdentifier();
    }
}
