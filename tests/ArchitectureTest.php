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

namespace Phem\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** The rules between the parts of the package (see CLAUDE.md). */
final class ArchitectureTest extends TestCase
{
    /**
     * The Base UI components (src/Ui/) use the core, and the core does not know them.
     */
    public function testTheCoreDoesNotUseTheComponents(): void
    {
        $files = Finder::create()->files()->name('*.php')->in([__DIR__.'/../src', __DIR__.'/../config'])->notPath('/^Ui\//');

        $uses = [];
        foreach ($files as $file) {
            foreach (self::componentNames($file->getContents()) as $line => $name) {
                $uses[] = \sprintf('%s:%d uses %s', $file->getFilename(), $line, $name);
            }
        }

        self::assertGreaterThan(300, \count($files), 'the test reads the files of the core');
        self::assertSame([], $uses);
    }

    public function testTheNamesOfTheComponentsAreFound(): void
    {
        $code = <<<'PHP'
            <?php
            namespace Phem\Rendering;
            use Phem\Ui\Button;
            // Phem\Ui\Comment
            use Phem\{Html, Ui\Card};
            $a = \Phem\Ui\Chart::class;
            $b = 'Phem\Ui\Menu';
            $c = \Phem\UiOther::class;
            PHP;

        self::assertSame([3 => 'Phem\Ui\Button', 5 => 'Ui\Card', 6 => '\Phem\Ui\Chart', 7 => "'Phem\\Ui\\Menu'"], self::componentNames($code));
    }

    /**
     * The names of the namespace of the components in the code, and in its strings that are only a
     * name.
     *
     * @return array<int, string> line => name
     */
    private static function componentNames(string $code): array
    {
        $names = [];
        foreach (\PhpToken::tokenize($code) as $token) {
            if ($token->is([\T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED, \T_NAME_RELATIVE, \T_CONSTANT_ENCAPSED_STRING]) && 1 === preg_match('/^[\'"]?\\\\?(?:Phem\\\\+)?Ui\\\\+\w+(?:\\\\+\w+)*[\'"]?$/', $token->text)) {
                $names[$token->line] = $token->text;
            }
        }

        return $names;
    }
}
