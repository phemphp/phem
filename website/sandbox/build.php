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

/*
 * Builds the sandbox of the docs website into website/public/sandbox/build/. Run it in the dev
 * image from the root of the repository: `make sandbox`.
 *
 * - app.tar.gz: the sandbox app (index.php, vendor/ and the compiled importmap). php-wasm runs it.
 * - assets/: the compiled assets of the app. The service worker serves them.
 * - examples/<doc>-<name>.json: the sources and the phemc output of each example of the docs.
 *   The website checks the sources against the code blocks (src/markdown/sandbox.ts).
 * - ui.json and ui/<example>.html: the Base UI components and their examples, for the Components
 *   pages of the website (src/pages/ui/[slug].astro). See uiFamilies() and uiPreviews().
 * - examples/ui.json: the phemc output of the previews. php-wasm runs the examples that send
 *   events with it, at /ui/<example>.
 *
 * An example is the code blocks of one doc with the same `sandbox` name:
 * ```php title="src/Ui/Counter.phem" sandbox="counter". The files of app/src/ complete each
 * example, and a block with the same path replaces the file. phemc compiles each example, and the
 * app renders its page at /: an example that does not compile or render stops the build.
 */

$root = dirname(__DIR__, 2);
$app = __DIR__.'/app';
$out = dirname(__DIR__).'/public/sandbox/build';

// The phem/phem of this checkout, with the files of its Composer dist (see .gitattributes).
// Composer does not install a path package inside its own directory, so the app gets a copy. A
// path package installs again only when it is missing: uncommitted changes go in too.
remove($app.'/var/package');
remove($app.'/vendor/phem/phem');

foreach (['bin/phemc', 'src', 'config', 'templates', 'assets/dist', 'assets/ui', 'assets/package.json', 'examples/ui', 'docs/ui.md', 'composer.json', 'LICENSE', 'README.md'] as $path) {
    is_dir($root.'/'.$path) ? copyDir($root.'/'.$path, $app.'/var/package/'.$path) : write($app.'/var/package/'.$path, file_get_contents($root.'/'.$path));
}

// The app: its packages and its compiled assets, as in production. The app has no lock file: it
// gets the dependencies of the phem/phem of this checkout.
run('composer update --no-dev --optimize-autoloader --no-interaction --no-progress --quiet', $app);
remove($app.'/public/assets');
run('php index.php importmap:install', $app, ['APP_ENV' => 'prod']);
// The Tailwind CSS of the previews of the Base UI examples (assets/styles/ui.css).
run('php index.php tailwind:build --minify', $app, ['APP_ENV' => 'prod']);
run('php index.php asset-map:compile', $app, ['APP_ENV' => 'prod']);

remove($out);
mkdir($out.'/examples', 0o777, true);
copyDir($app.'/public/assets', $out.'/assets');

// The examples of the docs: the docs/ and the changelog, as on the website.
$defaults = phemFiles($app.'/src');
$examples = examples([...glob($root.'/docs/*.md'), $root.'/CHANGELOG.md']);
$phemc = getenv('PHEMC_BIN') ?: 'phemc';

foreach ($examples as $id => $files) {
    $dir = $app.'/var/examples/'.$id;
    $sources = [...$defaults, ...$files];
    remove($dir);

    foreach ($sources as $path => $code) {
        write($dir.'/src/'.$path, $code);
    }

    run(sprintf('%s build %s --out %s --no-warmup --no-xdebug', escapeshellarg($phemc), escapeshellarg('var/examples/'.$id.'/src'), escapeshellarg('var/examples/'.$id.'/phem')), $app);

    // The page of the example renders with this output, as in the browser.
    remove($app.'/var/phem');
    remove($app.'/var/cache');
    copyDir($dir.'/phem', $app.'/var/phem');
    run('php index.php phem:render / > /dev/null', $app, ['APP_ENV' => 'prod']);

    $json = [
        'sources' => array_combine(array_map(static fn (string $path): string => 'src/'.$path, array_keys($sources)), array_map(static fn (string $code): string => rtrim($code, "\n"), $sources)),
        'files' => textFiles($dir.'/phem'),
    ];
    file_put_contents($out.'/examples/'.$id.'.json', json_encode($json, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
}

// The Base UI components and a static preview of each example (the Components pages).
$families = uiPreviews(uiFamilies($app, $phemc), $app, $phemc, $out);
file_put_contents($out.'/ui.json', json_encode(['families' => $families], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR));

remove($app.'/var/phem');
remove($app.'/var/cache');

// The app that php-wasm runs. Without the tests and the docs of the packages, and without the
// compiled assets: the service worker serves them. The JSON files of public/assets/ stay, because
// AssetMapper reads them in production.
$tar = new PharData($out.'/app.tar');
$tar->addFile($app.'/index.php', 'index.php');
$tar->addFile($app.'/importmap.php', 'importmap.php');
$tar->addFile($app.'/composer.json', 'composer.json');

foreach (glob($app.'/public/assets/*.json') as $file) {
    $tar->addFile($file, 'public/assets/'.basename($file));
}

$vendor = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app.'/vendor', FilesystemIterator::SKIP_DOTS));

