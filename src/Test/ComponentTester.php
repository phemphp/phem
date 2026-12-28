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

namespace Phem\Test;

use Dom\Element;
use Dom\HTMLDocument;
use Phem\Announcements;
use Phem\Dom\KeyFilter;
use Phem\Event;
use Phem\Form\TouchedFields;
use Phem\Http\EventPayload;
use Phem\Rendering\PathScope;
use Phem\Stream\TurboStream;
use Phem\Test\Internal\AnnounceTexts;
use Phem\Test\Internal\Browser;
use Phem\Test\Internal\Driver;
use Phem\Test\Internal\EventResult;
use Phem\Test\Internal\FormSubmission;
use Phem\Test\Internal\HearingDriver;
use Phem\Test\Internal\RequiredFields;
use Phem\Test\Internal\StreamDriver;
use Phem\Test\Internal\StreamTopics;
use Phem\Test\Internal\Text;
use Phem\Toast;
use Phem\ToastType;
use PHPUnit\Framework\Assert;

/**
 * A rendered component or page in a test, with the actions of a user and assertions.
 *
 *     $this->mount(Counter::class)->click('button')->assertState('count', 1);
 *
 * An action finds the element with a CSS selector. It fails when no handler gets the event, or
 * when the element is disabled. A form with no onSubmit handler goes to its action, as in a
 * browser. Get one from InteractsWithPhem: mount() for a component, visit() for a page.
 */
final class ComponentTester
{
    /**
     * The DOM events that send the fields of the form of their element.
     */
    private const FORM_EVENTS = ['submit', 'change', 'input', 'click'];

    /**
     * The events that only the element with the handler gets, not an element in it.
     */
    private const OWN_EVENTS = ['scroll', 'visible', 'poll'];

    /**
     * The events that the browser sends with no action of the user: they do not announce. The
     * same list as BROWSER_EVENTS in assets/src/phem_controller.js.
     */
    private const BROWSER_EVENTS = ['load', 'poll', 'visible'];

    /**
     * The calls of `$reply->then()` that one action runs at most: more is a call that calls itself.
     */
    private const MAX_CALLS = 1000;

    private const TEXT_INPUTS = ['text', 'search', 'email', 'url', 'tel', 'password', 'number', 'date', 'time', 'datetime-local', 'month', 'week', 'color', 'range'];

    private HTMLDocument $document;
    private int $status;
    private ?string $redirect;
    private bool $reload = false;
    /**
     * @var list<array{name: string, detail: mixed}>
     */
    private array $dispatched = [];
    /**
     * The new texts of the `phem:announce` elements after the last action (see AnnounceTexts).
     *
     * @var list<string>
     */
    private array $announced = [];
    /**
     * The `phem:stream` elements that the #[Streamed] handlers of the last action changed, as the
     * browser shows them before the morph of the answer.
     *
     * @var list<array{fiber: string, target: string, text: string}>
     */
    private array $streamed = [];
    /**
     * The bound fields (`phem:bind`) that the user changed: key => the fields of the key, with a
     * function that gives back the server value.
     *
     * @var array<string, list<array{0: Element, 1: \Closure(): void}>>
     */
    private array $edited = [];
    /**
     * The files that the user selected in the file inputs: input => paths.
     *
     * @var \SplObjectStorage<Element, list<string>>
     */
    private \SplObjectStorage $selected;
    /**
     * The components whose element a push changed: the next event sends them (see receive()).
     *
     * @var array<string, true>
     */
    private array $stale = [];
    /**
     * The items that pushes gave to the feeds of the page: the next event sends them (see
     * Phem\Stream\FeedPush).
     *
     * @var list<array{feed: string, token: string, op: string}>
     */
    private array $feedItems = [];
    /**
     * The events of this page with refreshes (see Phem\Stream\SenderToken): the token => the ids
     * of the fibers that the event rendered.
     *
     * @var array<string, array<string, true>>
     */
    private array $sent = [];
    /**
     * The toasts of the pushes of receive() (see Phem\Stream\PageToasts): they show
     * after the refresh of the pushes.
     *
     * @var list<array{targets: string|null, detail: mixed}>
     */
    private array $pushedToasts = [];
    /**
     * The number of the published updates that the page saw.
     */
    private int $seen;
    /**
     * The events of the calls that wait for runCalls(), or null when the calls run with their
     * action (see holdCalls()).
     *
     * @var list<array{0: string, 1: array<string, mixed>, 2: list<Element>}>|null
     */
    private ?array $heldCalls = null;

    /**
     * @param Browser|null                                                     $browser the browser of a page
     * @param \Closure(): list<array{topics: list<string>, data: string}>|null $updates the published updates
     *
     * @internal use InteractsWithPhem::mount() or InteractsWithPhem::visit()
     */
    public function __construct(
        private readonly Driver $driver,
        private readonly ?Browser $browser = null,
        private readonly ?\Closure $updates = null,
    ) {
        // The page gets the updates that come after its render.
        $this->seen = null !== $updates ? \count($updates()) : 0;
        $this->selected = new \SplObjectStorage();

        $html = $driver->html();
        $this->document = HTMLDocument::createFromString($driver->isDocument() ? $html : '<!DOCTYPE html><html><head></head><body>'.$html.'</body></html>', \LIBXML_NOERROR, 'UTF-8');

        $this->status = $driver->status();
        $this->redirect = $driver->redirect();

        // The browser events that the page shows when it loads: the toasts of a redirect to it,
        // and of its render (see Phem\Http\PageRenderer).
        $this->dispatched = self::flashedEvents($this->document);
    }

    // --- Actions ---------------------------------------------------------------------------

    /**
     * Clicks an element (`onClick`). A submit button also submits its form (`onSubmit`), with
     * the button as a field. A submit button of a form with no `onSubmit` handler sends the form
     * to its action, as submit() does, and returns the next page.
     */
    public function click(string $selector): self
    {
        return $this->clickElement($this->enabled($selector), \sprintf('The element "%s"', $selector));
    }

    /**
     * Presses a keyboard shortcut on the page (`phem:shortcut`): the `key` of the browser event
     * (`k`, `Escape`), with the modifiers that the user holds (`ctrl`, `shift`, `alt`, `meta`, or
     * `mod`). The first element with the shortcut that is not disabled, hidden or inert gets a
     * click: `->shortcut('k', ['mod'])`. Nothing happens for a field, or for a link with no
     * `onClick`.
     *
     * @param list<string> $modifiers
     */
    public function shortcut(string $key, array $modifiers = []): self
    {
        foreach ($this->document->querySelectorAll('[data-phem-shortcut]') as $element) {
            if (!KeyFilter::parse((string) $element->getAttribute('data-phem-shortcut'), 'phem:shortcut')->matches($key, $modifiers) || !$this->canRunShortcut($element)) {
                continue;
            }

            $field = self::isTextLike($element) || 'select' === $element->localName || null !== $element->closest('[contenteditable]:not([contenteditable=false])');
            $link = 'a' === $element->localName && $element->hasAttribute('href') && null === $this->handlerElement($element, 'click');
            if ($field || $link) {
                return $this;
            }

            return $this->clickElement($element, \sprintf('The element of the shortcut "%s"', self::keyName($key, $modifiers)));
        }

        Assert::fail(\sprintf('No element that can run has the shortcut "%s" (`phem:shortcut`). %s', self::keyName($key, $modifiers), $this->context()));
    }

    public function doubleClick(string $selector): self
    {
        return $this->fire($selector, 'dblclick');
    }

    /**
     * Changes the value of a field (`onChange`, `onInput`), as a user does: types a text, checks a
     * checkbox (true or false) or a radio button (true, or the value of a button of its group),
     * or selects options (a value, or a list of values for `<select multiple>`). `onChange` of a
     * text field gets each change, not only the last one.
     *
     * @param string|int|float|bool|list<string> $value
     */
    public function change(string $selector, string|int|float|bool|array $value): self
    {
        $element = $this->setValue($this->enabled($selector), $value, $selector);

        // A text field sends `input` (for onInput and onChange), other fields `input` and `change`.
        $types = self::isTextLike($element) ? ['input'] : ['input', 'change'];
        $events = array_filter(array_map(fn (string $type): ?array => $this->event($element, $type), $types));
        if ([] === $events && $element->hasAttribute('data-phem-live') && $element->hasAttribute('data-phem-bind')) {
            // `phem:live`: an event with no handler, with the bound values.
            $events = [[null, ['type' => self::isTextLike($element) ? 'input' : 'change', 'live' => true]]];
        }

        if ([] === $events) {
            Assert::fail(\sprintf('The element "%s" has no onChange or onInput handler, and no phem:live.', $selector));
        }

        return $this->send(...$events);
    }

    /**
     * Changes the value of a field, as change() does, but sends no event. For a bound field
     * (`phem:bind`), the next event sends the new value, as in a browser:
     *
     *     ->fill('input[name=query]', 'Ada')->click('button')->assertState('query', 'Ada')
     *
     * @param string|int|float|bool|list<string> $value
     */
    public function fill(string $selector, string|int|float|bool|array $value): self
    {
        $this->setValue($this->enabled($selector), $value, $selector);

        return $this;
    }

    /**
     * Selects files in a file input (`<input type="file">`), as a user does, but sends no event.
     * The next submit of its form sends them, and the handler gets them in `$e->files`:
     *
     *     ->upload('input[name=photo]', __DIR__.'/ada.jpg')->submit()->assertSee('ada.jpg')
     *
     * An empty list removes the files.
     *
     * @param string|list<string> $paths more than one path for `<input type="file" multiple>`
     */
    public function upload(string $selector, string|array $paths): self
    {
        $element = $this->enabled($selector);
        if ('input' !== $element->localName || 'file' !== strtolower($element->getAttribute('type') ?? '')) {
            Assert::fail(\sprintf('The element "%s" is not a file input.', $selector));
        }

        $paths = (array) $paths;
        if (\count($paths) > 1 && !$element->hasAttribute('multiple')) {
            Assert::fail(\sprintf('The file input "%s" has no "multiple" attribute: it takes one file only.', $selector));
        }

        foreach ($paths as $path) {
            if (!is_file($path)) {
                Assert::fail(\sprintf('The file "%s" does not exist.', $path));
            }
        }

        $this->selected[$element] = $paths;

        return $this;
    }

