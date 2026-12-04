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

namespace Phem\DependencyInjection;

use Phem\Dom\TailwindMerge\Support\ClassMapCompiler;
use Phem\Dom\TailwindMerge\Support\Config;

/**
 * The class map of TailwindMerge for a custom theme, compiled when the container builds. The
 * container keeps it as a constant array, so no request builds it again.
 *
 * @phpstan-import-type CompiledClassMap from ClassMapCompiler
 */
final class TailwindClassMap
{
    /**
     * @param array<string, list<string>> $theme the custom names by theme key
     *
     * @return CompiledClassMap|null null when the map has a closure, which the container cannot dump
     */
    public static function compile(array $theme): ?array
    {
        // The configuration of TailwindMerge is global: restore it after the compilation.
        Config::setAdditionalConfig(['theme' => $theme]);

        try {
            $configuration = Config::getMergedConfig();
            $classMap = ClassMapCompiler::compile($configuration['classGroups'], $configuration['theme']);
        } finally {
            Config::reset();
        }

        foreach ($classMap['validators'] as $validators) {
            foreach ($validators as [$validator]) {
                if ($validator instanceof \Closure) {
                    return null;
                }
            }
        }

        return $classMap;
    }
}
