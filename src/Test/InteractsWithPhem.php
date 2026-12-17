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

use Phem\BrowserEventDispatcher;
use Phem\DependencyInjection\TestPublisherPass;
use Phem\DependencyInjection\TestServerErrorsPass;
use Phem\DependencyInjection\TestStreamConnectionPass;
use Phem\Handler\ObjectIdentifier;
use Phem\Http\FeedStreams;
use Phem\Listener\HeardEvents;
use Phem\Metadata\ComponentMetadata;
use Phem\Path\EntityFinder;
use Phem\Rendering\EventRenderer;
use Phem\Rendering\FeedIdentity;
use Phem\Rendering\Renderer;
use Phem\State\StateAccessor;
use Phem\State\StateCodec;
use Phem\State\UrlQuery;
use Phem\Stream\MemoryPublisher;
use Phem\Test\Internal\Browser;
use Phem\Test\Internal\ComponentDriver;
use Phem\Test\Internal\ComponentToken;
use Phem\Test\Internal\EntityProps;
use Phem\Test\Internal\ErrorPageDriver;
use Phem\Test\Internal\FirewallUserProviders;
use Phem\Test\Internal\FormSubmission;
use Phem\Test\Internal\PageDriver;
use Phem\Test\Internal\ServerErrors;
use Phem\Test\Internal\TestLogin;
use Phem\Test\Internal\TestStreamConnection;
use Phem\Test\Internal\UserRefresher;
use Phem\Upload\UploadController;
use Phem\Upload\UploadResolver;
use PHPUnit\Framework\Attributes\After;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\ErrorHandler\ErrorRenderer\ErrorRendererInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Tests the components and the pages of an application, with no browser. Use it in a
 * KernelTestCase (`framework.test: true`):
 *
 *     $this->mount(Counter::class)->click('button')->assertState('count', 1);
 *     $this->visit('/counters')->click('button')->assertSee('Clicked 1 times');
 *
 * @phpstan-require-extends KernelTestCase
 */
trait InteractsWithPhem
{
    /**
     * Whether visit() set the web mode of the Symfony runtime (see resetPhemRuntimeMode()).
     */
    private bool $phemRuntimeModeSet = false;

    /**
     * Renders a component with its props, in the process of the test. Its events run as in the
     * EventController, with no HTTP request: the access rules of a page do not apply. Give a
     * slot (`children`) as a Phem\Html value.
     *
     * A user signs in for the first render and for each event, as KernelBrowser::loginUser():
     *
     *     $this->mount(QuickAdd::class, ['project' => $project], user: $member)->submit('form');
     *
     * Each mounted component keeps its own token, as the session of its own browser: a handler
     * that signs the user in or out changes the user of the next events of this component only.
     * With no user, the component starts with no token.
     *
     * The services reset before each event, as between two requests. Then each entity prop (also
     * the entities of an array or a Collection prop) is found again by its identifier, and the
     * user is loaded again with the user provider of its firewall: the handler gets managed
     * objects, as in a request. A firewall that the app does not have fails at the first event.
     *
     * @param class-string|string  $component the class of a class component, or the name of a function component
     * @param array<string, mixed> $props
     * @param UserInterface|null   $user      the user to sign in, or null for an anonymous user
     * @param string               $firewall  the firewall of the token of the user
     */
    protected function mount(string $component, array $props = [], ?UserInterface $user = null, string $firewall = 'main'): ComponentTester
    {
        $container = static::getContainer();
        $requests = $container->has('request_stack') ? $container->get('request_stack') : null;
        $resetter = $container->has('services_resetter') ? $container->get('services_resetter') : null;
        $tokens = $container->has('security.token_storage') ? $container->get('security.token_storage') : null;
        $sessions = $container->has('session.factory') ? $container->get('session.factory') : null;
        $renderer = $container->get('phem.renderer');
        $accessor = $container->get('phem.state_accessor');
        $codec = $container->get('phem.state_codec');
        $dispatcher = $container->get('phem.browser_event_dispatcher');
        $metadata = $container->get('phem.metadata');
        $events = $container->get('phem.event_renderer');
        $identity = $container->get('phem.feed_identity');
        $uploads = $container->get('phem.controller.upload');
        $resolver = $container->get('phem.upload_resolver');
        $identifier = $container->has('phem.object_identifier') ? $container->get('phem.object_identifier') : null;
        $finder = $container->has('phem.entity_finder') ? $container->get('phem.entity_finder') : null;
        $heard = $container->get('phem.heard_events');
        \assert($renderer instanceof Renderer && $accessor instanceof StateAccessor && $codec instanceof StateCodec && $dispatcher instanceof BrowserEventDispatcher && $metadata instanceof ComponentMetadata && $events instanceof EventRenderer && $identity instanceof FeedIdentity && $heard instanceof HeardEvents);

        $token = null !== $user ? $this->phemLogin()->token($user, $firewall) : null;

        return new ComponentTester(new ComponentDriver(
            $renderer,
            $accessor,
            $codec,
            $events,
            ltrim($component, '\\'),
            $props,
            $requests instanceof RequestStack ? $requests : null,
            $resetter instanceof ResetInterface ? $resetter : null,
            $sessions instanceof SessionFactoryInterface ? $sessions->createSession() : null,
            $dispatcher,
            new UrlQuery($metadata),
            new FeedStreams($identity),
            $uploads instanceof UploadController ? $uploads : null,
            $resolver instanceof UploadResolver ? $resolver : null,
            $tokens instanceof TokenStorageInterface ? new ComponentToken($tokens, $token, new UserRefresher(new FirewallUserProviders($container), $identifier instanceof ObjectIdentifier ? $identifier : null)) : null,
            new EntityProps($identifier instanceof ObjectIdentifier ? $identifier : null, $finder instanceof EntityFinder ? $finder : null),
            heard: $heard,
        ));
    }

