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

use Phem\Metadata\PageMetadata;
use Phem\Metadata\PropMetadata;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The props of a page from the headers of its request: the values of the #[Header] properties
 * (see Phem\Attribute\Header). The first render and each event of the page read them again.
 */
final class HeaderValues
{
    public function __construct(
        private readonly PageMetadata $pages = new PageMetadata(),
        private readonly PropMetadata $props = new PropMetadata(),
    ) {
    }

    /**
     * @return array<string, bool|string|null> property name => value
     */
    public function resolve(string $page, Request $request): array
    {
        $props = $this->pages->headerProps($page);
        if ([] === $props) {
            return [];
        }

        /** @var class-string $page a page with #[Header] properties is a class */
        $properties = $this->props->props($page);

        $out = [];
        foreach ($props as $name => $header) {
            $type = $properties[$name]->getType();
            \assert($type instanceof \ReflectionNamedType);

            if ('bool' === $type->getName()) {
                $out[$name] = $request->headers->has($header);
                continue;
            }

            // A #[Header] property has a default value (see PropMetadata).
            $out[$name] = $request->headers->get($header) ?? $properties[$name]->getDefaultValue();
        }

        return $out;
    }

    /**
     * Adds the headers of the #[Header] properties of the page to the `Vary` header of the
     * response: an HTTP cache keeps a response for each value.
     */
    public function vary(string $page, Response $response): void
    {
        // The names of the headers are case-insensitive: `Accept-Language` is `accept-language`.
        $headers = [];
        foreach ($this->pages->headerProps($page) as $header) {
            $headers[strtolower($header)] ??= $header;
        }

        if ([] !== $headers) {
            $response->setVary(array_values($headers), false);
        }
    }
}
