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
 * The browser submits a form with a handler itself while the JavaScript of the page loads. The
 * fields, which can have a password, must not go in the URL.
 */
final class SubmitBeforeClientTest extends E2eTestCase
{
    /**
     * The FrankenPHP server of the tests: the browser sends the POST of the form to it.
     */
    private const URL = 'http://localhost:8001/guestbook/early-submit?tab=2';

    public function testTheFieldsStayOutOfTheUrl(): void
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);

        $page = $this->track($context->newPage());
        $page->route('**/*.js', static fn ($route) => $route->abort());
        $page->goto(self::URL);
        $page->evaluate('() => { window.firstPage = true }');

        $page->locator('input[name=text]')->fill('s3cret');
        $page->locator('#sign')->click();

        // The browser loads the page again.
        $page->waitForFunction('() => window.firstPage === undefined && document.querySelector("#sign") !== null');
        self::assertSame(self::URL, $page->url());
        expect($page->locator('input[name=text]'))->toHaveValue('');
    }
}