foreach ($vendor as $file) {
    $path = substr($file->getPathname(), strlen($app) + 1);

    // The tests and the docs at the root of a package only: a class can be in a Test/ directory
    // (Twig\Node\Expression\Test\TrueTest).
    if (1 === preg_match('~^vendor/[^/]+/[^/]+/(tests?|Tests?|docs?|\.github)/|\.md$~', $path)) {
        continue;
    }

    $tar->addFile($file->getPathname(), $path);
}

$tar->compress(Phar::GZ);
unset($tar);
unlink($out.'/app.tar');

printf("sandbox: %d example(s), %d Base UI families, app.tar.gz %.1f MB\n", count($examples), count($families), filesize($out.'/app.tar.gz') / 1e6);

/**
 * The examples of the docs: the files of each `sandbox` name of each doc, by the id
 * `<doc>-<name>`. A later block with the same path replaces the earlier one.
 *
 * @param list<string> $docs
 *
 * @return array<string, array<string, string>>
 */
function examples(array $docs): array
{
    $examples = [];
    foreach ($docs as $doc) {
        foreach (codeBlocks(file_get_contents($doc)) as [$info, $code]) {
            if (1 !== preg_match('/^php\b.*\bsandbox="([a-z0-9-]+)"/', $info, $name)) {
                continue;
            }

            if (1 !== preg_match('/\btitle="src\/([^"]+\.phem)"/', $info, $path)) {
                fail(sprintf('%s: the sandbox block "%s" needs a title with the path of a .phem file in src/.', basename($doc), $name[1]));
            }

            $examples[basename($doc, '.md').'-'.$name[1]][$path[1]] = $code;
        }
    }

    return $examples;
}

/**
 * The fenced code blocks of a Markdown doc, as in CommonMark: a block in a longer fence (````md)
 * is text of that block, not a block of the doc. A fence in a list item has the indent of the
 * item, and its lines lose this indent.
 *
 * @return list<array{string, string}> the info string and the code of each block
 */
function codeBlocks(string $markdown): array
{
    $fence = null;
    $indent = 0;
    $info = $code = '';
    $blocks = [];
    foreach (explode("\n", $markdown) as $line) {
        if (null === $fence) {
            if (1 === preg_match('/^( *)(`{3,}|~{3,})(.*)$/', $line, $open)) {
                $indent = strlen($open[1]);
                $fence = $open[2];
                $info = trim($open[3]);
                $code = '';
            }

            continue;
        }

        if (1 === preg_match('/^ *'.$fence[0].'{'.strlen($fence).',}\s*$/', $line)) {
            $blocks[] = [$info, $code];
            $fence = null;

            continue;
        }

        $code .= preg_replace('/^ {0,'.$indent.'}/', '', $line)."\n";
    }

    return $blocks;
}

/**
 * @return array<string, string> the .phem files of a directory, by their relative path
 */
function phemFiles(string $dir): array
{
    $files = [];
    foreach (textFiles($dir) as $path => $content) {
        if (str_ends_with($path, '.phem')) {
            $files[$path] = $content;
        }
    }

    return $files;
}

/**
 * @return array<string, string> the files of a directory, by their relative path
 */
function textFiles(string $dir): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[substr($file->getPathname(), strlen($dir) + 1)] = file_get_contents($file->getPathname());
    }

    ksort($files);

    return $files;
}

/**
 * The Base UI components of phem/phem, from phemc: one family for each file of its examples
 * (examples/ui/Dialog.phem), in the alphabetical order.
 *
 * - name and slug: `Alert Dialog` and `alert-dialog` for AlertDialog.phem
 * - description: the first paragraph of the docblock of the hero example (`DialogHeroDemo`)
 * - import, doc and parts: the `use` statements, the docblock and the parts of the root component
 *   (`phemc components Dialog`), with the docblock and the props of each part. The root is the
 *   first component of the hero example with the name of the family (SwitchRoot for Switch).
 * - uses: the families that a recipe combines (Popover and Calendar for DatePicker). A recipe has
 *   no component with its name, so it has no parts: its page links to these families.
 * - examples: the other examples of the file, in its order. The title is the text of the first
 *   line of the docblock before its colon, and the code is the source that `phemc examples` shows.
 *
 * @return list<array<string, mixed>>
 */
