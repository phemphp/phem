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

use Phem\Manifest\Manifest;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The pages and the components of the manifest, for the passes that read their attributes. The
 * file of a function page or component rebuilds the container when its attributes change: a
 * function is no service.
 */
final class ManifestNames
{
    /**
     * @return list<string>
     */
    public static function of(ContainerBuilder $container): array
    {
        $buildDir = $container->getParameterBag()->resolveValue($container->getParameter('phem.build_dir'));
        $manifest = new Manifest($buildDir);
        if (!$manifest->exists()) {
            return [];
        }

        $names = [...$manifest->pages()];
        foreach ($manifest->components() as $def) {
            $names[] = $def->fqcn;
        }

        $names = array_values(array_unique($names));

        foreach ($names as $name) {
            if (\function_exists($name) && false !== $file = new \ReflectionFunction($name)->getFileName()) {
                $container->addResource(new FileResource($file));
            }
        }

        return $names;
    }
}
