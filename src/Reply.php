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

namespace Phem;

/**
 * The reply of an event handler: the toasts, the screen reader messages and the browser events
 * that go with the response, and what the browser does after the morph. The handler declares
 * `Reply $reply` at any position, alone or with the Event, or not at all. A handler that fails
 * sends no browser events. After a redirect, the next page shows them.
 */
final class Reply
{
    /**
     * Shows toast messages after the morph (see Phem\Toasts): `$reply->toast->error('No stock')`,
     * with a method for each type, or `$reply->toast->show('Saved')` for a toast with no type.
     */
    public readonly Toasts $toast;

    /**
     * The output of a `#[Streamed]` handler, sent while it runs (see Phem\ReplyStream):
     * `$reply->stream->append('answer', $token)`.
     */
    public readonly ReplyStream $stream;

    private readonly Announcements $announcements;
    private bool $refresh = false;
    private bool $clearFiles = false;

    /**
     * @var list<array{\Closure, list<mixed>}>
     */
    private array $calls = [];

    /**
     * @param BrowserEventDispatcher $dispatcher sends the browser events with the response
     * @param BrowserHistory         $history    clears the history of the browser with the response
     * @param ReplyStream            $stream     the output of a #[Streamed] handler
     * @param bool                   $async      whether the handler is #[Async]: the page does not render after it
     */
    public function __construct(
        private readonly BrowserEventDispatcher $dispatcher,
        private readonly BrowserHistory $history = new BrowserHistory(),
        ReplyStream $stream = new ReplyStream(),
        private readonly bool $async = false,
    ) {
        $this->stream = $stream;
        $this->toast = new Toasts($dispatcher);
        $this->announcements = new Announcements($dispatcher);
    }

    /**
     * Announces the message to screen readers after the morph, with no toast on the screen. Use
     * it for a change that a screen reader does not see, as the new number of results of a
     * search: `$reply->announce('3 results')`.
     *
     * @throws \InvalidArgumentException for an empty message
     */
    public function announce(string $message): void
    {
        $this->announcements->announce($message);
    }

    /**
     * Sends a browser event with the response: after the morph, the browser dispatches a
     * `CustomEvent` named `phem:<name>`, with the detail (see Phem\BrowserEventDispatcher).
     *
     * @param string $name   letters, digits and `_ - . :`, and not a name of the browser (`done`)
     * @param mixed  $detail a value that JSON can encode
     *
     * @throws \InvalidArgumentException for a name or a detail that is not valid
     */
    public function dispatch(string $name, mixed $detail = null): void
    {
        $this->dispatcher->dispatch($name, $detail);
    }

    /**
     * Calls a method of a component after this handler, as the next event of the page:
     * `$reply->then($this->show(...), $summary)`. It runs on the state that the page has then, so an
     * #[Async] handler gives its result to it. The calls run in their order. A call goes nowhere when
     * its component is not in the page any more.
     *
     * The arguments go through the browser: they are signed, so the user cannot change them, but the
     * user can read them, and can send the call again. Each one is a value of JSON, or an object of
     * the type of its parameter that #[State] can keep. The method checks the access as any handler.
     *
     * @param \Closure $method       a method of a component, as `$this->show(...)`: it can be private
     * @param mixed    ...$arguments the first arguments of the method, by position
     *
     * @throws \LogicException for a function that is not a method of a component, for a named
     *                         argument, or for more arguments than the method has parameters
     */
    public function then(\Closure $method, mixed ...$arguments): void
    {
        $function = new \ReflectionFunction($method);
        if (null === $function->getClosureThis() || $function->isAnonymous()) {
            throw new \LogicException('`$reply->then()` needs a method of a component, such as `$this->show(...)`: a closure cannot go to the next event.');
        }

        if (!array_is_list($arguments)) {
            throw new \LogicException(\sprintf('`$reply->then()` gives the arguments of `%s()` by position: remove the names.', $function->getName()));
        }

        if (!$function->isVariadic() && \count($arguments) > $function->getNumberOfParameters()) {
            throw new \LogicException(\sprintf('`$reply->then()` gives %d arguments to `%s()`, which has %d parameters.', \count($arguments), $function->getName(), $function->getNumberOfParameters()));
        }

        $this->calls[] = [$method, $arguments];
    }

    /**
     * Renders the full page after the handler. By default, only the component of the handler,
     * the components whose state changed, and their children with new props render again. Call
     * it when the handler changes data that other components read.
     *
     * @throws \LogicException in an #[Async] handler: call it in the method of then()
     */
    public function refresh(): void
    {
        $this->notAsync('refresh');
        $this->refresh = true;
    }

    /**
     * Empties the file inputs that sent their files with the submit, in the browser, after the
     * morph. By default, the morph keeps the files of an input, and the next submit sends them
     * again. Call it when the handler took the files (for example, it stored them).
     *
     * @throws \LogicException in an #[Async] handler: call it in the method of then()
     */
    public function clearFiles(): void
    {
        $this->notAsync('clearFiles');
        $this->clearFiles = true;
    }

    /**
     * Tells all the tabs of the browser to drop the copies of the pages that they keep in memory,
     * so the Back button does not show them again (see Phem\BrowserHistory). Call it when the
     * user changes without a logout of the firewall: a deleted account, another team. It works
     * with a redirect too.
     *
     * @throws \LogicException in an event with a #[Streamed] handler: its response sent its headers already
     */
    public function clearHistory(): void
    {
        if ($this->stream->headersSent()) {
            throw new \LogicException('A handler of an event with a #[Streamed] handler cannot clear the history: the response sent its headers before the handlers ran. Clear it in another event.');
        }

        $this->history->clear();
    }

    /**
     * Whether the handler asked for a render of the full page (see refresh()).
     */
    public function refreshes(): bool
    {
        return $this->refresh;
    }

    /**
     * Whether the handler took the files of the form (see clearFiles()).
     */
    public function clearsFiles(): bool
    {
        return $this->clearFiles;
    }

    /**
     * The methods that run after the handler, with their arguments (see then()).
     *
     * @return list<array{\Closure, list<mixed>}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    private function notAsync(string $method): void
    {
        if ($this->async) {
            throw new \LogicException(\sprintf('An #[Async] handler cannot call `$reply->%s()`: the page does not render after it. Call it in the method of `$reply->then()`.', $method));
        }
    }
}