function uiFamilies(string $app, string $phemc): array
{
    $examples = [];

    foreach (phemc($phemc, ['examples'], $app) as $summary) {
        if ('phem/phem' !== $summary['package']) {
            continue;
        }

        $example = phemc($phemc, ['examples', $summary['key']], $app);
        $examples[$example['family']][] = $example;
    }

    // The examples of a family in the order of their file: a function or a class.
    foreach ($examples as &$list) {
        $code = (string) file_get_contents($app.'/'.$list[0]['path']);
        $at = static fn (array $example): int => 1 === preg_match('/^(?:final )?(?:function|class) '.$example['name'].'\b/m', $code, $match, \PREG_OFFSET_CAPTURE) ? $match[0][1] : \PHP_INT_MAX;
        usort($list, static fn (array $a, array $b): int => $at($a) <=> $at($b));
    }

    unset($list);
    ksort($examples);

    $families = [];

    foreach ($examples as $family => $list) {
        $hero = array_values(array_filter($list, static fn (array $example): bool => str_ends_with($example['name'], 'HeroDemo')))[0] ?? fail(sprintf('The examples of %s have no hero example (%sHeroDemo).', $family, $family));
        $uses = array_map(static fn (string $fqcn): string => substr((string) strrchr('\\'.$fqcn, '\\'), 1), $hero['uses'] ?? []);
        if ([] === $uses) {
            fail(sprintf('The hero example %s uses no component: the build finds the root component of the family in it.', $hero['name']));
        }

        // The root component: the first component of the hero example with the name of the
        // family (SwitchRoot for Switch). A recipe has none.
        $name = array_values(array_filter($uses, static fn (string $name): bool => str_starts_with($name, $family)))[0] ?? null;
        $root = null === $name ? null : phemc($phemc, ['components', $name], $app);
        $names = null === $root ? [] : [$root['name'], ...treeNames($root['anatomy']['tree'] ?? ['name' => $root['name']]), ...$root['anatomy']['others'] ?? []];

        // The families of the components of a recipe, when they have a page: an icon has none.
        $combined = null === $root ? array_map(static fn (string $name): string => basename(phemc($phemc, ['components', $name], $app)['path'], '.phem'), $uses) : [];
        $combined = array_values(array_unique(array_filter($combined, static fn (string $name): bool => isset($examples[$name]))));

        $families[] = [
            'slug' => slug($family),
            'name' => title($family),
            'description' => $hero['doc'][0],
            'import' => $root['import'] ?? '',
            'doc' => $root['doc'] ?? [],
            'parts' => array_map(static function (string $name) use ($phemc, $app): array {
                $part = phemc($phemc, ['components', $name], $app);

                return ['name' => $part['name'], 'doc' => $part['doc'], 'props' => $part['props']];
            }, array_values(array_unique($names))),
            'uses' => array_map(static fn (string $name): array => ['name' => title($name), 'slug' => slug($name)], $combined),
            'examples' => array_map(static fn (array $example): array => [
                'name' => $example['name'],
                'slug' => slug(substr($example['name'], 0, -4)),
                'hero' => $example === $hero,
                'title' => rtrim(explode(':', $example['doc'][0], 2)[0], '.'),
                // The note of a hero example on what it shows ("The hero: …") is for the readers
                // of the source only.
                'doc' => array_values(array_filter(array_slice($example['doc'], 1), static fn (string $paragraph): bool => !str_starts_with($paragraph, 'The hero:'))),
                'code' => source($example),
            ], $list),
        ];
    }

    return $families;
}

/**
 * Renders a static page of each example of the families into ui/<example>.html. phemc compiles a
 * preview page for each example (the Preview layout of website/sandbox/ui/) with the examples of
 * phem/phem, and the app renders it, as in production. The URLs of the assets become the URLs of
 * the website (/sandbox/build/assets/): an attribute, a url() and each URL of a srcset.
 *
 * An example with a handler (`data-phem-on-…`), a bound field (`data-phem-bind`) or a poll sends
 * events: its `events` key is true, and php-wasm runs it with the phemc output of
 * examples/ui.json.
 *
 * @param list<array<string, mixed>> $families
 *
 * @return list<array<string, mixed>> the families, with the `events` key of each example
 */
