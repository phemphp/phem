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

    run(sprintf('%s build %s --out %s --no-warmup', escapeshellarg($phemc), escapeshellarg('var/examples/'.$id.'/src'), escapeshellarg('var/examples/'.$id.'/phem')), $app);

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

    if (1 === preg_match('~/(tests?|Tests?|docs?|\.github)/|\.md$~', $path)) {
        continue;
    }

    $tar->addFile($file->getPathname(), $path);
}

$tar->compress(Phar::GZ);
unset($tar);
unlink($out.'/app.tar');

printf("sandbox: %d example(s), app.tar.gz %.1f MB\n", count($examples), filesize($out.'/app.tar.gz') / 1e6);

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
