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

use Phem\EventListener\PageIsGrantedListener;
use Phem\Handler\IsGrantedCheck;
use Phem\Metadata\ComponentMetadata;
use Phem\Path\EntityPathConverter;
use Phem\Path\PathResolver;
use Phem\Path\ScalarPathConverter;
use Phem\Tests\Fixtures\GrantedHandlers\ExpressionSubjectPage;
use Phem\Tests\Fixtures\GrantedHandlers\GetOnlyPage;
use Phem\Tests\Fixtures\GrantedHandlers\HeaderSubjectPage;
use Phem\Tests\Fixtures\GrantedHandlers\HiddenPage;
use Phem\Tests\Fixtures\GrantedHandlers\RequestSubjectPage;
use Phem\Tests\Fixtures\GrantedHandlers\StateSubjectPage;
use Phem\Tests\Fixtures\ScientistFinder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

require_once \dirname(__DIR__).'/Fixtures/GrantedHandlers.php';

/**
 * The #[IsGranted] of a page (see PageIsGrantedTest for its render and its events in the kernel).
 */
final class PageIsGrantedListenerTest extends TestCase
{
    /** @var list<mixed> */
    private array $subjects = [];

    public function testAnExpressionGetsThePathPropsAsArgs(): void
    {
        $this->check(ExpressionSubjectPage::class, '/expression/1', ['id' => 1], ['id' => 'scientist']);

        self::assertSame(['Ada'], $this->subjects);
    }

    public function testAHeaderPropIsASubject(): void
    {
        $this->check(HeaderSubjectPage::class, '/header-subject', server: ['HTTP_CF_IPCOUNTRY' => 'ES']);

        self::assertSame(['ES'], $this->subjects);
    }

    public function testAnArgumentOfTheControllerIsASubject(): void
    {
        $this->check(RequestSubjectPage::class, '/request-subject');

        self::assertInstanceOf(Request::class, $this->subjects[0] ?? null, 'as for a controller: the page controller has a $request argument');
    }

    public function testAStatusCodeGivesTheHttpExceptionOfTheStatus(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Not here.');

        $this->check(HiddenPage::class, '/hidden', granted: false);
    }

    public function testAnEntityThatDoesNotExistIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->check(ExpressionSubjectPage::class, '/expression/9', ['id' => 9], ['id' => 'scientist']);
    }

    public function testAnEventForAnEntityThatDoesNotExistIsLeftToTheEventController(): void
    {
        // No handler runs: the event answers 409, and the browser loads the page again.
        $event = $this->check(ExpressionSubjectPage::class, '/expression/9', ['id' => 9], ['id' => 'scientist'], 'POST', false, ['HTTP_X_PHEM_EVENT' => '1']);

        self::assertSame([], $this->subjects, 'no check');
        $response = ($event->getController())();
        self::assertInstanceOf(Response::class, $response, 'the controller of the event is replaced');
        self::assertSame(409, $response->getStatusCode());
        self::assertSame('{"reload":true}', $response->getContent());

        // An upload runs before the checks of the state.
        $this->expectException(NotFoundHttpException::class);
        $this->check(ExpressionSubjectPage::class, '/expression/9', ['id' => 9], ['id' => 'scientist'], 'POST', false, ['HTTP_X_PHEM_EVENT' => '1', 'HTTP_X_PHEM_UPLOAD' => '1']);
    }

    public function testASubjectThatIsNotAPathPropIsAnError(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Could not find the subject "count" for the #[IsGranted] attribute of the page "Phem\Tests\Fixtures\GrantedHandlers\StateSubjectPage". Add a #[Path] or #[Header] property "$count" to the page');

        $this->check(StateSubjectPage::class, '/state/1', ['id' => 1], ['id' => 'scientist']);
    }

    public function testTheMethodsOfTheAttributeLimitTheCheck(): void
    {
        $this->check(GetOnlyPage::class, '/get-only', method: 'POST', granted: false);

        $this->expectException(AccessDeniedException::class);
        $this->check(GetOnlyPage::class, '/get-only', granted: false);
    }

    public function testAPageWithTheAttributeNeedsTheSecurity(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The #[IsGranted] attribute of a page needs the security of Symfony.');

        $this->dispatch(new PageIsGrantedListener(), GetOnlyPage::class, Request::create('/get-only'));
    }

    /**
     * @param array<string, mixed>  $params  the route values
     * @param array<string, string> $mapping the mapped route values (`{id:scientist}`)
     * @param array<string, string> $server  the headers
     */
    private function check(string $page, string $uri, array $params = [], array $mapping = [], string $method = 'GET', bool $granted = true, array $server = []): ControllerArgumentsEvent
    {
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(function (mixed $attribute, mixed $subject) use ($granted): bool {
            $this->subjects[] = $subject;

            return $granted;
        });

        $request = Request::create($uri, $method, server: $server);
        $request->attributes->add(['_route_params' => $params, '_route_mapping' => $mapping] + $params);
        $paths = new PathResolver(new ComponentMetadata(), [new ScalarPathConverter(), new EntityPathConverter(new ScientistFinder())]);

        return $this->dispatch(new PageIsGrantedListener(new IsGrantedCheck($authorization), $paths), $page, $request);
    }

    private function dispatch(PageIsGrantedListener $listener, string $page, Request $request): ControllerArgumentsEvent
    {
        $request->attributes->set('_phem_page', $page);

        // As the page controller: `__invoke(Request $request)`.
        $controller = static fn (Request $request): null => null;
        $event = new ControllerArgumentsEvent($this->createStub(HttpKernelInterface::class), $controller, [$request], $request, HttpKernelInterface::MAIN_REQUEST);
        $listener->onKernelControllerArguments($event);

        return $event;
    }
}
