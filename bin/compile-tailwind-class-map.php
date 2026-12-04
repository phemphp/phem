<?php

declare(strict_types=1);

/*
 * This file is a copy of bin/compile-class-map.php of tales-from-a-dev/tailwind-merge-php v0.5.1
 * (https://github.com/tales-from-a-dev/tailwind-merge-php). Phem changed the namespace and the
 * paths.
 *
 * (c) Sandro Gehri <sandrogehri@gmail.com>
 * (c) Tales from a Dev <romain@talesfroma.dev>
 *
 * For the full copyright and license information, please view the LICENSE file in
 * src/Dom/TailwindMerge (MIT).
 */

/*
 * Regenerates src/Dom/TailwindMerge/Support/DefaultClassMap.php from Config::getDefaultConfig().
 * Run with `php bin/compile-tailwind-class-map.php` after any change to the default class
 * groups or theme; ClassMapCompilerTest fails while the file is stale.
 */

use Phem\Dom\TailwindMerge\Support\ClassMapCompiler;
use Phem\Dom\TailwindMerge\Support\Config;

require __DIR__.'/../vendor/autoload.php';

$configuration = Config::getDefaultConfig();
$compiledClassMap = ClassMapCompiler::compile($configuration['classGroups'], $configuration['theme']);

$target = __DIR__.'/../src/Dom/TailwindMerge/Support/DefaultClassMap.php';
file_put_contents($target, ClassMapCompiler::toSource($compiledClassMap));

printf(
    "%s: %d literals, %d validator nodes\n",
    realpath($target),
    count($compiledClassMap['literals']),
    count($compiledClassMap['validators']),
);
