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

use Phem\State\StateJson;
use Phem\Tests\Fixtures\Renders;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Error\RuntimeError;

/**
 * A draft object in a #[State] property (see Phem\State\StateObjects and the `draft` fixture
 * page): the state keeps its JSON value, a bound path sets its properties, and a change in place
 * renders the children that get it.
 *
 * With no `kernel.debug`: the dev-mode check renders the full page again (see SkipTest).
 */
final class DraftStateTest extends TestCase
{
    use FixtureApp;

    private string $html = '';
    private string $state = '';
    private string $signature = '';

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
        Renders::reset();

        $this->html = (string) $this->request('GET', '/draft')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $this->html, $m), $this->html);
        $this->state = html_entity_decode($m[1]);
        $this->signature = $m[2];

        Renders::$counts = [];
    }

    public function testTheStateKeepsTheJsonValueOfTheDraft(): void
    {
        self::assertSame(['name' => 'Rex', 'age' => null, 'size' => 's', 'born' => '2020-05-17T00:00:00+02:00', 'home' => ['city' => 'Oslo'], 'toys' => [['name' => 'Ball', 'count' => 1, 'bought' => null], ['name' => '', 'count' => 1, 'bought' => null]], 'kind' => 'dog'], $this->formState()['draft']);
        self::assertStringContainsString('value="Rex"', $this->html);
        self::assertStringContainsString('value="2020-05-17"', $this->html, 'a date input shows the date in its format');
        self::assertMatchesRegularExpression('#<p id="card"[^>]*>Rex from Oslo</p>#', $this->html);
    }

    public function testABoundPathSetsAPropertyOfTheDraft(): void
    {
        $data = $this->send(null, [
            $this->bindKey('name') => 'Bella',
            $this->bindKey('age') => '4',
            $this->bindKey('size') => 'l',
            $this->bindKey('born') => '2022-01-31',
            $this->bindKey('city') => 'Bergen',
        ]);

        $draft = $this->formState()['draft'];
        self::assertSame(['name' => 'Bella', 'age' => 4, 'size' => 'l', 'born' => '2022-01-31T00:00:00+02:00', 'home' => ['city' => 'Bergen'], 'toys' => [['name' => 'Ball', 'count' => 1, 'bought' => null], ['name' => '', 'count' => 1, 'bought' => null]], 'kind' => 'dog'], $draft);
        self::assertStringContainsString('Bella from Bergen', $data['streams'], 'the child gets the changed draft');
        self::assertSame(1, Renders::of('PetCard'), 'the first pass finds the bound fields in the page itself, so only the second pass renders the child');
    }

    public function testABoundPathSetsAPropertyOfAnItem(): void
    {
        $this->send(null, [
            $this->bindKey('toy0') => 'Bone',
            $this->bindKey('count0') => '3',
            $this->bindKey('bought0') => '2022-01-31',
        ]);

        // No current date: the date gets the default timezone.
        $bought = new \DateTimeImmutable('2022-01-31')->format(\DATE_ATOM);
        self::assertSame(['name' => 'Bone', 'count' => 3, 'bought' => $bought], $this->formState()['draft']['toys'][0], 'the date in the ISO format: the item is a PetToy object, not an array');
    }

    public function testABoundPathRejectsABadValueOfAnItem(): void
    {
        $this->send(null, [$this->bindKey('count0') => 'abc']);

        self::assertSame(1, $this->formState()['draft']['toys'][0]['count']);
    }

    public function testTheErrorsOfAnItemHaveThePathOfTheBoundField(): void
    {
        $data = $this->send(null, [$this->bindKey('toy0') => '', $this->bindKey('count0') => '0']);

        self::assertStringContainsString('Give a toy.', $data['streams'], '#[Assert\Valid] finds the PetToy objects');
        self::assertStringContainsString('Give a count above 0.', $data['streams']);
        self::assertStringContainsString('-draft-toys-0-name-error"', $data['streams']);
        self::assertStringContainsString('-draft-toys-0-count-error"', $data['streams']);
        self::assertStringNotContainsString('-draft-toys-1-name-error"', $data['streams'], 'the user did not touch the second toy');
    }

    public function testAHandlerAddsAnItem(): void
    {
        $data = $this->send('add-toy', []);

        self::assertCount(3, $this->formState()['draft']['toys']);

        $this->send(null, [$this->bindKey('bought2', $data['streams']) => '2022-01-31']);

        $bought = new \DateTimeImmutable('2022-01-31')->format(\DATE_ATOM);
        self::assertSame(['name' => '', 'count' => 1, 'bought' => $bought], $this->formState()['draft']['toys'][2], 'the new toy restores as a PetToy object');
    }

    public function testAHandlerRemovesAnItemAndItsErrors(): void
    {
        $data = $this->send(null, [$this->bindKey('toy0') => '']);
        self::assertStringContainsString('Give a toy.', $data['streams']);

        $data = $this->send('remove-toy-0', []);

        self::assertSame([['name' => '', 'count' => 1, 'bought' => null]], $this->formState()['draft']['toys'], 'the toy with the empty name moves to the index 0');
        self::assertStringNotContainsString('Give a toy.', $data['streams'], 'the toy at the index 0 does not get the error of the removed toy');
        self::assertStringNotContainsString('draft.toys', json_encode($this->formState()['validation'], \JSON_THROW_ON_ERROR));
    }

    public function testABoundPathSetsOnlyAPropertyThatCanBeWritten(): void
    {
        $name = $this->bindKey('name');
        $fiber = substr($name, 0, (int) strpos($name, '.'));

        $this->send(null, [
            $this->bindKey('kind') => 'cat',
            $fiber.'.draft["other"]' => 'x',
            $this->bindKey('age') => 'abc',
            $this->bindKey('born') => 'not a date',
        ]);

        $draft = $this->formState()['draft'];
        self::assertSame('dog', $draft['kind'], 'a readonly property');
        self::assertArrayNotHasKey('other', $draft);
        self::assertNull($draft['age'], 'text for an int');
        self::assertSame('2020-05-17T00:00:00+02:00', $draft['born'], 'text for a date');
    }

    public function testAChangeInPlaceRendersTheChild(): void
    {
        $data = $this->send('rename', []);

        self::assertSame('Max', $this->formState()['draft']['name']);
        self::assertStringContainsString('Max from Oslo', $data['streams']);
        self::assertSame(1, Renders::of('PetCard'), 'the handler changed a copy: the child gets another object');
    }

    public function testAChildChangesTheDraftOfItsParent(): void
    {
        $data = $this->send('shout', []);

        self::assertSame('REX', $this->formState()['draft']['name'], 'the child changed the object of the parent state');
        self::assertStringContainsString('REX from Oslo', $data['streams'], 'the parent renders, and the other child gets the changed draft');
    }

    public function testABoundDateKeepsTheTimezoneOfTheCurrentDate(): void
    {
        $this->send(null, [$this->bindKey('born') => '2022-01-31']);

        self::assertSame('2022-01-31T00:00:00+02:00', $this->formState()['draft']['born']);
    }

    /**
     * The formats of Attributes::bindValue(), for each `type` of a date input.
     */
    #[DataProvider('inputDates')]
    public function testABoundDateReadsTheFormatOfEachInputType(string $text, string $date): void
    {
        $this->send(null, [$this->bindKey('born') => $text]);

        self::assertSame($date, $this->formState()['draft']['born']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function inputDates(): iterable
    {
        yield 'date' => ['2022-01-31', '2022-01-31T00:00:00+02:00'];
        yield 'datetime-local' => ['2022-01-31T09:30', '2022-01-31T09:30:00+02:00'];
        yield 'month' => ['2022-01', '2022-01-01T00:00:00+02:00'];
        yield 'week' => ['2022-W05', '2022-01-31T00:00:00+02:00'];
    }

    public function testAPathCannotGoIntoAnEnum(): void
    {
        $error = $this->renderError('/draft-enum-path');

        self::assertInstanceOf(\LogicException::class, $error);
        self::assertStringContainsString('is the enum Phem\Tests\Fixtures\Size. Bind the enum itself', $error->getMessage());
    }

    public function testAPathGoesIntoAnObjectOnlyInAPropertyOfAClass(): void
    {
        $error = $this->renderError('/draft-array-object');

        self::assertInstanceOf(\LogicException::class, $error);
        self::assertStringContainsString('is a Phem\Tests\Fixtures\PetDraft object. A path goes into an object only in a property whose type is a class', $error->getMessage());
    }

    public function testAnUnchangedDraftKeepsTheChild(): void
    {
        $data = $this->send('save', []);

        self::assertSame(1, $this->formState()['saves']);
        self::assertStringContainsString('Save 1', $data['streams']);
        self::assertSame(0, Renders::of('PetCard'), 'the draft did not change: the child gets the same object');
    }

    public function testTheErrorsOfTheDraftHaveThePathOfTheBoundField(): void
    {
        $data = $this->send(null, [$this->bindKey('name') => '', $this->bindKey('city') => 'X']);

        self::assertStringContainsString('Give a name.', $data['streams']);
        self::assertStringContainsString('Too short.', $data['streams']);
    }

    /**
     * The error of a page that fails while Twig renders it, with no error page around it. Twig
     * wraps the error in a RuntimeError.
     */
    private function renderError(string $uri): ?\Throwable
    {
        try {
            $this->fixtureKernel()->handle(Request::create($uri), catch: false);
        } catch (RuntimeError $e) {
            return $e->getPrevious();
        }

        self::fail(\sprintf('The page "%s" renders with no error.', $uri));
    }

    /** @return array<string, mixed> the state of the PetForm component */
    private function formState(): array
    {
        foreach (json_decode($this->state, true, 512, \JSON_THROW_ON_ERROR) as $state) {
            if (\is_array($state) && \array_key_exists('draft', $state)) {
                return $state;
            }
        }

        self::fail('No PetForm state.');
    }

    /** The key of the bound field with this name, in the page or in the streams of an event. */
    private function bindKey(string $name, ?string $html = null): string
    {
        self::assertSame(1, preg_match('/<input[^>]*name="'.preg_quote($name, '/').'"[^>]*data-phem-bind="([^"]+)"/', $html ?? $this->html, $m), $name);

        return html_entity_decode($m[1]);
    }

    /**
     * @param string|null          $button the id of the button of the handler, or null for an event with only bound values
     * @param array<string, mixed> $bound
     *
     * @return array<string, mixed>
     */
    private function send(?string $button, array $bound): array
    {
        $handler = null;
        if (null !== $button) {
            self::assertSame(1, preg_match('/<button id="'.$button.'"[^>]*data-phem-on-click="([^"]+)"/', $this->html, $h), $button);
            $handler = $h[1];
        }

        $response = $this->event('/draft', ['state' => $this->state, 'signature' => $this->signature, 'handler' => $handler, 'event' => ['type' => null === $handler ? 'input' : 'click', 'live' => null === $handler], 'bound' => $bound]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $this->state = StateJson::apply($this->state, $data['changes']);
        $this->signature = $data['signature'];

        return $data;
    }
}
