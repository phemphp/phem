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

namespace Phem\Tests\Runtime;

use PHPUnit\Framework\TestCase;

/**
 * Before the client starts, the browser submits a form with a handler itself. Its fields must not
 * go in the URL (tests/Fixtures/app/src/Ui/Form/SubmitMethodPage.phem).
 */
final class SubmitMethodTest extends TestCase
{
    use FixtureApp;

    public function testAFormWithASubmitHandlerHasTheMethodPost(): void
    {
        $html = (string) $this->request('GET', '/submit-method')->getContent();
        $methods = [];
        preg_match_all('#<(?:form|div) id="(\w+)"([^>]*)>#', $html, $elements, \PREG_SET_ORDER);
        foreach ($elements as [, $id, $attributes]) {
            preg_match_all('/ method="([^"]*)"/', $attributes, $m);
            $methods[$id] = [str_contains($attributes, ' data-phem-on-submit="'), $m[1]];
        }

        self::assertSame([
            'save' => [true, ['post']],
            'own' => [true, ['get']],
            'off' => [false, []],
            'none' => [false, []],
            'spread' => [true, ['post']],
            'spreadHandler' => [true, ['post']],
            'spreadOwn' => [true, ['get']],
            'spreadOff' => [false, []],
            'around' => [true, []],
        ], array_intersect_key($methods, array_flip(['save', 'own', 'off', 'none', 'spread', 'spreadHandler', 'spreadOwn', 'spreadOff', 'around'])));
    }

    public function testAFormThatTheBrowserSubmitsGetsThePageAgain(): void
    {
        foreach (['application/x-www-form-urlencoded', 'multipart/form-data; boundary=x'] as $type) {
            $response = $this->request('POST', '/submit-method?tab=2', 'password=s3cret', ['CONTENT_TYPE' => $type]);

            self::assertSame(303, $response->getStatusCode());
            self::assertSame('http://localhost/submit-method?tab=2', $response->headers->get('Location'));
            self::assertStringNotContainsString('s3cret', (string) $response->getContent());
        }

        $response = $this->request('POST', '/submit-method', '{}');
        self::assertSame(405, $response->getStatusCode(), 'not a form');
        self::assertSame('GET', $response->headers->get('Allow'));
    }
}
