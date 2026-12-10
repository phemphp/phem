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

namespace Phem\Tests\Fixtures\Shop;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The user provider of the ShopCustomer entities, as the `entity` provider of DoctrineBundle: it
 * loads the user again by its identifier from the `doctrine` service of the test.
 *
 * @implements UserProviderInterface<ShopCustomer>
 */
final class ShopCustomers implements UserProviderInterface
{
    public function __construct(#[Autowire(service: 'doctrine')] private readonly ManagerRegistry $doctrine)
    {
    }

    public function refreshUser(UserInterface $user): ShopCustomer
    {
        if (!$user instanceof ShopCustomer) {
            throw new UnsupportedUserException(\sprintf('The user "%s" is not a ShopCustomer.', $user::class));
        }

        if (null === $user->id) {
            throw new \InvalidArgumentException('A ShopCustomer with no identifier cannot be refreshed.');
        }

        return $this->doctrine->getRepository(ShopCustomer::class)->find($user->id) ?? throw new UserNotFoundException();
    }

    public function supportsClass(string $class): bool
    {
        return ShopCustomer::class === $class;
    }

    public function loadUserByIdentifier(string $identifier): ShopCustomer
    {
        return $this->doctrine->getRepository(ShopCustomer::class)->findOneBy(['name' => $identifier]) ?? throw new UserNotFoundException();
    }
}