    /**
     * Loads a page with the HTTP kernel. Its events go to the URL of the page, as from the
     * browser: the access rules of the page and the signature of the state apply. Each call is a
     * new browser, with only the cookies that you give:
     *
     *     $this->visit('/bag', cookies: ['currency' => 'EUR'])->assertSee('0,00 €');
     *
     * A user signs in with a session, as KernelBrowser::loginUser(): the browser starts with the
     * session cookie of the user. Only a stateful firewall reads the session:
     *
     *     $this->visit('/projects/PHEM/board', user: $member)->assertSee('Add a task');
     *
     * @param array<string, string> $server   more server values and headers for each request (`HTTP_ACCEPT_LANGUAGE`)
     * @param array<string, string> $cookies  name => value: cookies of the browser for the host of the URL
     * @param UserInterface|null    $user     the user to sign in, or null for an anonymous user
     * @param string                $firewall the firewall context of the session: the name of the firewall, or its `context` option
     */
    protected function visit(string $uri, array $server = [], array $cookies = [], ?UserInterface $user = null, string $firewall = 'main'): ComponentTester
    {
        // As WebTestCase: in the CLI mode, Symfony renders an HTTP error with CliErrorRenderer,
        // not with the error page of the application.
        if (!isset($_SERVER['APP_RUNTIME_MODE'])) {
            $_SERVER['APP_RUNTIME_MODE'] = 'web=1';
            $this->phemRuntimeModeSet = true;
        }

        // A cookie that the test gives with the same name wins.
        if (null !== $user) {
            $cookies = [...$this->phemLogin()->sessionCookie($user, $firewall), ...$cookies];
        }

        $browser = new Browser(fn (Browser $browser, string $url, ?FormSubmission $submission = null): ComponentTester => $this->visitIn($browser, $url, $server, $submission));

        return $browser->open('', $uri, $cookies);
    }

    /**
     * Renders the error page of an error at a URL (see Phem\Attribute\ErrorPage), as the preview
     * at `/_error/{code}` does. An int is the status of an HttpException. An error page has no
     * events:
     *
     *     $this->errorPage(404, '/admin/missing')->assertSee('Back to the admin');
     */
    protected function errorPage(int|\Throwable $error, string $uri = '/'): ComponentTester
    {
        $container = static::getContainer();
        $renderer = $container->get('phem.error_page_renderer');
        $requests = $container->get('request_stack');
        $sessions = $container->has('session.factory') ? $container->get('session.factory') : null;
        \assert($renderer instanceof ErrorRendererInterface && $requests instanceof RequestStack);

        // As the error sub-request of Symfony: the session of the browser goes with it.
        $request = Request::create($uri);
        $request->attributes->set('showException', false);
        if ($sessions instanceof SessionFactoryInterface) {
            $request->setSession($sessions->createSession());
        }

        $requests->push($request);

        try {
            $exception = $renderer->render(\is_int($error) ? HttpException::fromStatusCode($error) : $error);
        } finally {
            $requests->pop();
        }

        return new ComponentTester(new ErrorPageDriver($exception->getAsString(), $exception->getStatusCode(), $uri));
    }

    /**
     * Removes the web mode of the Symfony runtime that visit() set.
     */
    #[After]
    public function resetPhemRuntimeMode(): void
    {
        if ($this->phemRuntimeModeSet) {
            unset($_SERVER['APP_RUNTIME_MODE']);
            $this->phemRuntimeModeSet = false;
        }
    }

    /**
     * The Mercure hub of a test with a real browser (Playwright) whose requests the kernel of the
     * test handles, for the updates that the application publishes from now (see BrowserHub).
     */
    protected function browserHub(): BrowserHub
    {
        // With `framework.test: true` (getContainer() needs it), the streams go to memory.
        $publisher = static::getContainer()->get(TestPublisherPass::ID);
        \assert($publisher instanceof MemoryPublisher);

        return new BrowserHub($publisher);
    }

    /**
     * The sign-in of a user with the token storage and the session factory of the container.
     */
    private function phemLogin(): TestLogin
    {
        $container = static::getContainer();
        $tokens = $container->has('security.token_storage') ? $container->get('security.token_storage') : null;
        $sessions = $container->has('session.factory') ? $container->get('session.factory') : null;

        return new TestLogin(
            $tokens instanceof TokenStorageInterface ? $tokens : null,
            $sessions instanceof SessionFactoryInterface ? $sessions : null,
        );
    }

    /**
     * Loads a page in a browser: the pages of one browser share its cookies and its server values.
     * A form submission sends the form to the URL in place of a GET.
     *
     * @param array<string, string> $server
     */
    private function visitIn(Browser $browser, string $uri, array $server, ?FormSubmission $submission = null): ComponentTester
    {
        $errors = static::getContainer()->get(TestServerErrorsPass::ID);
        \assert($errors instanceof ServerErrors && null !== static::$kernel);

        $publisher = static::getContainer()->get(TestPublisherPass::ID);
        $updates = $publisher instanceof MemoryPublisher ? $publisher->updates(...) : null;

        $stream = static::getContainer()->has(TestStreamConnectionPass::ID) ? static::getContainer()->get(TestStreamConnectionPass::ID) : null;

        $driver = new PageDriver(static::$kernel, $errors, $uri, $server, $browser->jar(), submission: $submission, stream: $stream instanceof TestStreamConnection ? $stream : null);

        return new ComponentTester($driver, $browser, $updates);
    }
}