    /**
     * Submits a form (`onSubmit`). The selector is the form, or the button that submits it.
     * The fields get the values first, as change() does: field name => value.
     *
     * A form with no `onSubmit` handler goes to its `action` with its `method`, as in a browser
     * (a page only). The result is the next page, a new tester, as followRedirect() gives it:
     *
     *     $this->visit('/login')->submit('form', ['_username' => 'ada'])->followRedirect();
     *
     * @param array<string, string|int|float|bool|list<string>> $fields
     */
    public function submit(string $selector = 'form', array $fields = []): self
    {
        $element = $this->enabled($selector);
        $submitter = 'form' === $element->localName ? null : $element;
        $form = null === $submitter ? $element : self::formOf($submitter);
        if (null === $form) {
            Assert::fail(\sprintf('The element "%s" is not a form or a button that submits a form.', $selector));
        }

        foreach ($fields as $name => $value) {
            $this->fillField($form, $name, $value);
        }

        $event = $this->event($form, 'submit', $submitter);
        if (null === $event) {
            // As the browser: a form with no handler goes to its action.
            return $this->navigate($form, $submitter, \sprintf('The element "%s"', $selector));
        }

        return $this->send($event);
    }

    /**
     * Drops files on an element (`onDrop`), as a user does. The handler gets them in `$e->files`,
     * and the dropped text in `$e->text`:
     *
     *     ->drop('.dropzone', [__DIR__.'/ada.jpg', __DIR__.'/bob.jpg'])->assertSee('2 photos')
     *
     * @param string|list<string> $paths
     */
    public function drop(string $selector, string|array $paths = [], string $text = ''): self
    {
        return $this->transfer($selector, 'drop', (array) $paths, $text);
    }

    /**
     * Pastes files in an element (`onPaste`), as a user does. The handler gets them in
     * `$e->files`, and the pasted text in `$e->text`:
     *
     *     ->paste('textarea', __DIR__.'/screenshot.png')->assertSee('screenshot.png')
     *
     * @param string|list<string> $paths
     */
    public function paste(string $selector, string|array $paths = [], string $text = ''): self
    {
        return $this->transfer($selector, 'paste', (array) $paths, $text);
    }

    /**
     * Presses a key in an element (`onKeyDown`): the `key` of the browser event (`Enter`, `s`),
     * with the modifiers that the user holds (`ctrl`, `shift`, `alt`, `meta`):
     *
     *     ->keyDown('textarea', 'Enter', ['ctrl'])
     *
     * As in the browser, a key that the `phem:key` of the element does not list sends no event.
     *
     * @param list<string> $modifiers
     */
    public function keyDown(string $selector, string $key, array $modifiers = []): self
    {
        return $this->key($selector, 'keydown', $key, $modifiers);
    }

    /**
     * Releases a key in an element (`onKeyUp`), as keyDown() does.
     *
     * @param list<string> $modifiers
     */
    public function keyUp(string $selector, string $key, array $modifiers = []): self
    {
        return $this->key($selector, 'keyup', $key, $modifiers);
    }

