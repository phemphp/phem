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

namespace Phem\Tests\Fixtures\HeaderPages;

use Phem\Attribute\Component;
use Phem\Attribute\Header;
use Phem\Attribute\Page;
use Phem\Attribute\Path;
use Phem\Attribute\State;

// Classes with #[Header] properties (plain PHP, not compiled by phemc): most of them are wrong.

#[Component]
final class OnAComponent
{
    #[Header('Accept-Language')] public ?string $language = null;
}

#[Page('/header/int')]
final class IntType
{
    #[Header('Content-Length')] public int $length = 0;
}

#[Page('/header/nullable-bool')]
final class NullableBool
{
    #[Header(Header::MODAL)] public ?bool $modal = null;
}

#[Page('/header/no-default')]
final class NoDefault
{
    #[Header('Accept-Language')] public string $language;
}

#[Page('/header/no-default-bool')]
final class NoDefaultBool
{
    #[Header(Header::MODAL)] public bool $modal;
}

#[Page('/header/{country}')]
final class AlsoAPath
{
    #[Path, Header('CF-IPCountry')] public string $country = 'US';
}

// Right #[Header] properties.

#[Page('/header/defaults')]
final class Defaults
{
    #[Header('CF-IPCountry')] public ?string $country = 'US';
    #[Header('Accept-Language')] public ?string $language = null;
    #[Header('accept-language')] public string $locale = 'en';
}

#[Page('/header/state')]
final class OnAState
{
    #[Header(Header::MODAL), State] public bool $modal = false;
}
