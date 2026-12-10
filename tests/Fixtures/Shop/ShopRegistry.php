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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\AbstractManagerRegistry;
use Doctrine\Persistence\Proxy;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The `doctrine` service of a test, with one entity manager. As the Registry of DoctrineBundle,
 * the services resetter clears the entity manager: all its entities are detached.
 */
final class ShopRegistry extends AbstractManagerRegistry implements ResetInterface
{
    public function __construct(private readonly EntityManagerInterface $manager)
    {
        parent::__construct('ORM', ['default' => 'default'], ['default' => 'default'], 'default', 'default', Proxy::class);
    }

    public function reset(): void
    {
        $this->manager->clear();
    }

    protected function getService(string $name): object
    {
        return $this->manager;
    }

    protected function resetService(string $name): void
    {
    }
}
