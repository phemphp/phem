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

namespace Phem\Metadata;

use Phem\Attribute\Header;
use Phem\Attribute\Path;

/**
 * What the pages get from their request: the route values (#[Path]) and the headers (#[Header]).
 */
final class PageMetadata
{
    /**
     * @var array<string, array<string, ?\ReflectionType>>
     */
    private array $paths = [];

    /**
     * @var array<string, array<string, string>>
     */
    private array $headers = [];

    public function __construct(private readonly PropMetadata $props = new PropMetadata())
    {
    }

    /**
     * The #[Path] public properties of a class page, or the parameters of a function page: they
     * get the route values with their names.
     *
     * @return array<string, ?\ReflectionType> name => type
     */
    public function pathProps(string $page): array
    {
        if (isset($this->paths[$page])) {
            return $this->paths[$page];
        }

        $out = [];
        if (class_exists($page)) {
            foreach ($this->props->props($page) as $name => $p) {
                if ([] !== $p->getAttributes(Path::class)) {
                    $out[$name] = $p->getType();
                }
            }
        } elseif (\function_exists($page)) {
            foreach ((new \ReflectionFunction($page))->getParameters() as $p) {
                if (!$p->isVariadic()) {
                    $out[$p->getName()] = $p->getType();
                }
            }
        }

        return $this->paths[$page] = $out;
    }

    /**
     * The default values of the #[Path] properties of a class page, or of the parameters of a
     * function page: they make the route values optional (see Phem\Routing\PageLoader).
     *
     * @return array<string, mixed> name => default value
     */
    public function pathDefaults(string $page): array
    {
        $out = [];
        if (class_exists($page)) {
            foreach ($this->props->props($page) as $name => $p) {
                // As in PHP, an untyped property has the default null, also without `= null`.
                if ([] !== $p->getAttributes(Path::class) && $p->hasDefaultValue()) {
                    $out[$name] = $p->getDefaultValue();
                }
            }
        } elseif (\function_exists($page)) {
            foreach ((new \ReflectionFunction($page))->getParameters() as $p) {
                if ($p->isDefaultValueAvailable()) {
                    $out[$p->getName()] = $p->getDefaultValue();
                }
            }
        }

        return $out;
    }

    /**
     * The #[Header] properties of a class page: they get the values of the request headers.
     *
     * @return array<string, string> property name => header name
     *
     * @throws \LogicException when a #[Header] property is wrong (see PropMetadata::props())
     */
    public function headerProps(string $page): array
    {
        if (isset($this->headers[$page])) {
            return $this->headers[$page];
        }

        if (!class_exists($page)) {
            return $this->headers[$page] = [];
        }

        $out = [];
        foreach ($this->props->props($page) as $name => $p) {
            $attribute = $p->getAttributes(Header::class)[0] ?? null;
            if (null !== $attribute) {
                $out[$name] = $attribute->newInstance()->name;
            }
        }

        return $this->headers[$page] = $out;
    }
}
