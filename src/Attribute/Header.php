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

/**
 * Gives a public property of a page the value of a request header:
 * `#[Header(Header::MODAL)] public bool $modal = false;`. A bool property is true when the request
 * has the header. A string or ?string property gets its value, or its default value when the
 * request has no such header. The property needs a default value. It is a prop (it needs no
 * #[Prop]), and the page gets the value again in each event of the page. The response of the
 * page varies on the header (`Vary`). The header comes from the user: do not trust its value.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Header
{
    /**
     * The header of the requests of a page in a `phem:modal`: its first render and its events.
     */
    public const string MODAL = 'X-Phem-Modal';

    /**
     * @param string $name the name of the header (`Accept-Language`), case-insensitive
     */
    public function __construct(
        public readonly string $name,
    ) {
    }
}
