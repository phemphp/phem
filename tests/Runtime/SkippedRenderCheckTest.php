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
 * With `kernel.debug`, the dev-mode check reports a kept component whose render() is not pure
 * (see Phem\Rendering\SkippedRenderCheck).
 */
final class SkippedRenderCheckTest extends TestCase
{
    use FixtureApp;
    use SkipPage;

    public function testTheDevModeCheckReportsAKeptComponentThatChanged(): void
    {
        $data = $this->click('change');

        self::assertStringNotContainsString('Impure 1', $data['streams'], 'the impure component is kept: it shows old data');
        self::assertCount(1, $data['warnings'] ?? []);
        self::assertStringStartsWith('<Impure> did not render again after the event, but its HTML is not the same now.', $data['warnings'][0]);
    }

    public function testNoWarningForPureComponents(): void
    {
        $data = $this->click('bump');

        self::assertArrayNotHasKey('warnings', $data);
    }

    /** The child of a component that hears the event renders in the round of its parent. */
    public function testNoWarningForTheChildOfAListener(): void
    {
        $html = (string) $this->request('GET', '/listen')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/<button id="add"[^>]*data-phem-on-click="([^"]+)"/', $html, $h));

        $response = $this->event('/listen', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $h[1], 'event' => ['type' => 'click']]);
        $data = json_decode((string) $response->getContent(), true);

        self::assertMatchesRegularExpression('/id="amount"[^>]*>10</', $data['streams'] ?? (string) $response->getContent());
        self::assertArrayNotHasKey('warnings', $data);
    }
}