function uiPreviews(array $families, string $app, string $phemc, string $out): array
{
    $src = $app.'/var/ui/src';
    remove($app.'/var/ui');
    write($src.'/Ui/Preview/Preview.phem', file_get_contents(__DIR__.'/ui/Preview.phem'));

    foreach ($families as $family) {
        foreach ($family['examples'] as $example) {
            $use = str_contains($example['code'], 'function '.$example['name'].'(') ? 'use function' : 'use';

            write($src.'/Ui/Preview/'.$example['name'].'Page.phem', <<<PHEM
                <?phem

                namespace App\\Ui\\Preview;

                use Phem\\Attribute\\Page;
                use Phem\\Node;

                {$use} Phem\\Ui\\Examples\\{$example['name']};

                #[Page('/ui/{$example['slug']}')]
                function {$example['name']}Page(): Node
                {
                    return (
                        <Preview title="{$family['name']}">
                            <{$example['name']} />
                        </Preview>
                    );
                }

                PHEM);
        }
    }

    run(sprintf('%s build var/ui/src --out var/ui/phem --no-warmup --no-xdebug --examples-of phem/phem', escapeshellarg($phemc)), $app);
    remove($app.'/var/phem');
    remove($app.'/var/cache');
    copyDir($app.'/var/ui/phem', $app.'/var/phem');

    foreach ($families as &$family) {
        foreach ($family['examples'] as &$example) {
            $file = $out.'/ui/'.$example['slug'].'.html';
            write($file, '');
            run(sprintf('php index.php phem:render %s > %s', escapeshellarg('/ui/'.$example['slug']), escapeshellarg($file)), $app, ['APP_ENV' => 'prod']);

            $html = (string) file_get_contents($file);
            file_put_contents($file, preg_replace('~(?<=["\'(]|, )/assets/~', '/sandbox/build/assets/', $html));
            $example['events'] = 1 === preg_match('/\sdata-phem-(on-[a-z-]+|bind|poll)[\s=>]/', $html);
        }
    }

    unset($family, $example);

    file_put_contents($out.'/examples/ui.json', json_encode(['files' => textFiles($app.'/var/ui/phem')], \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));

    return $families;
}

/**
 * The source of an example as `phemc examples` shows it: the `use` statements, the constants, the
 * example, and its helper components.
 *
 * @param array<string, mixed> $example
 */
function source(array $example): string
{
    $classes = array_filter($example['imports'] ?? [], static fn (string $use): bool => !str_starts_with($use, 'use function '));
    $functions = array_diff($example['imports'] ?? [], $classes);
    $uses = implode("\n\n", array_filter([implode("\n", $classes), implode("\n", $functions)]));

    return implode("\n\n", array_filter(['<?phem', $uses, ...$example['declarations'] ?? [], $example['code'], ...$example['helpers'] ?? []]))."\n";
}

/**
 * The names of the components of an anatomy tree of phemc, the root first.
 *
 * @param array{name: string, parts?: list<array<string, mixed>>} $tree
 *
 * @return list<string>
 */
function treeNames(array $tree): array
{
    return [$tree['name'], ...array_merge(...array_map('treeNames', $tree['parts'] ?? []))];
}

/** The title of a name: `Alert Dialog` for AlertDialog, `OTP Field` for OTPField. */
function title(string $name): string
{
    return trim((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', ' ', $name));
}

/** The slug of a name: `alert-dialog` for AlertDialog, `otp-field` for OTPField. */
function slug(string $name): string
{
    return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '-', $name));
}

/**
 * The JSON output of a phemc command of the project: `phemc examples --format json`.
 *
 * @param list<string> $args
 */
function phemc(string $phemc, array $args, string $cwd): mixed
{
    $command = implode(' ', array_map('escapeshellarg', [$phemc, ...$args, '--format', 'json']));
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => \STDERR], $pipes, $cwd);
    $json = stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    if (0 !== proc_close($process)) {
        fail(sprintf('"%s" failed.', $command));
    }

    return json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR);
}

/**
 * @param array<string, string> $env
 */
function run(string $command, string $cwd, array $env = []): void
{
    $process = proc_open($command, [1 => \STDOUT, 2 => \STDERR], $pipes, $cwd, [...getenv(), ...$env]);

    if (0 !== proc_close($process)) {
        fail(sprintf('"%s" failed.', $command));
    }
}

function write(string $file, string $content): void
{
    if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0o777, true);
    }

    file_put_contents($file, $content);
}

function copyDir(string $from, string $to): void
{
    foreach (textFiles($from) as $path => $content) {
        write($to.'/'.$path, $content);
    }
}

function remove(string $path): void
{
    if (!file_exists($path)) {
        return;
    }

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }

    rmdir($path);
}

function fail(string $message): never
{
    fwrite(\STDERR, 'sandbox: '.$message."\n");

    exit(1);
}