    /**
     * Calls the `onCall` handler of an element, as JS code does with a `phem:call` event. The
     * handler gets the detail in `$e->detail`:
     *
     *     ->call('ul.board', ['card' => 12, 'column' => 3])->assertSee('Card 12 in Done')
     *
     * @param mixed $detail a value that JSON can encode, as the detail of a `CustomEvent`
     */
    public function call(string $selector, mixed $detail = null): self
    {
        try {
            // As the browser: the detail goes as JSON.
            $detail = json_decode(json_encode($detail, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            Assert::fail(\sprintf('The detail of the call of "%s" cannot be JSON: %s.', $selector, $e->getMessage()));
        }

        // A disabled element gets the `phem:call` of the JS code too.
        $element = $this->element($selector);

        return $this->fireOn($element, $selector, 'call', ['detail' => $detail]);
    }

    /**
     * Gives an event to the `#[On]` of the components on the page, as after a handler that
     * dispatched it, and morphs the components that changed:
     *
     *     $this->mount(CartCounter::class)->hear(new CartChanged(cartId: 1))->assertSee('Cart (3)')
     *
     * Only in a mount() test: in a visit() test, run the handler that dispatches the event.
     *
     * @throws \LogicException in a visit() test
     */
    public function hear(object $event): self
    {
        if (!$this->driver instanceof HearingDriver) {
            throw new \LogicException('hear() gives an event to the components of a mount() test. In a visit() test, run the handler that dispatches the event, as click() does.');
        }

        $this->driver->hear($event);

        return $this->send([null, ['type' => 'listen', 'value' => null, 'checked' => null, 'key' => null, 'form' => null]]);
    }

    /**
     * Sends the `onVisible` event of an element, as the browser does when the element comes into
     * view: the trigger of an infinite scroll. The browser sends it also to a disabled element.
     *
     *     ->visible('#more')->assertSee('Item 40')
     */
    public function visible(string $selector): self
    {
        return $this->fireOn($this->element($selector), $selector, 'visible', []);
    }

    /**
     * Sends the `onPoll` event of an element, as the browser does at the interval of its
     * `phem:poll`. The test does not wait: each call is one poll.
     *
     *     ->poll('#status')->assertSee('Done')
     */
    public function poll(string $selector): self
    {
        $element = $this->element($selector);
        if (!$element->hasAttribute('data-phem-poll')) {
            Assert::fail(\sprintf('The element "%s" has no "phem:poll" interval: the browser does not poll it.', $selector));
        }

        return $this->fireOn($element, $selector, 'poll', []);
    }

    public function focus(string $selector): self
    {
        return $this->fire($selector, 'focusin');
    }

    public function blur(string $selector): self
    {
        return $this->fire($selector, 'focusout');
    }

    /**
     * Sends a DOM event to the handler of an element (`dblclick` for `onDoubleClick`).
     *
     * @param array<string, mixed> $event values that replace the values of the element (value, checked, key, form)
     */
    public function fire(string $selector, string $type, array $event = []): self
    {
        return $this->fireOn($this->enabled($selector), $selector, $type, $event);
    }

    /**
     * @param array<string, mixed> $event values that replace the values of the element
     */
    private function fireOn(Element $element, string $selector, string $type, array $event): self
    {
        $data = $this->event($element, $type) ?? Assert::fail(\sprintf('The element "%s" has no handler for the "%s" event.', $selector, $type));
        $data[1] = $event + $data[1];

        return $this->send($data);
    }

    /**
     * Loads the `<Suspense>` boundaries that show their fallback, as the browser does: one load
     * event for all of them. A selector loads only one boundary: the boundary of the element (an
     * element in its fallback, or the boundary). Loaded children can have boundaries too: call
     * load() again.
     *
     *     ->assertSee('Loading the report')->load()->assertSee('Rows 3')
     */
    public function load(?string $selector = null): self
    {
        if (null !== $selector) {
            $element = $this->element($selector);
            $boundaries = [$element->closest('[data-phem-load]') ?? Assert::fail(\sprintf('The element "%s" is not in a <Suspense> that shows its fallback.', $selector))];
        } else {
            $boundaries = iterator_to_array($this->document->querySelectorAll('[data-phem-load]'), false);
            if ([] === $boundaries) {
                Assert::fail(\sprintf('The page has no <Suspense> that shows its fallback. %s', $this->context()));
            }
        }

        $event = ['type' => 'load', 'value' => null, 'checked' => null, 'key' => null, 'form' => null];

        return $this->send([array_map(static fn (Element $boundary): string => (string) $boundary->getAttribute('data-phem-load'), $boundaries), $event]);
    }

    /**
     * Gets the pushes of other requests (see Phem\Stream\Streams), as the `phem` Stimulus
     * controller does: the updates of the topics of the page since its render or the last
     * receive(). A page with #[Broadcast], or with a component with #[Broadcast], only:
     *
     *     $other = $this->visit('/guestbook');
     *     $this->visit('/guestbook')->fill('textarea', 'Hi')->click('button');
     *     $other->receive()->assertSee('Hi');
     */
    public function receive(): self
    {
        $source = $this->document->querySelector('[data-phem-stream-value]');
        if (null === $source || null === $this->updates) {
            Assert::fail(\sprintf('The page has no #[Broadcast]: it gets no pushes. %s', $this->context()));
        }

        $topics = StreamTopics::of((string) $source->getAttribute('data-phem-stream-value'));

        $updates = ($this->updates)();
        $refresh = false;
        $this->pushedToasts = [];
        foreach (\array_slice($updates, $this->seen) as $update) {
            if ([] !== array_intersect($update['topics'], $topics)) {
                $refresh = $this->push($update['data']) || $refresh;
            }
        }

        $this->seen = \count($updates);
        $this->dispatched = [];
        $this->announced = [];

        if ($refresh && [] !== $this->stale) {
            $this->refresh();
        }

        // As the browser: the pushed toasts show after the refresh, in a page with an element of
        // their `targets` then.
        foreach ($this->pushedToasts as ['targets' => $targets, 'detail' => $detail]) {
            if (null === $targets || null !== $this->document->querySelector($targets)) {
                $this->dispatched[] = ['name' => 'toast', 'detail' => $detail];
            }
        }

        $this->pushedToasts = [];

        return $this;
    }

    /**
     * Sends the refresh of the pushes of receive(), with the stale components.
     */
    private function refresh(): void
    {
        $refreshEvent = [null, ['type' => 'refresh', 'value' => null, 'checked' => null, 'key' => null, 'form' => null, 'refresh' => true]];
        $this->send($refreshEvent);

        // As the browser: the pushed items that one event did not take go with the next refresh.
        while ([] !== $this->feedItems && 200 === $this->status && null === $this->redirect) {
            foreach ($this->feedItems as $item) {
                $this->stale[substr($item['feed'], 0, (int) strpos($item['feed'], '-'))] = true;
            }

            $this->send($refreshEvent);
        }
    }

    /**
     * Opens a URL in the browser of this page, as a new tab (a page only). The pages of one
     * browser share its cookies (the session) and its server values. A relative URL opens from
     * the URL of this page, as a link does.
     *
     *     $orders = $staff->visit('/admin/orders', cookies: ['view' => 'compact']);
     *
     * @param array<string, string> $cookies name => value: more cookies of the browser for the host of the URL
     */
    public function visit(string $uri, array $cookies = []): self
    {
        return $this->browser()->open($this->driver->url(), $uri, $cookies);
    }

    /**
     * The cookies that the browser of this page sends to its URL now (a page only): name =>
     * value, sorted by name.
     *
     *     $this->visit('/login')->submit('form', [...])->cookies(); // ['PHPSESSID' => '...']
     *
     * @return array<string, string>
     */
    public function cookies(): array
    {
        return $this->browser()->cookies($this->driver->url());
    }

    /**
     * Opens the URL of the last redirect (a page only).
     */
    public function followRedirect(): self
    {
        if (null === $this->redirect) {
            Assert::fail('The last response is not a redirect.');
        }

        return $this->visit($this->redirect);
    }

    // --- Values ----------------------------------------------------------------------------

    /**
     * The HTML: the document of a page, or the HTML of a component.
     */
    public function html(): string
    {
        $body = $this->document->body;

        return $this->driver->isDocument() || null === $body ? $this->document->saveHtml() : $body->innerHTML;
    }

    /**
     * The text in the body, with the white space of the HTML as one space.
     */
    public function text(): string
    {
        return Text::normalize($this->document->body->textContent ?? '');
    }

    /**
     * The DOM of the HTML. Change it only as a user does.
     */
    public function document(): HTMLDocument
    {
        return $this->document;
    }

    /**
     * The #[State] properties of the page, or of the mounted component, as the browser keeps
     * them (JSON values). With `$in`, the properties of the component around the element that
     * matches this CSS selector (see assertState()).
     *
     * @return array<string, mixed>
     */
    public function state(?string $in = null): array
    {
        return $this->driver->state(null !== $in ? $this->fiberOf($in) : null);
    }

    /**
     * The URL that the browser shows: the URL of the page (or "/" for a component), with the
     * query of the #[Url] properties after the last action.
     */
    public function url(): string
    {
        return $this->driver->url();
    }

    // --- Assertions ------------------------------------------------------------------------

    public function assertSee(string $text): self
    {
        Assert::assertStringContainsString(Text::normalize($text), $this->text(), $this->context());

        return $this;
    }

    public function assertDontSee(string $text): self
    {
        Assert::assertStringNotContainsString(Text::normalize($text), $this->text(), $this->context());

        return $this;
    }

    public function assertSeeHtml(string $html): self
    {
        Assert::assertStringContainsString($html, $this->html(), $this->context());

        return $this;
    }

    public function assertDontSeeHtml(string $html): self
    {
        Assert::assertStringNotContainsString($html, $this->html(), $this->context());

        return $this;
    }

    public function assertSelectorExists(string $selector): self
    {
        Assert::assertNotNull($this->document->querySelector($selector), \sprintf('No element matches "%s". %s', $selector, $this->context()));

        return $this;
    }

    public function assertSelectorNotExists(string $selector): self
    {
        Assert::assertNull($this->document->querySelector($selector), \sprintf('An element matches "%s". %s', $selector, $this->context()));

        return $this;
    }

    public function assertSelectorCount(int $count, string $selector): self
    {
        Assert::assertCount($count, $this->document->querySelectorAll($selector), \sprintf('The number of elements that match "%s". %s', $selector, $this->context()));

        return $this;
    }

    public function assertSelectorTextContains(string $selector, string $text): self
    {
        $element = $this->element($selector);
        Assert::assertStringContainsString(Text::normalize($text), Text::normalize($element->textContent ?? ''), \sprintf('The text of "%s".', $selector));

        return $this;
    }

    /**
     * Asserts the value of a #[State] property of the page, or of the mounted component. With
     * `$in`, the property is of a child component: the closest component with state around the
     * element that matches this CSS selector.
     *
     *     ->assertState('on', true, in: '#toggle')
     */
    public function assertState(string $name, mixed $expected, ?string $in = null): self
    {
        $state = $this->state($in);
        $of = null !== $in ? \sprintf(' of the component around "%s"', $in) : '';

        Assert::assertArrayHasKey($name, $state, \sprintf('The state%s has no "%s" property.', $of, $name));
        Assert::assertSame($expected, $state[$name], \sprintf('The "%s" state property%s.', $name, $of));

        return $this;
    }

    /**
     * Asserts a value in the query string of the URL that the browser shows (see url()). A list
     * is `key[]=a&key[]=b`. Null asserts that the URL has no such key.
     *
     *     ->assertQuery('q', 'php')
     *
     * @param string|array<array-key, mixed>|null $expected a list for `key[]=a`, an array with keys for `key[a]=1`
     */
    public function assertQuery(string $key, string|array|null $expected): self
    {
        parse_str((string) parse_url($this->url(), \PHP_URL_QUERY), $query);
        Assert::assertSame($expected, $query[$key] ?? null, \sprintf('The "%s" key in the query string of "%s".', $key, $this->url()));

        return $this;
    }

    /**
     * Asserts the HTTP status of the last response (the page, or the last event).
     */
    public function assertStatus(int $status): self
    {
        Assert::assertSame($status, $this->status, 'The status of the last response.');

        return $this;
    }

    /**
     * Asserts that the last response is a redirect: a handler that returns a Phem\RedirectTo or
     * a RedirectResponse, or a page that redirects.
     */
    public function assertRedirect(?string $url = null): self
    {
        Assert::assertNotNull($this->redirect, 'The last response is not a redirect.');

        if (null !== $url) {
            Assert::assertSame($url, $this->redirect, 'The URL of the redirect.');
        }

        return $this;
    }

    public function assertNoRedirect(): self
    {
        Assert::assertNull($this->redirect, \sprintf('The last response is a redirect to "%s".', $this->redirect));

        return $this;
    }

    /**
     * Asserts that the browser loads the page again after the last event (409): the state is not
     * valid any more, or the handler is not on the page any more.
     */
    public function assertReload(): self
    {
        Assert::assertTrue($this->reload, 'The last event does not reload the page.');

        return $this;
    }

    /**
     * Asserts that the last action sent a browser event (see Phem\BrowserEventDispatcher). With
     * `$detail`, an event with this name has this detail, as JSON gives it to the browser.
     *
     *     ->assertDispatched('toast', ['message' => 'Saved'])
     */
    public function assertDispatched(string $name, mixed $detail = null): self
    {
        $details = $this->detailsOf($name);
        Assert::assertNotEmpty($details, \sprintf('The last action did not dispatch the browser event "%s"%s.', $name, $this->dispatchedNames()));

        if (\func_num_args() > 1) {
            Assert::assertContains($detail, $details, \sprintf('The detail of the browser event "%s".', $name));
        }

        return $this;
    }

    /**
     * Asserts that the last action showed a toast with this message (see Phem\Toasts). With
     * `$type`, the toast has this type too. With `$title`, it has this title too.
     *
     *     ->assertToast('No stock', ToastType::Error)
     */
    public function assertToast(string $message, ?ToastType $type = null, ?string $title = null): self
    {
        // The toasts that the `phem-toast` controller shows.
        $toasts = array_values(array_filter(array_map(Toast::fromDetail(...), $this->detailsOf('toast'))));
        $found = array_filter($toasts, static fn (Toast $toast): bool => $message === $toast->message && (null === $type || $type === $toast->type) && (null === $title || $title === $toast->title));
        $showed = implode(', ', array_map(self::describeToast(...), $toasts));

        $expected = null === $title ? $message : $title.': '.$message;

        Assert::assertNotEmpty($found, \sprintf('The last action did not show the toast %s"%s"%s.', null === $type ? '' : $type->value.' ', $expected, '' === $showed ? '' : \sprintf(' (it showed %s)', $showed)));

        return $this;
    }

    /**
     * Asserts that the last action announced this message to screen readers, as the browser
     * reads it: a message of Phem\Announcements, or a new text of a `phem:announce` element. An
     * empty message does not count.
     *
     *     ->assertAnnounced('3 results')
     */
    public function assertAnnounced(string $message): self
    {
        // The messages that the browser puts in its live region, in its order.
        $messages = [...$this->announced, ...array_values(array_filter(array_map(Announcements::messageOf(...), $this->detailsOf(Announcements::EVENT))))];
        $announced = [] === $messages ? '' : \sprintf(' (it announced "%s")', implode('", "', $messages));

        Assert::assertContains($message, $messages, \sprintf('The last action did not announce "%s"%s.', $message, $announced));

        return $this;
    }

    public function assertNotDispatched(string $name): self
    {
        Assert::assertNotContains($name, array_column($this->dispatched, 'name'), \sprintf('The last action dispatched the browser event "%s".', $name));

        return $this;
    }

    /**
     * Asserts that a #[Streamed] handler of the last action sent this text to a
     * `phem:stream="<target>"` element, as the browser shows it before the morph of the answer
     * (white space collapses). `$in` is a selector of an element of the component, or of the
     * `phem:stream` element, when more than one component has the target.
     */
    public function assertStreamed(string $target, string $content, ?string $in = null): self
    {
        $texts = $this->streamedTexts($target, $in);
        Assert::assertNotSame([], $texts, \sprintf('The last action streamed nothing to "%s".', $target));
        Assert::assertContains(Text::normalize($content), $texts, \sprintf('The last action did not stream "%s" to "%s" (it streamed "%s").', $content, $target, implode('", "', $texts)));

        return $this;
    }

    /**
     * Asserts that no #[Streamed] handler of the last action sent a chunk to a
     * `phem:stream="<target>"` element.
     */
    public function assertNotStreamed(string $target, ?string $in = null): self
    {
        Assert::assertSame([], $this->streamedTexts($target, $in), \sprintf('The last action streamed to "%s".', $target));

        return $this;
    }

    /**
     * The browser closes the stream of the next #[Streamed] event after this number of chunks,
     * as a click on a `phem:cancel` element does: the `append()` that sends the last of them
     * throws Phem\StreamClosed, and the page gets no answer.
     */
    public function closeStreamAfter(int $chunks): self
    {
        if ($chunks < 1) {
            throw new \InvalidArgumentException(\sprintf('A stream closes after 1 chunk or more, %d given.', $chunks));
        }

        if (!$this->driver instanceof StreamDriver) {
            throw new \LogicException('This page has no events that stream.');
        }

        $this->driver->closeStreamAfter($chunks);

        return $this;
    }

    /**
     * The calls of `$reply->then()` of the next actions wait for runCalls(), as while a slow
     * #[Async] handler runs in the browser: the page takes other events before its result.
     *
     *     $page->holdCalls()->click('#report')->click('#next-year')->runCalls()->assertSee('2027');
     */
    public function holdCalls(): self
    {
        $this->heldCalls ??= [];

        return $this;
    }

    /**
     * Runs the calls that wait since holdCalls(), in their order, on the state that the page has now.
     */
    public function runCalls(): self
    {
        $calls = $this->heldCalls ?? [];
        Assert::assertNotSame([], $calls, 'No call of `$reply->then()` waits: call holdCalls() before the action.');
        $this->heldCalls = null;

        return $this->send(...$calls);
    }

    /**
     * @return list<string>
     */
    private function streamedTexts(string $target, ?string $in): array
    {
        $fiber = null !== $in ? $this->streamFiber($this->element($in), $target) : null;
        $texts = [];
        foreach ($this->streamed as $streamed) {
            if ($target === $streamed['target'] && (null === $fiber || $fiber === $streamed['fiber'])) {
                $texts[] = $streamed['text'];
            }
        }

        return $texts;
    }

    /**
     * The component of an element for assertStreamed(): of its own `phem:stream` element, that can
     * be in the children of another component, or the component around it.
     */
    private function streamFiber(Element $element, string $target): ?string
    {
        $stream = $element->closest('[data-phem-stream$=".'.$target.'"]')?->getAttribute('data-phem-stream');
        if (null !== $stream) {
            return PathScope::fiberOf($stream);
        }

        return $element->closest('[data-phem-c]')?->getAttribute('data-phem-c');
    }

    /**
     * Applies the chunks of a #[Streamed] handler as the browser does, to copies of their
     * `phem:stream` elements: the morph of the answer comes next, and a failed event puts the
     * elements back.
     *
     * @param list<array<string, mixed>> $chunks
     *
     * @return list<array{fiber: string, target: string, text: string}>
     */
    private function streamChunks(array $chunks): array
    {
        /** @var array<string, array{0: string, 1: string, 2: Element}> $copies */
        $copies = [];
        foreach ($chunks as $chunk) {
            $fiber = (string) ($chunk['fiber'] ?? '');
            $target = (string) ($chunk['target'] ?? '');
            $key = $fiber.' '.$target;
            if (!isset($copies[$key])) {
                $copies[$key] = [$fiber, $target, $this->streamTarget($fiber, $target, array_column($copies, 2))];
            }

            $copy = $copies[$key][2];
            if (true === ($chunk['replace'] ?? false)) {
                $copy->replaceChildren();
            }

            if (isset($chunk['html'])) {
                $copy->append(...$this->nodes((string) $chunk['html'], $copy));
            } else {
                $copy->append((string) ($chunk['text'] ?? ''));
            }
        }

        return array_map(static fn (array $copy): array => ['fiber' => $copy[0], 'target' => $copy[1], 'text' => Text::normalize($copy[2]->textContent ?? '')], array_values($copies));
    }

    /**
     * The `phem:stream="<target>"` element of a component, also in the children that it gives to
     * another component: the element in the markup of a chunk, or a copy of the one of the page.
     *
     * @param list<Element> $copies the elements that got a chunk
     */
    private function streamTarget(string $fiber, string $target, array $copies): Element
    {
        $selector = '[data-phem-stream="'.$fiber.'.'.$target.'"]';
        foreach ($copies as $copy) {
            if (null !== $element = $copy->querySelector($selector)) {
                return $element;
            }
        }

        $element = $this->document->querySelector($selector) ?? Assert::fail(\sprintf('A #[Streamed] handler sent a chunk to "%s", but its component has no `phem:stream="%s"` element.', $target, $target));
        $copy = $element->cloneNode(true);
        \assert($copy instanceof Element);

        return $copy;
    }

    // --- The browser -----------------------------------------------------------------------

    /**
     * Sends a drop or a paste with its text and its files: they go as the parts of Event::FILES.
     *
     * @param list<string> $paths
     */
    private function transfer(string $selector, string $type, array $paths, string $text): self
    {
        foreach ($paths as $path) {
            if (!is_file($path)) {
                Assert::fail(\sprintf('The file "%s" does not exist.', $path));
            }
        }

        $data = $this->event($this->enabled($selector), $type) ?? Assert::fail(\sprintf('The element "%s" has no handler for the "%s" event.', $selector, $type));
        $data[1]['text'] = $text;

        if ([] !== $paths) {
            $mode = self::uploadMode($this->enabled($selector));
            $data[1]['files'] = array_map(static fn (string $path): array => null !== $mode ? [Event::FILES.'[]', $path, $mode] : [Event::FILES.'[]', $path], $paths);
        }

        return $this->send($data);
    }

    /**
     * Sends events in their order, as the queue of the `phem` Stimulus controller does, and
     * morphs the components that changed. The calls of `$reply->then()` go after them.
     *
     * @param array{0: string|list<string>|null, 1: array<string, mixed>, 2?: list<Element>} ...$events handler id (null for `phem:live`, a list for a load), DOM event, and the file inputs whose files it sends
     */
    private function send(array ...$events): self
    {
        $this->dispatched = [];
        $this->announced = [];
        $this->streamed = [];

        // As the browser: only an event of the user announces the new texts of `phem:announce`,
        // not a refresh and not the events of the browser (see BROWSER_EVENTS).
        $first = $events[0][1] ?? [];
        $byUser = !($first['refresh'] ?? false) && !\in_array($first['type'] ?? null, self::BROWSER_EVENTS, true);
        $texts = $byUser ? AnnounceTexts::of($this->document) : null;

        $ran = 0;
        while ([] !== $events) {
            $data = array_shift($events);
            [$handler, $event] = $data;
            $bound = array_map(self::boundValue(...), array_map(static fn (array $fields): array => array_column($fields, 0), $this->edited));
            $stale = array_keys($this->stale);
            // At most EventPayload::MAX_FEEDS items: the next refresh sends the others.
            $feeds = \array_slice($this->feedItems, 0, EventPayload::MAX_FEEDS);
            // As the browser: the item of a feed goes next to the event, not in it.
            $item = $event['item'] ?? null;
            $call = $event['call'] ?? null;
            // An #[Async] handler renders nothing: the changes of the pushes stay for the next event.
            if (isset($event['async'])) {
                $stale = $feeds = [];
            }

            unset($event['item'], $event['call']);
            $result = $this->driver->dispatch(null === $handler ? [] : (array) $handler, $event, $bound, $stale, $item, $feeds, $this->missing(), $call);
            $this->status = $result->status;
            $this->redirect = $result->redirect;
            $this->reload = $result->reload;
            array_push($this->streamed, ...$this->streamChunks($result->chunks));

            if ($result->closed) {
                // The browser closed the stream (see closeStreamAfter()): no answer, no morph.
                $this->dispatched = [];
                break;
            }

            if (200 !== $result->status) {
                // The event failed: the next events do not run, and the browser events of the
                // action are lost.
                $this->dispatched = [];
                break;
            }

            if (null !== $result->redirect) {
                // The browser leaves the page: the next events do not run, and the next page shows
                // the browser events of the redirect. The page that leaves showed the others, and
                // does not show the toasts that the event pushed.
                $this->dispatched = $result->dispatched;

                if (null !== $result->sender) {
                    $this->sent[$result->sender] = [];
                }

                break;
            }

            $calls = self::callEvents($result->calls, $event['type'], $data[2] ?? []);
            $ran += \count($calls);
            if ($ran > self::MAX_CALLS) {
                throw new \LogicException(\sprintf('An action ran more than %d calls of `$reply->then()`: does `%s` call itself?', self::MAX_CALLS, implode('`, `', (array) $handler)));
            }

            if (null !== $this->heldCalls) {
                array_push($this->heldCalls, ...$calls);
            } else {
                array_push($events, ...$calls);
            }

            if ($result->unchanged) {
                array_push($this->dispatched, ...$result->dispatched);

                continue;
            }

            $this->stale = array_diff_key($this->stale, array_flip($stale));
            $this->feedItems = \array_slice($this->feedItems, \count($feeds));

            if (null !== $result->sender) {
                $this->sent[$result->sender] = array_fill_keys($result->rendered, true);
            }

            // As in the browser, the handler took the files: their inputs are empty.
            if ($result->clearFiles) {
                foreach ($data[2] ?? [] as $input) {
                    unset($this->selected[$input]);
                }
            }

            $this->morph($result);
            // After the morph: the changes of the feeds (see Phem\Http\FeedStreams).
            $this->streams($result->streams, false);

            foreach ($this->edited as $fields) {
                foreach ($fields as [$field, $restore]) {
                    if ($field->isConnected) {
                        $restore();
                    }
                }
            }

            $this->edited = [];
            array_push($this->dispatched, ...$result->dispatched);
        }

        if (null !== $texts && 200 === $this->status && null === $this->redirect) {
            $this->announced = AnnounceTexts::added($texts, AnnounceTexts::of($this->document));
        }

        return $this;
    }

    /**
     * The events of the calls of an answer, as the browser makes them (see runCalls() in
     * assets/src/phem_controller.js).
     *
     * @param list<array{handler: string, data: string, signature: string, async?: int}> $calls
     * @param string                                                                     $type  the type of the event that made them
     * @param list<Element>                                                              $files the file inputs of this event
     *
     * @return list<array{0: string, 1: array<string, mixed>, 2: list<Element>}>
     */
    private static function callEvents(array $calls, string $type, array $files): array
    {
        $type = \in_array($type, self::BROWSER_EVENTS, true) ? $type : 'then';

        return array_map(static fn (array $call): array => [
            $call['handler'],
            ['type' => $type, 'call' => ['data' => $call['data'], 'signature' => $call['signature']]] + (isset($call['async']) ? ['async' => $call['async']] : []),
            $files,
        ], $calls);
    }

    /**
     * Renders the Turbo Streams of a push (see receive()). Returns whether a stream is a refresh
     * of a component of the page.
     */
    private function push(string $data): bool
    {
        return $this->streams($data, true);
    }

    /**
     * Renders Turbo Streams: of a push, or of the feeds of an event (see Phem\Http\FeedStreams).
     * Returns whether a stream is a refresh of a component of the page.
     */
    private function streams(string $data, bool $push): bool
    {
        if ('' === $data) {
            return false;
        }

        $message = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>'.$data.'</body></html>', \LIBXML_NOERROR, 'UTF-8');
        $refresh = false;
        // The actions of Phem: they change no HTML, and return whether a component is stale.
        $own = [
            TurboStream::REFRESH => $this->markRefresh(...),
            TurboStream::FEED => $this->markFeed(...),
            TurboStream::TOAST => $this->pushToast(...),
        ];
        foreach ($message->querySelectorAll('turbo-stream') as $stream) {
            $action = (string) $stream->getAttribute('action');
            if (isset($own[$action])) {
                $refresh = $own[$action]($stream) || $refresh;
                continue;
            }

            $target = $this->document->getElementById((string) $stream->getAttribute('target'));
            if (null === $target) {
                continue;
            }

            $template = $stream->querySelector('template');
            $outside = \in_array($action, ['remove', 'replace', 'before', 'after'], true);
            $nodes = null !== $template ? $this->nodes($template->innerHTML, $outside ? $target->parentElement : $target) : [];

            if ($push) {
                $this->markStale($outside ? $target->parentElement : $target);
            }

            // A morph moves the files of the inputs that it keeps. The other actions put new
            // elements in the page: their inputs have no files.
            $inputs = self::positions(self::fileInputsIn($target));

            if ('append' === $action || 'prepend' === $action) {
                foreach ($nodes as $node) {
                    $old = $node instanceof Element && '' !== $node->id ? $this->document->getElementById($node->id) : null;
                    if (null !== $old && $target->contains($old)) {
                        $old->remove();
                    }
                }
            }

            match ($action) {
                'append' => $target->append(...$nodes),
                'prepend' => $target->prepend(...$nodes),
                'before' => $target->before(...$nodes),
                'after' => $target->after(...$nodes),
                'replace' => $target->replaceWith(...$nodes),
                'update' => $target->replaceChildren(...$nodes),
                'remove' => $target->remove(),
                default => Assert::fail(\sprintf('A push has the Turbo Stream action "%s", which the tests do not know.', $action)),
            };

            $this->moveFiles($inputs, 'morph' === $stream->getAttribute('method') ? $nodes : []);
        }

        return $refresh;
    }

    /**
     * A toast of a push (see Phem\Stream\PageToasts): not the toast of an event of
     * this page. receive() shows it after the refresh. Returns false: a toast makes no component
     * stale.
     */
    private function pushToast(Element $stream): bool
    {
        $sender = $stream->getAttribute('data-phem-sender');
        if (null !== $sender && isset($this->sent[$sender])) {
            return false;
        }

        $this->pushedToasts[] = ['targets' => $stream->getAttribute('targets'), 'detail' => json_decode((string) $stream->getAttribute('data-phem-toast'), true)];

        return false;
    }

    /**
     * A change of a feed in another request (see Phem\Stream\FeedPush): a deleted item leaves the
     * page, and a new or a changed item goes back with the refresh of the components that show
     * the feed.
     */
    private function markFeed(Element $stream): bool
    {
        $rendered = $this->sent[(string) $stream->getAttribute('data-phem-sender')] ?? null;
        $name = (string) $stream->getAttribute('data-phem-feed');
        $operation = (string) $stream->getAttribute('data-phem-feed-op');
        $refresh = false;

        foreach ($this->document->querySelectorAll((string) $stream->getAttribute('targets')) as $component) {
            $fiber = (string) $component->getAttribute('data-phem-c');
            $feed = $this->document->getElementById($fiber.'-'.$name);
            if (isset($rendered[$fiber]) || null === $feed || !$component->contains($feed)) {
                continue;
            }

            if ('delete' === $operation) {
                $this->document->getElementById($feed->id.'-'.$stream->getAttribute('data-phem-feed-key'))?->remove();
                continue;
            }

            $this->feedItems[] = ['feed' => $feed->id, 'token' => (string) $stream->getAttribute('data-phem-item'), 'op' => $operation];
            $refresh = $this->markStale($component) || $refresh;
        }

        return $refresh;
    }

    /**
     * Marks the components of a refresh as stale: the component around the target, the components
     * of the `targets` selector, or the content of the page for a refresh with neither.
     */
    private function markRefresh(Element $stream): bool
    {
        $rendered = $this->sent[(string) $stream->getAttribute('data-phem-sender')] ?? null;
        $selector = $stream->getAttribute('targets');
        if (null === $selector) {
            $element = $stream->hasAttribute('target')
                ? $this->document->getElementById((string) $stream->getAttribute('target'))
                : $this->document->querySelector('[data-phem-state-value] [data-phem-c]');

            return !self::fresh($element?->closest('[data-phem-c]'), $rendered) && $this->markStale($element);
        }

        $refresh = false;
        foreach ($this->document->querySelectorAll($selector) as $component) {
            if (!self::fresh($component, $rendered)) {
                $refresh = $this->markStale($component) || $refresh;
            }
        }

        return $refresh;
    }

    /**
     * Whether the event rendered the component and all the components in it.
     *
     * @param array<string, true>|null $rendered the fibers that the event of the refresh rendered
     */
    private static function fresh(?Element $component, ?array $rendered): bool
    {
        if (null === $component || null === $rendered) {
            return false;
        }

        foreach ([$component, ...$component->querySelectorAll('[data-phem-c]')] as $fiber) {
            if (!isset($rendered[(string) $fiber->getAttribute('data-phem-c')])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Marks the component around an element as stale. Returns false when the element is not in a
     * component.
     */
    private function markStale(?Element $element): bool
    {
        $component = $element?->closest('[data-phem-c]');
        if (null === $component) {
            return false;
        }

        $this->stale[(string) $component->getAttribute('data-phem-c')] = true;

        return true;
    }

    /**
     * The nodes of an HTML fragment, in the document of the page. The HTML parses as the content
     * of its parent element.
     *
     * @return list<\Dom\Node>
     */
    private function nodes(string $html, ?Element $parent): array
    {
        $container = $this->document->createElement($parent->localName ?? 'div');
        $container->innerHTML = $html;

        return iterator_to_array($container->childNodes, false);
    }

    /**
     * The components that rendered and have no element in the page, as the `phem` Stimulus
     * controller finds them (see Phem\State\TreeShape::withMissing()).
     *
     * @return list<string>
     */
    private function missing(): array
    {
        $elements = [];
        foreach ($this->document->querySelectorAll('[data-phem-c]') as $element) {
            $elements[(string) $element->getAttribute('data-phem-c')] = true;
        }

        $shape = $this->driver->shape();

        return array_values(array_filter(array_keys($shape->fibers), static fn (string $id): bool => null !== $shape->hashOf($id) && !isset($elements[$id])));
    }

    private function morph(EventResult $result): void
    {
        foreach ($result->updates as [$id, $html]) {
            $element = $this->component($id);
            // A component that its parent does not print. As in the browser, a stream with no target
            // changes nothing.
            if (null === $element) {
                continue;
            }

            // A component that did not render again is a placeholder: the morph keeps its element.
            $kept = [];
            preg_match_all('/<template data-phem-keep="([^"]+)"><\/template>/', $html, $ids);
            foreach ($ids[1] as $kid) {
                if (null !== $old = $this->component($kid)) {
                    $kept[$kid] = $old;
                }
            }

            // As in the browser, an element with `data-phem-ignore` in the page and in the new
            // HTML stays as it is (the tests find it by its id).
            $ignored = [];
            foreach ($element->querySelectorAll('[data-phem-ignore][id]') as $old) {
                $ignored[$old->id] = $old;
            }

            // As in the browser, the morph of a feed element with the same id keeps its items
            // (see Phem\Feed).
            $feeds = [];
            foreach ($element->querySelectorAll('[data-phem-feed][id]') as $old) {
                $feeds[$old->id] = $old;
            }

            if ($element->hasAttribute('data-phem-feed') && '' !== $element->id) {
                $feeds[$element->id] = $element;
            }

            // As in the browser, a touched password field that the server renders with no value
            // (a PasswordType) keeps its value.
            $passwords = [];
            foreach ($element->querySelectorAll('input[type="password"][name][value]') as $old) {
                $passwords[(string) $old->getAttribute('name')] = (string) $old->getAttribute('value');
            }

            // As in the browser, the morph moves the files of the inputs that it keeps.
            $inputs = self::positions(self::fileInputsIn($element));

            // The new HTML is the element with the fiber id: it replaces the element of the page.
            $nodes = $this->nodes($html, $element->parentElement);
            $element->replaceWith(...$nodes);

            foreach ($nodes as $node) {
                if (!$node instanceof Element) {
                    continue;
                }

                foreach ($node->querySelectorAll('input[type="password"]['.TouchedFields::MARK.'][name]:not([value])') as $new) {
                    $value = $passwords[(string) $new->getAttribute('name')] ?? '';
                    if ('' !== $value) {
                        $new->setAttribute('value', $value);
                    }
                }

                foreach ($node->querySelectorAll('[data-phem-ignore][id]') as $new) {
                    if (null !== $old = $ignored[$new->id] ?? null) {
                        $new->replaceWith($old);
                    }
                }

                foreach ([...($node->hasAttribute('data-phem-feed') ? [$node] : []), ...$node->querySelectorAll('[data-phem-feed][id]')] as $new) {
                    if (null !== $old = $feeds[$new->id] ?? null) {
                        $new->replaceChildren(...iterator_to_array($old->childNodes));
                    }
                }

                foreach ($node->querySelectorAll('template[data-phem-keep]') as $placeholder) {
                    $kid = (string) $placeholder->getAttribute('data-phem-keep');
                    $old = $kept[$kid] ?? null;
                    if (null === $old) {
                        Assert::fail(\sprintf('The event keeps the component "%s", but the page has no element with this fiber id.', $kid));
                    }

                    $placeholder->replaceWith($old);
                }
            }

            $this->moveFiles($inputs, $nodes);
        }
    }

    /**
     * The element with a fiber id: the root element of the component, or its `<phem-c>`.
     */
    private function component(string $id): ?Element
    {
        return $this->document->querySelector('[data-phem-c="'.$id.'"]');
    }

    /**
     * The handler id and the DOM event of an element, as the `phem` Stimulus controller makes
     * them, and the file inputs whose files it sends, or null when no handler gets the event.
     *
     * @return array{0: string, 1: array<string, mixed>, 2: list<Element>}|null
     */
    private function event(Element $target, string $type, ?Element $submitter = null): ?array
    {
        // `onChange` gets each key of a text field, also the `onChange` of its form. A
        // `phem:live` field sends its own events, and the form gets its native change.
        $textChange = static fn (Element $e): bool => self::isTextLike($e) || ('form' === $e->localName && self::isTextLike($target) && !$target->hasAttribute('data-phem-live'));
        $element = match ($type) {
            'input' => $this->handlerElement($target, 'input') ?? (null !== ($e = $this->handlerElement($target, 'change')) && $textChange($e) ? $e : null),
            'change' => null !== ($e = $this->handlerElement($target, 'change')) && !$textChange($e) ? $e : null,
            default => \in_array($type, self::OWN_EVENTS, true) && !$target->hasAttribute('data-phem-on-'.$type) ? null : $this->handlerElement($target, $type),
        };
        if (null === $element) {
            return null;
        }

        $name = 'input' === $type && !$element->hasAttribute('data-phem-on-input') ? 'change' : $type;
        $handler = (string) $element->getAttribute('data-phem-on-'.$name);

        // A submit, a change or a click of an element in a form sends the fields of the form. The
        // change and the click send the touched fields too, and only the submit sends the files.
        $form = \in_array($type, self::FORM_EVENTS, true) ? self::ownerForm($element) : null;
        $event = [
            'type' => $type,
            'value' => self::valueOf($element),
            'checked' => 'input' === $element->localName ? $element->hasAttribute('checked') : null,
            'key' => null,
            'form' => null !== $form ? self::fields($form, $submitter) : null,
        ];

        if (null !== $form && 'submit' !== $type) {
            $event['touched'] = self::touchedNames($form);
        }

        $inputs = null !== $form && 'submit' === $type ? $this->fileInputs($form) : [];
        if ([] !== $inputs) {
            $event['files'] = $this->files($inputs);
        }

        // As the browser: an element in an item of a feed sends the item (see Phem\Feed).
        $item = $element->closest('[data-phem-item]');
        $feed = $item?->parentElement;
        if (null !== $item && null !== $feed && $feed->hasAttribute('data-phem-feed')) {
            $event['item'] = ['feed' => $feed->id, 'token' => (string) $item->getAttribute('data-phem-item')];
        }

        if ($element->hasAttribute('data-phem-async-'.$name)) {
            $event['async'] = (int) $element->getAttribute('data-phem-async-'.$name);
        }

        return [$handler, $event, $inputs];
    }

    /**
     * The closest element with a handler for the event, in the root element of the page.
     * `phem:stop` keeps the events of an element from the handlers around it.
     */
    private function handlerElement(Element $target, string $type): ?Element
    {
        $element = $target->closest('[data-phem-on-'.$type.']');
        $root = $this->document->querySelector('[data-phem-state-value]') ?? $this->document->body;
        if (null === $element || null === $root || !$root->contains($element)) {
            return null;
        }

        $stop = $target->closest('[data-phem-stop]');

        return null !== $stop && $stop !== $element && $element->contains($stop) ? null : $element;
    }

    /**
     * Sends a key event, or nothing when the `phem:key` of the element of the handler does not
     * list the key (see KeyFilter).
     *
     * @param list<string> $modifiers
     */
    private function key(string $selector, string $type, string $key, array $modifiers): self
    {
        $element = $this->handlerElement($this->enabled($selector), $type);
        $filter = $element?->getAttribute('data-phem-key-filter');
        if (null !== $filter && !KeyFilter::parse($filter)->matches($key, $modifiers)) {
            return $this;
        }

        return $this->fire($selector, $type, ['key' => $key]);
    }

    /**
     * The fiber id of the closest component with state around an element (its `data-phem-c`),
     * or null for the root component.
     */
    private function fiberOf(string $selector): ?string
    {
        $element = $this->element($selector);

        for ($c = $element->closest('[data-phem-c]'); null !== $c; $c = $c->parentElement?->closest('[data-phem-c]')) {
            $id = (string) $c->getAttribute('data-phem-c');
            if ([] !== $this->driver->state($id)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Clicks an element: its `onClick`, and the `onSubmit` of the form of a submit button.
     */
    private function clickElement(Element $element, string $label): self
    {
        $form = self::formOf($element);

        // The browser makes both events before the answer of the first one.
        $click = $this->event($element, 'click');
        $submit = null !== $form ? $this->event($form, 'submit', $element) : null;

        // As the browser: a form with no handler goes to its action, after the click event
        // unless `phem:prevent` on the element of the click handler cancels the click.
        if (null !== $form && null === $submit && (null === $click || !(bool) $this->handlerElement($element, 'click')?->hasAttribute('data-phem-prevent'))) {
            return $this->navigate($form, $element, $label, $click);
        }

        $events = array_filter([$click, $submit]);
        if ([] === $events) {
            Assert::fail(\sprintf('%s has no onClick handler, and it does not submit a form.', $label));
        }

        return $this->send(...$events);
    }

    /**
     * Sends a form with no onSubmit handler as the browser does: a new request to its action,
     * whose response is the next page (a page only).
     *
     * @param array{0: string, 1: array<string, mixed>, 2: list<Element>}|null $click the click event of the submitter, sent first
     */
    private function navigate(Element $form, ?Element $submitter, string $label, ?array $click = null): self
    {
        // As the browser: the form data is made before the answer of the click, which can render
        // the form again.
        $submission = $this->submission($form, $submitter, $label);
        if (null !== $click) {
            $this->send($click);
        }

        \assert(null !== $this->browser);

        return $this->browser->submit($submission);
    }

    /**
     * The request that the browser makes for a form with no onSubmit handler, from the form as
     * it is now. It fails when the browser would not send it: no browser (a mounted component),
     * a required field with no value, or a `dialog` form.
     */
    private function submission(Element $form, ?Element $submitter, string $label): FormSubmission
    {
        if (null === $this->browser) {
            Assert::fail(\sprintf('%s submits a form with no onSubmit handler. The browser sends it to its action, but a mounted component has no browser: use InteractsWithPhem::visit().', $label));
        }

        // As the browser: a required field with no value blocks the submit.
        $missing = RequiredFields::firstMissing($form, $submitter, self::controls($form, 'input, select, textarea'), static fn (Element $e): string => (string) self::valueOf($e), fn (Element $e): bool => [] !== ($this->selected[$e] ?? []));
        if (null !== $missing) {
            Assert::fail(\sprintf('%s submits a form with no onSubmit handler, but its field "%s" is required and has no value: the browser does not send the form. Give the field a value, or add "novalidate" to the form.', $label, $missing->getAttribute('name') ?? $missing->id));
        }

        try {
            return FormSubmission::of($form, $submitter, self::fields($form, $submitter), $this->files($this->fileInputs($form)), $this->driver->url());
        } catch (\LogicException $e) {
            Assert::fail(\sprintf('%s submits a form with no onSubmit handler. %s', $label, $e->getMessage()));
        }
    }

    /**
     * Whether the shortcut of an element runs: it is not disabled, hidden or inert, and not in a
     * closed `<dialog>` or in the content of a closed `<details>`. Here, an open dialog is modal:
     * only its elements run.
     */
    private function canRunShortcut(Element $element): bool
    {
        if ($element->hasAttribute('disabled') || null !== $element->closest('fieldset[disabled]') || 'true' === $element->getAttribute('aria-disabled')) {
            return false;
        }

        if (null !== $element->closest('[hidden], [inert], dialog:not([open])')) {
            return false;
        }

        $details = $element->closest('details:not([open])');
        if (null !== $details && $element->closest('summary')?->parentElement !== $details) {
            return false;
        }

        $dialogs = $this->document->querySelectorAll('dialog[open]');
        $top = $dialogs->length > 0 ? $dialogs->item($dialogs->length - 1) : null;

        return null === $top || $top->contains($element);
    }

    /**
     * @param list<string> $modifiers
     */
    private static function keyName(string $key, array $modifiers): string
    {
        return implode('+', [...$modifiers, $key]);
    }

    /**
     * The element of a selector: the test fails when no element matches.
     */
    private function element(string $selector): Element
    {
        return $this->document->querySelector($selector) ?? Assert::fail(\sprintf('No element matches "%s". %s', $selector, $this->context()));
    }

    private function enabled(string $selector): Element
    {
        $element = $this->element($selector);
        if ($element->hasAttribute('disabled') || null !== $element->closest('fieldset[disabled]')) {
            Assert::fail(\sprintf('The element "%s" is disabled: a browser sends no event.', $selector));
        }

        return $element;
    }

    /**
     * @param string|int|float|bool|list<string> $value
     *
     * @return Element the element that changed (a radio button of the group)
     */
    private function setValue(Element $element, string|int|float|bool|array $value, string $selector): Element
    {
        $this->edit($element);
        $type = strtolower($element->getAttribute('type') ?? 'text');

        // As in the browser, a field of a form that the user changes is touched.
        if (null !== $element->getAttribute('name') && null !== self::ownerForm($element)) {
            $element->setAttribute(TouchedFields::MARK, '');
        }

        switch (true) {
            case 'input' === $element->localName && 'radio' === $type:
                if (!\is_bool($value)) {
                    $element = $this->radio($element, self::scalar($value, $selector), $selector);
                    $value = true;
                }

                if ($value) {
                    foreach ($this->radioGroup($element) as $radio) {
                        $radio->removeAttribute('checked');
                    }
                }

                $element->toggleAttribute('checked', $value);
                break;
            case 'input' === $element->localName && 'checkbox' === $type:
                if (!\is_bool($value)) {
                    Assert::fail(\sprintf('The checkbox "%s" takes true or false.', $selector));
                }

                $element->toggleAttribute('checked', $value);
                break;
            case 'select' === $element->localName:
                $values = array_map(strval(...), (array) $value);
                $found = [];

                foreach ($element->querySelectorAll('option') as $option) {
                    $selected = \in_array(self::optionValue($option), $values, true);
                    $option->toggleAttribute('selected', $selected);
                    if ($selected) {
                        $found[] = self::optionValue($option);
                    }
                }

                if ([] !== $missing = array_diff($values, $found)) {
                    Assert::fail(\sprintf('The select "%s" has no option "%s".', $selector, implode('", "', $missing)));
                }

                break;
            case 'textarea' === $element->localName:
                $element->textContent = self::scalar($value, $selector);
                break;
            case 'input' === $element->localName:
                $element->setAttribute('value', self::scalar($value, $selector));
                break;
            default:
                Assert::fail(\sprintf('The element "%s" is not a form field.', $selector));
        }

        return $element;
    }

    /**
     * Keeps the server value of the fields of a bound key before the first change, so the
     * morph can give it back (see send()).
     */
    private function edit(Element $field): void
    {
        $key = $field->getAttribute('data-phem-bind');
        if (null === $key || isset($this->edited[$key])) {
            return;
        }

        $fields = array_filter(iterator_to_array($this->document->querySelectorAll('[data-phem-bind]'), false), static fn (Element $f): bool => $f->getAttribute('data-phem-bind') === $key);
        $this->edited[$key] = array_values(array_map(static fn (Element $f): array => [$f, self::snapshot($f)], $fields));
    }

    /**
     * @return \Closure(): void gives back the value that the field has now
     */
    private static function snapshot(Element $field): \Closure
    {
        $value = $field->getAttribute('value');
        $checked = $field->hasAttribute('checked');
        $text = $field->textContent;
        $selected = 'select' === $field->localName ? array_map(static fn (Element $o): bool => $o->hasAttribute('selected'), iterator_to_array($field->querySelectorAll('option'), false)) : [];

        return static function () use ($field, $value, $checked, $text, $selected): void {
            switch ($field->localName) {
                case 'select':
                    foreach (iterator_to_array($field->querySelectorAll('option'), false) as $i => $option) {
                        $option->toggleAttribute('selected', $selected[$i] ?? false);
                    }

                    break;
                case 'textarea':
                    $field->textContent = $text;
                    break;
                default:
                    null === $value ? $field->removeAttribute('value') : $field->setAttribute('value', $value);
                    $field->toggleAttribute('checked', $checked);
            }
        };
    }

    /**
     * The value of a bound key, from its fields, as the browser sends it.
     *
     * @param list<Element> $fields
     *
     * @return string|bool|list<string>|null
     */
    private static function boundValue(array $fields): string|bool|array|null
    {
        $first = $fields[0];
        $type = strtolower($first->getAttribute('type') ?? 'text');

        return match (true) {
            'input' === $first->localName && 'checkbox' === $type && $first->hasAttribute('data-phem-bind-list') => array_values(array_map(
                static fn (Element $f): string => $f->getAttribute('value') ?? 'on',
                array_filter($fields, static fn (Element $f): bool => $f->hasAttribute('checked')),
            )),
            'input' === $first->localName && 'checkbox' === $type => $first->hasAttribute('checked'),
            'input' === $first->localName && 'radio' === $type => array_values(array_map(
                static fn (Element $f): string => $f->getAttribute('value') ?? 'on',
                array_filter($fields, static fn (Element $f): bool => $f->hasAttribute('checked')),
            ))[0] ?? null,
            'select' === $first->localName && $first->hasAttribute('multiple') => array_map(self::optionValue(...), self::selectedOptions($first)),
            default => self::valueOf($first),
        };
    }

    /**
     * @param string|int|float|bool|list<string> $value
     */
    private function fillField(Element $form, string $name, string|int|float|bool|array $value): void
    {
        $fields = array_values(array_filter(
            iterator_to_array($form->querySelectorAll('[name="'.addcslashes($name, '"\\').'"]'), false),
            static fn (Element $e): bool => \in_array($e->localName, ['input', 'select', 'textarea'], true),
        ));
        if ([] === $fields) {
            Assert::fail(\sprintf('The form has no field "%s".', $name));
        }

        $type = strtolower($fields[0]->getAttribute('type') ?? '');
        if ('checkbox' === $type && \count($fields) > 1) {
            $this->edit($fields[0]);

            // A group of checkboxes (`tags[]`): the values to check.
            $values = array_map(strval(...), (array) $value);
            foreach ($fields as $checkbox) {
                $checkbox->toggleAttribute('checked', \in_array($checkbox->getAttribute('value') ?? 'on', $values, true));
            }

            return;
        }

        $this->setValue($fields[0], $value, \sprintf('[name="%s"]', $name));
    }

    private function radio(Element $radio, string $value, string $selector): Element
    {
        foreach ([$radio, ...$this->radioGroup($radio)] as $button) {
            if (($button->getAttribute('value') ?? 'on') === $value) {
                return $button;
            }
        }

        Assert::fail(\sprintf('The radio group "%s" has no button with the value "%s".', $selector, $value));
    }

    /**
     * @return list<Element>
     */
    private function radioGroup(Element $radio): array
    {
        $name = $radio->getAttribute('name');
        if (null === $name) {
            return [];
        }

        $scope = $radio->closest('form') ?? $this->document;

        return iterator_to_array($scope->querySelectorAll('input[type="radio"][name="'.addcslashes($name, '"\\').'"]'), false);
    }

    /**
     * The form that a submit button submits.
     */
    private static function formOf(Element $element): ?Element
    {
        $submits = match ($element->localName) {
            'button' => 'submit' === strtolower($element->getAttribute('type') ?? 'submit'),
            'input' => \in_array(strtolower($element->getAttribute('type') ?? ''), ['submit', 'image'], true),
            default => false,
        };

        return $submits ? self::ownerForm($element) : null;
    }

    /**
     * The form of an element, as the `phem` Stimulus controller finds it: the form itself, the form
     * of its `form` attribute, or the form around it.
     */
    private static function ownerForm(Element $element): ?Element
    {
        if ('form' === $element->localName) {
            return $element;
        }

        $id = $element->getAttribute('form');

        return (null !== $id ? $element->ownerDocument?->getElementById($id) : null) ?? $element->closest('form');
    }

    /**
     * The controls of a form that match a selector, in the order of the page, as `form.elements`
     * has them.
     *
     * @return list<Element>
     */
    private static function controls(Element $form, string $selector): array
    {
        $document = $form->ownerDocument ?? throw new \LogicException('The form has no document.');

        return array_values(array_filter(
            iterator_to_array($document->querySelectorAll($selector), false),
            static fn (Element $control): bool => self::ownerForm($control) === $form,
        ));
    }

    /**
     * The fields of a form as [name, value] pairs, as `new FormData(form, submitter)` makes them,
     * without the files.
     *
     * @return list<array{string, string}>
     */
    private static function fields(Element $form, ?Element $submitter): array
    {
        $fields = [];
        foreach (self::controls($form, 'input, select, textarea, button') as $field) {
            $name = $field->getAttribute('name');

            // An image submitter sends the point of the click, also with no name: `go.x`, `go.y`.
            if ($field === $submitter && 'image' === strtolower($field->getAttribute('type') ?? '')) {
                $prefix = null !== $name && '' !== $name ? $name.'.' : '';
                array_push($fields, [$prefix.'x', '0'], [$prefix.'y', '0']);

                continue;
            }

            if (null === $name || '' === $name || $field->hasAttribute('disabled') || null !== $field->closest('fieldset[disabled]')) {
                continue;
            }

            $type = strtolower($field->getAttribute('type') ?? ('button' === $field->localName ? 'submit' : 'text'));
            switch (true) {
                case 'button' === $field->localName || \in_array($type, ['submit', 'image', 'reset', 'button'], true):
                    if ($field === $submitter) {
                        $fields[] = [$name, $field->getAttribute('value') ?? ''];
                    }

                    break;
                case 'file' === $type:
                    break;
                case 'checkbox' === $type || 'radio' === $type:
                    if ($field->hasAttribute('checked')) {
                        $fields[] = [$name, $field->getAttribute('value') ?? 'on'];
                    }

                    break;
                case 'select' === $field->localName:
                    foreach (self::selectedOptions($field) as $option) {
                        $fields[] = [$name, self::optionValue($option)];
                    }

                    break;
                default:
                    $fields[] = [$name, (string) self::valueOf($field)];
            }
        }

        return $fields;
    }

    /**
     * The names of the touched fields of a form (`data-phem-touched`), as the `phem` Stimulus
     * controller sends them.
     *
     * @return list<string>
     */
    private static function touchedNames(Element $form): array
    {
        $names = [];
        foreach (self::controls($form, '['.TouchedFields::MARK.'][name]') as $field) {
            $name = (string) $field->getAttribute('name');
            $names[$name] = $name;
        }

        return array_values($names);
    }

    /**
     * The `data-phem-upload` mode of an element, as the browser reads it: `chunked`, `direct`, or
     * null for the files that go with the event.
     */
    private static function uploadMode(Element $el): ?string
    {
        $mode = $el->getAttribute('data-phem-upload');

        return \in_array($mode, ['chunked', 'direct'], true) ? $mode : null;
    }

    /**
     * The files of the file inputs of a form as [name, path, mode] triples (see fileInputs()). A
     * file with no `data-phem-upload` mode is a [name, path] pair.
     *
     * @param list<Element> $inputs
     *
     * @return list<array{0: string, 1: string, 2?: string}>
     */
    private function files(array $inputs): array
    {
        $files = [];
        foreach ($inputs as $input) {
            foreach ($this->selected[$input] as $path) {
                $mode = self::uploadMode($input);
                $files[] = null !== $mode ? [(string) $input->getAttribute('name'), $path, $mode] : [(string) $input->getAttribute('name'), $path];
            }
        }

        return $files;
    }

    /**
     * The file inputs of a form whose files a submit sends: each file input with a name, not
     * disabled, and with files.
     *
     * @return list<Element>
     */
    private function fileInputs(Element $form): array
    {
        $inputs = [];
        foreach (self::controls($form, 'input[type=file i]') as $input) {
            $name = $input->getAttribute('name');
            if (null !== $name && '' !== $name && !$input->hasAttribute('disabled') && null === $input->closest('fieldset[disabled]') && [] !== ($this->selected[$input] ?? [])) {
                $inputs[] = $input;
            }
        }

        return $inputs;
    }

    /**
     * The file inputs of an element: the element itself, and the file inputs in it.
     *
     * @return list<Element>
     */
    private static function fileInputsIn(Element $element): array
    {
        return [...($element->matches('input[type=file i]') ? [$element] : []), ...$element->querySelectorAll('input[type=file i]')];
    }

    /**
     * After a morph: moves the files of the replaced file inputs to the new inputs that the
     * morph matches with them (the same id, or the same position among the inputs with its name).
     *
     * @param list<array{0: Element, 1: int}> $old   the file inputs before the morph, with their position (see positions())
     * @param list<\Dom\Node>                 $nodes the new HTML, in the page
     */
    private function moveFiles(array $old, array $nodes): void
    {
        if (0 === $this->selected->count()) {
            return;
        }

        $new = [];
        foreach ($nodes as $node) {
            if ($node instanceof Element) {
                array_push($new, ...self::fileInputsIn($node));
            }
        }

        $new = self::positions($new);
        $olds = array_map(static fn (array $input): Element => $input[0], $old);

        foreach ($old as [$input, $position]) {
            // A kept component, or a `data-phem-ignore` element: the morph keeps the element.
            if ($input->isConnected || !isset($this->selected[$input])) {
                continue;
            }

            $paths = $this->selected[$input];
            unset($this->selected[$input]);

            $id = (string) $input->getAttribute('id');
            foreach ($new as [$next, $at]) {
                $match = '' !== $id ? $id === $next->getAttribute('id') : $at === $position && $next->getAttribute('name') === $input->getAttribute('name');
                if ($match && !\in_array($next, $olds, true)) {
                    $this->selected[$next] = $paths;
                    break;
                }
            }
        }
    }

    /**
     * Each file input with its position among the inputs with the same name.
     *
     * @param list<Element> $inputs
     *
     * @return list<array{0: Element, 1: int}>
     */
    private static function positions(array $inputs): array
    {
        $counts = [];
        $positions = [];
        foreach ($inputs as $input) {
            $name = (string) $input->getAttribute('name');
            $counts[$name] = ($counts[$name] ?? -1) + 1;
            $positions[] = [$input, $counts[$name]];
        }

        return $positions;
    }

    /**
     * The value of an element, as `el.value` in the browser; null for an element without a value.
     */
    private static function valueOf(Element $element): ?string
    {
        return match ($element->localName) {
            'input' => $element->getAttribute('value') ?? (\in_array(strtolower($element->getAttribute('type') ?? ''), ['checkbox', 'radio'], true) ? 'on' : ''),
            'textarea' => $element->textContent ?? '',
            'select' => null !== ($option = self::selectedOptions($element)[0] ?? null) ? self::optionValue($option) : '',
            'button', 'option' => 'option' === $element->localName ? self::optionValue($element) : ($element->getAttribute('value') ?? ''),
            default => null,
        };
    }

    /**
     * @return list<Element> the selected options; the first option of a single select without one
     */
    private static function selectedOptions(Element $select): array
    {
        $options = iterator_to_array($select->querySelectorAll('option'), false);
        $selected = array_values(array_filter($options, static fn (Element $o): bool => $o->hasAttribute('selected') && !$o->hasAttribute('disabled')));
        if ([] !== $selected || $select->hasAttribute('multiple')) {
            return $selected;
        }

        foreach ($options as $option) {
            if (!$option->hasAttribute('disabled')) {
                return [$option];
            }
        }

        return [];
    }

    private static function optionValue(Element $option): string
    {
        return $option->getAttribute('value') ?? Text::normalize($option->textContent ?? '');
    }

    private static function isTextLike(Element $element): bool
    {
        return 'textarea' === $element->localName
            || ('input' === $element->localName && \in_array(strtolower($element->getAttribute('type') ?? 'text'), self::TEXT_INPUTS, true));
    }

    /**
     * @param string|int|float|bool|list<string> $value
     */
    private static function scalar(string|int|float|bool|array $value, string $selector): string
    {
        if (\is_array($value) || \is_bool($value)) {
            Assert::fail(\sprintf('The field "%s" takes a string.', $selector));
        }

        return (string) $value;
    }

    /**
     * The browser events of the `data-phem-flash` attribute of the root element.
     *
     * @return list<array{name: string, detail: mixed}>
     */
    private static function flashedEvents(HTMLDocument $document): array
    {
        $json = $document->getElementById('phem-root')?->getAttribute('data-phem-flash');
        $events = null === $json ? [] : json_decode($json, true);

        if (!\is_array($events)) {
            return [];
        }

        $flashed = [];
        foreach ($events as $event) {
            if (\is_array($event) && \is_string($event['name'] ?? null)) {
                $flashed[] = ['name' => $event['name'], 'detail' => $event['detail'] ?? null];
            }
        }

        return $flashed;
    }

    /**
     * A toast in the message of a failed assertion: `success "Saved"`, with its title.
     */
    private static function describeToast(Toast $toast): string
    {
        $text = null !== $toast->title ? \sprintf('"%s: %s"', $toast->title, $toast->message) : \sprintf('"%s"', $toast->message);

        return null !== $toast->type ? $toast->type->value.' '.$text : $text;
    }

    /**
     * The details of the browser events of the last action with this name, in their order.
     *
     * @return list<mixed>
     */
    private function detailsOf(string $name): array
    {
        return array_column(array_filter($this->dispatched, static fn (array $e): bool => $name === $e['name']), 'detail');
    }

    /**
     * The names of the browser events of the last action, for the message of a failed assertion.
     */
    private function dispatchedNames(): string
    {
        return [] === $this->dispatched ? '' : \sprintf(' (it dispatched "%s")', implode('", "', array_unique(array_column($this->dispatched, 'name'))));
    }

    /**
     * The browser of a page: a mounted component has none.
     */
    private function browser(): Browser
    {
        return $this->browser ?? Assert::fail('A mounted component has no browser: use InteractsWithPhem::visit() to test a page.');
    }

    private function context(): string
    {
        return match (true) {
            $this->reload => 'The last event reloads the page (409).',
            null !== $this->redirect => \sprintf('The last response redirects to "%s".', $this->redirect),
            200 !== $this->status => \sprintf('The status of the last response is %d.', $this->status),
            default => '',
        };
    }
}
