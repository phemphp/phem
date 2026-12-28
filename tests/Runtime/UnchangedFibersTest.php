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

use Phem\State\PageState;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The answer of an event has only a placeholder for a component that rendered again with the same
 * HTML (see tests/Fixtures/app/src/Ui/Unchanged).
 */
final class UnchangedFibersTest extends TestCase
{
    use FixtureApp;

    private string $page = '';
    private string $streams = '';

    public function fixtureKernel(): TestKernel
    {
        if (null === $this->kernel) {
            $this->kernel = new TestKernel('nodebug', false);
            $this->kernel->boot();
        }

        return $this->kernel;
    }

    protected function setUp(): void
    {
        $this->bump('/unchanged');

        self::assertStringContainsString('Bump 1', $this->streams);
    }

    public function testAComponentWithTheSameHtmlIsAPlaceholder(): void
    {
        self::assertStringContainsString($this->placeholder('same'), $this->streams);
        self::assertStringNotContainsString('<b>Same</b>', $this->streams);
        self::assertStringNotContainsString($this->placeholder('inner'), $this->streams, 'the browser keeps the element with all the components in it');
    }

    public function testAComponentWithTheSameHtmlInAChangedOneIsAPlaceholder(): void
    {
        self::assertStringContainsString('Around 1 '.$this->placeholder('deep'), $this->streams);
        self::assertStringNotContainsString('<b>Deep</b>', $this->streams);
    }

    /**
     * @param array<string, mixed> $event
     */
    #[TestWith([['type' => 'click', 'form' => ['title' => 'Draft']]])]
    #[TestWith([['type' => 'click', 'checked' => true]])]
    #[TestWith([['type' => 'change', 'value' => 'Draft']])]
    public function testAComponentWithAFieldWithNoBindIsInTheAnswerOfAnEventOfAField(array $event): void
    {
        $this->bump('/unchanged', $event);

        // The morph gives the field the value of the server render again.
        self::assertStringContainsString('<section id="card-field" data-phem-c="'.$this->id('field').'"><input name="title"></section>', $this->streams);
    }

    /**
     * @param array<string, mixed> $event
     */
    #[TestWith([['type' => 'click', 'value' => '', 'checked' => null, 'form' => null]])]
    #[TestWith([['type' => 'poll', 'value' => null, 'checked' => null, 'form' => null]])]
    public function testAComponentWithAFieldIsAPlaceholderForAnEventOutsideAForm(array $event): void
    {
        $this->bump('/unchanged', $event);

        self::assertStringContainsString($this->placeholder('field'), $this->streams, 'the browser keeps what the user typed');
    }

    public function testAComponentWithAChildThatItDoesNotPrintIsAPlaceholder(): void
    {
        self::assertStringContainsString($this->placeholder('reader'), $this->streams);
        self::assertStringNotContainsString('Unread', $this->page.$this->streams);
    }

    public function testAComponentWithABoundFieldIsAPlaceholder(): void
    {
        self::assertStringContainsString($this->placeholder('bound'), $this->streams);
    }

    #[TestWith(['/unchanged'])]
    #[TestWith(['/unchanged/room'])]
    public function testAComponentWithNewBroadcastKeysIsInTheAnswer(string $url): void
    {
        $this->bump($url);

        self::assertSame(1, preg_match('/<p (data-phem-c="[^"]+") data-phem-broadcast="([^"]+)">Room/', $this->page, $before));
        self::assertSame(1, preg_match('/<p '.$before[1].' data-phem-broadcast="([^"]+)">Room/', $this->streams, $after), 'the same HTML, and the keys of another room');
        self::assertNotSame($before[2], $after[1]);
    }

    /**
     * Loads a page and sends an event of its button.
     *
     * @param array<string, mixed> $event
     */
    private function bump(string $url, array $event = ['type' => 'click']): void
    {
        $this->page = (string) $this->request('GET', $url)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $this->page, $root));
        self::assertSame(1, preg_match('/<button id="bump"[^>]*data-phem-on-click="([^"]+)"/', $this->page, $button));

        $state = html_entity_decode($root[1]);
        $shape = PageState::fromArray((array) json_decode($state, true))->shape;
        $missing = array_values(array_filter(array_keys($shape->fibers), fn (string $id): bool => null !== $shape->hashOf($id) && !str_contains($this->page, 'data-phem-c="'.$id.'"')));

        $response = $this->event($url, ['state' => $state, 'signature' => $root[2], 'handler' => $button[1], 'event' => $event, 'missing' => $missing]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $this->streams = json_decode((string) $response->getContent(), true)['streams'];
    }

    private function placeholder(string $card): string
    {
        return '<template data-phem-keep="'.$this->id($card).'"></template>';
    }

    private function id(string $card): string
    {
        self::assertSame(1, preg_match('/<section id="card-'.$card.'" data-phem-c="([^"]+)"/', $this->page, $m), $card);

        return $m[1];
    }
}
