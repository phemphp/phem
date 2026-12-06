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

namespace App\Tests\BaseUi;

use App\Tests\E2eTestCase;
use Playwright\Exception\TimeoutException;
use Playwright\Page\PageInterface;

/**
 * A test of the examples of the Phem\Ui components, with their Tailwind CSS and their controllers.
 * The page of a family (src/BaseUi/, from bin/base-ui-pages) has a region for each example: the
 * hero example is the region "Demo", and another example has the title of its docblock.
 */
abstract class BaseUiTestCase extends E2eTestCase
{
    /** The controllers that are not connected: `name` on the element `tag`. */
    private const string NOT_CONNECTED = <<<'JS'
        () => window.Stimulus ? [...document.querySelectorAll('[data-controller]')].flatMap((el) =>
            el.dataset.controller.split(/\s+/).filter(Boolean)
                .filter((name) => !window.Stimulus.getControllerForElementAndIdentifier(el, name))
                .map((name) => `${name} on <${el.localName}>`)) : ['Stimulus (window.Stimulus is not set)']
        JS;

    /**
     * The slug of each family, from the pages of src/BaseUi/: `alert-dialog` for
     * AlertDialogPage.phem.
     *
     * @return list<string>
     */
    protected static function families(): array
    {
        $slugs = [];

        foreach (glob(\dirname(__DIR__, 2).'/src/BaseUi/*Page.phem') ?: [] as $file) {
            $slugs[] = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '-', basename($file, 'Page.phem')));
        }

        // bin/test writes the pages: a run of PHPUnit with no pages checks nothing.
        self::assertNotEmpty($slugs, 'src/BaseUi/ has no pages: run bin/base-ui-pages (bin/test runs it).');

        return $slugs;
    }

    /**
     * Opens the page of a family, for example `visitComponent('alert-dialog')`. With
     * `$newBrowser`, the page has its own browser: its storage and its media stay in the test.
     */
    protected function visitComponent(string $slug, bool $newBrowser = false): PageInterface
    {
        $page = $newBrowser ? $this->visitInNewBrowser('/base-ui/'.$slug) : $this->visit('/base-ui/'.$slug);
        self::assertResponseIsSuccessful();

        // The controllers are lazy: wait until each controller of the page is connected. A
        // controller that is not enabled in controllers.json never connects: the test names it.
        try {
            $page->waitForFunction('() => ('.self::NOT_CONNECTED.')().length === 0', null, ['timeout' => 10_000]);
        } catch (TimeoutException) {
            self::fail('These controllers did not connect: '.implode(', ', $page->evaluate(self::NOT_CONNECTED)).'.');
        }

        return $page;
    }
}
