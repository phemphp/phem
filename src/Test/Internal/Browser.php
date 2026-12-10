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

namespace Phem\Test\Internal;

use Phem\Test\ComponentTester;

/**
 * One browser of a test: its cookies, and its pages (see Phem\Test\InteractsWithPhem::visit()).
 *
 * @internal
 */
final class Browser
{
    /**
     * @param \Closure(self, string, ?FormSubmission): ComponentTester $load loads a URL as a page of the browser, or sends a form to it
     */
    public function __construct(
        private readonly \Closure $load,
        private readonly CookieJar $cookies = new CookieJar(),
    ) {
    }

    /**
     * Opens a URL in a new tab. The cookies go to the browser first, for the host of the URL.
     *
     * @param string                $from    the URL of the page that opens it, or "" for the first page
     * @param array<string, string> $cookies name => value
     */
    public function open(string $from, string $uri, array $cookies = []): ComponentTester
    {
        $url = RelativeUrl::resolve($from, $uri);
        $this->cookies->add($url, $cookies);

        return ($this->load)($this, $url, null);
    }

    /**
     * Sends a form as the browser does, in this tab of the browser: the response is the next page.
     */
    public function submit(FormSubmission $submission): ComponentTester
    {
        return ($this->load)($this, $submission->url, $submission);
    }

    /**
     * The cookies that the browser sends to a URL, by name.
     *
     * @return array<string, string>
     */
    public function cookies(string $url): array
    {
        $cookies = $this->cookies->for($url);
        ksort($cookies, \SORT_STRING);

        return $cookies;
    }

    /**
     * The cookies of the browser, for the requests of its pages.
     */
    public function jar(): CookieJar
    {
        return $this->cookies;
    }
}
