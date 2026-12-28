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

namespace Phem\Http;

use Phem\Rendering\Tree;
use Phem\State\PageState;
use Symfony\Component\HttpFoundation\Request;

/**
 * An event whose signed state is valid for the page of its request (see EventOpener).
 *
 * @internal
 */
final class OpenedEvent
{
    /**
     * @param string               $page  the class or the function of the page
     * @param string               $json  the signed JSON of the state before the event
     * @param array<string, mixed> $props the resolved props of the page
     * @param Tree                 $tree  the tree of the page, for the first pass of the event
     */
    public function __construct(
        public readonly Request $request,
        public readonly EventPayload $payload,
        public readonly string $page,
        public readonly string $json,
        public readonly PageState $state,
        public readonly array $props,
        public readonly Tree $tree,
    ) {
    }
}
