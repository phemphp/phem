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

namespace Phem\Attribute;

use Symfony\Component\Routing\Attribute\Route;

/**
 * Marks a component as a page: a Symfony route to the component
 * (`#[Page('/scientists/{id}', name: 'scientist')]`). A page with no state can be a function: its
 * parameters get the route values by name, the Request, and the services. It has the options of
 * `#[Route]`.
 */
#[\Attribute(\Attribute::IS_REPEATABLE | \Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION)]
final class Page extends Route
{
}
