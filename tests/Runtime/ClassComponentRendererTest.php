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

use Phem\Argument\CallableArguments;
use Phem\Attribute\Page;
use Phem\RedirectTo;
use Phem\Rendering\ClassComponentRenderer;
use Phem\Rendering\ComponentFactory;
use Phem\Rendering\Fiber;
use Phem\Rendering\PageRedirect;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The `mount()` of a class component gets the arguments of a Symfony controller. A `mount()`
 * with no parameters is a direct call.
 */
final class ClassComponentRendererTest extends TestCase
{
    public function testAMountWithNoParametersIsCalled(): void
    {
        self::assertSame('mounted', $this->render(MountWithNoParameters::class, new RequestStack()));
    }

    public function testAMountGetsTheCurrentRequest(): void
    {
        $requests = new RequestStack();
        $requests->push(Request::create('/events', 'POST'));

        self::assertSame('POST /events', $this->render(MountWithRequest::class, $requests));
    }

    public function testAMountOutsideARequestGetsARequestForTheRoot(): void
    {
        // The phem:render command has no request stack.
        self::assertSame('GET /', $this->render(MountWithRequest::class, null));
    }

    public function testAMountWithAnEmptyRequestStackGetsARequestForTheRoot(): void
    {
        // The phem:render command and the stream pushes of a worker: the container has a request
        // stack with no request.
        self::assertSame('GET /', $this->render(MountWithRequest::class, new RequestStack()));
    }

    public function testAMountParameterWithTheNameOfARouteValueDoesNotGetIt(): void
    {
        $request = Request::create('/items/ada');
        $request->attributes->add(['_route' => 'item', 'slug' => 'ada', '_route_params' => ['slug' => 'ada', '_phem_page' => 'item']]);
        $requests = new RequestStack();
        $requests->push($request);

        self::assertSame('no route value item', $this->render(MountWithRouteValue::class, $requests));
    }

    public function testTheMountOfAPageWithARequestStillRedirects(): void
    {
        $requests = new RequestStack();
        $requests->push(Request::create('/old?to=new'));

        try {
            $this->render(RedirectingMount::class, $requests);
            self::fail('The mount() of the page redirects.');
        } catch (PageRedirect $e) {
            self::assertSame(['to' => 'new'], $e->redirect->values);
        }
    }

    public function testAParameterWithNoValueFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/MountWithUnknownParameter::mount" requires the "\$thing" argument/');

        $this->render(MountWithUnknownParameter::class, new RequestStack());
    }

    /**
     * @param class-string $class
     */
    private function render(string $class, ?RequestStack $requests): mixed
    {
        $factory = new class implements ComponentFactory {
            public function create(string $fqcn): object
            {
                return new $fqcn();
            }
        };
        $renderer = new ClassComponentRenderer($factory, arguments: new CallableArguments(), requests: $requests);

        return $renderer->render(new Fiber(Fiber::idOf('/'.$class.'#0'), '/'.$class.'#0', $class), []);
    }
}

final class MountWithNoParameters
{
    private string $log = '';

    public function mount(): void
    {
        $this->log = 'mounted';
    }

    public function render(): string
    {
        return $this->log;
    }
}

final class MountWithRequest
{
    private string $log = '';

    public function mount(Request $request): void
    {
        $this->log = $request->getMethod().' '.$request->getPathInfo();
    }

    public function render(): string
    {
        return $this->log;
    }
}

final class MountWithRouteValue
{
    private string $log = '';

    public function mount(Request $request, ?string $slug = null): void
    {
        $this->log = ($slug ?? 'no route value').' '.$request->attributes->get('_route');
    }

    public function render(): string
    {
        return $this->log;
    }
}

#[Page('/old')]
final class RedirectingMount
{
    public function mount(Request $request): RedirectTo
    {
        return new RedirectTo(MountWithNoParameters::class, ['to' => $request->query->get('to')]);
    }

    public function render(): string
    {
        return '';
    }
}

final class MountWithUnknownParameter
{
    public function mount(UnknownThing $thing): void
    {
    }

    public function render(): string
    {
        return '';
    }
}

final class UnknownThing
{
}
