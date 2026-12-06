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

namespace App\Tests;

use function Playwright\Testing\expect;

/**
 * The `<Head>` tags of a page: the title and the meta tags in the browser, and the early hints
 * of its `<link>` tags.
 */
final class HeadTest extends E2eTestCase
{
    /**
     * The real server of the e2e app (see public/index.php): FrankenPHP sends the 103.
     */
    private const URL = 'http://localhost:8001';

    /**
     * The request after a render of the URL gets its hints in a 103, before the page renders.
     * The test reads the raw responses of the server over HTTP/2 with no TLS (h2c, see
     * Caddyfile): a 103 goes only over HTTP/2 and HTTP/3.
     */
    public function testTheServerSendsTheHintsOfTheLastRenderInA103(): void
    {
        $this->get('/head/preload', \CURL_HTTP_VERSION_2_PRIOR_KNOWLEDGE);
        $heads = $this->get('/head/preload', \CURL_HTTP_VERSION_2_PRIOR_KNOWLEDGE);

        $link = 'link: <https://cdn.example.com>; rel="preconnect"';
        self::assertCount(2, $heads, 'a 103, then the response');
        self::assertMatchesRegularExpression('#^HTTP/2 103 ?\r\n#', $heads[0]);
        self::assertStringContainsString($link."\r\n", strtolower($heads[0]));
        self::assertMatchesRegularExpression('#^HTTP/2 200 ?\r\n#', $heads[1]);
        self::assertSame(1, substr_count(strtolower($heads[1]), "\r\nlink: "), 'the response has the Link header of its own render once');
        self::assertStringContainsString($link."\r\n", strtolower($heads[1]));
    }

    /**
     * Some HTTP/1.1 clients read a 103 as the final response, and the browsers ignore it.
     */
    public function testHttp1GetsNoEarlyHints(): void
    {
        $this->get('/head/preload', \CURL_HTTP_VERSION_2_PRIOR_KNOWLEDGE);
        $heads = $this->get('/head/preload', \CURL_HTTP_VERSION_1_1);

        self::assertCount(1, $heads);
        self::assertMatchesRegularExpression('#^HTTP/1\.1 200 OK\r\n#', $heads[0]);
        self::assertStringContainsString('link: <https://cdn.example.com>; rel="preconnect"'."\r\n", strtolower($heads[0]));
    }

    public function testTheTitleOfThePageReplacesTheTitleOfTheDocument(): void
    {
        $page = $this->visit('/head');
        self::assertResponseIsSuccessful();

        expect($page)->toHaveTitle('(3) Inbox');
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll("title").length'));
    }

    public function testAnEventUpdatesTheTitleAndTheMetaTags(): void
    {
        $page = $this->visit('/head');
        $page->evaluate('() => { window.loaded = true }');

        $page->locator('#read')->click();
        expect($page->locator('#unread'))->toHaveExactText('2');

        expect($page)->toHaveTitle('(2) Inbox');
        self::assertSame('2 unread messages', $page->evaluate('() => document.querySelector("meta[name=description]").content'));
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll("meta[name=description]").length'));
        self::assertTrue($page->evaluate('() => window.loaded === true'), 'no reload');
    }

    public function testTheTitleOfThePageComesBackWhenADeeperComponentGoesAway(): void
    {
        $page = $this->visit('/head/reader');
        expect($page)->toHaveTitle('Hello');

        $page->locator('#close')->click();
        expect($page->locator('#reader'))->toHaveCount(0);

        expect($page)->toHaveTitle('Inbox');
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll("title").length'));
    }

    public function testABoundaryThatLoadsUpdatesTheTitle(): void
    {
        $page = $this->visit('/head/lazy');
        self::assertResponseIsSuccessful();

        expect($page->locator('#report'))->toBeVisible();
        expect($page)->toHaveTitle('Report ready');
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll("title").length'));
    }

    /**
     * The header blocks of the responses of a GET request to the real server: the informational
     * responses, then the final response.
     *
     * @return list<string>
     */
    private function get(string $path, int $version): array
    {
        $heads = [''];
        $curl = curl_init(self::URL.$path);
        curl_setopt_array($curl, [
            \CURLOPT_HTTP_VERSION => $version,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_TIMEOUT => 10,
            // A blank line ends a block.
            \CURLOPT_HEADERFUNCTION => static function (\CurlHandle $curl, string $line) use (&$heads): int {
                if ("\r\n" === $line) {
                    $heads[] = '';
                } else {
                    $heads[\count($heads) - 1] .= $line;
                }

                return \strlen($line);
            },
        ]);

        self::assertIsString(curl_exec($curl), curl_error($curl));

        return array_values(array_filter($heads, static fn (string $head): bool => '' !== $head));
    }
}
