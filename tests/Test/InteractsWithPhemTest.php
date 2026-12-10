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

namespace Phem\Tests\Test;

use Phem\Html;
use Phem\State\StateCache;
use Phem\Test\ComponentTester;
use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\Limits;
use Phem\Tests\Fixtures\TestKernel;
use Phem\ToastType;
use PHPUnit\Framework\AssertionFailedError;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class InteractsWithPhemTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see them).
    private const COUNTER = 'App\Ui\Common\Counter';
    private const SIGNUP = 'App\Ui\Signup\Signup';
    private const NOTIFIER = 'App\Ui\Notify\Notifier';
    private const SEARCH = 'App\Ui\Announce\Search';
    private const PROFILE = 'App\Ui\Bind\Profile';
    private const CATALOG = 'App\Ui\Url\Catalog';
    private const UPLOADER = 'App\Ui\Upload\Uploader';
    private const DROP_ZONE = 'App\Ui\Upload\DropZone';
    private const UPLOAD_FORM = 'App\Ui\Upload\UploadForm';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testMountRendersAComponentWithItsProps(): void
    {
        $counter = $this->mount(self::COUNTER, ['label' => 'Hits', 'children' => new Html('<i>!</i>')])
            ->assertSee('Hits 0 times !')
            ->assertSeeHtml('<i>!</i>')
            ->assertSelectorExists('button[data-count="0"]')
            ->assertState('count', 0);

        self::assertMatchesRegularExpression('/^<button [^>]*data-phem-c="phem[0-9a-f]{12}">/', $counter->html(), 'the fiber id is on the root element');
    }

    public function testClickRunsTheHandlerAndMorphsTheComponent(): void
    {
        $this->mount(self::COUNTER, ['label' => 'Hits'])
            ->click('button')
            ->assertSee('Hits 1 times')
            ->assertSelectorExists('button[data-count="1"]')
            ->assertState('count', 1)
            ->click('button')
            ->assertState('count', 2);
    }

    public function testTheIsGrantedOfThePageClassDoesNotApplyInAComponentTest(): void
    {
        // The fixture app has no security: a check of the attribute would throw.
        $this->mount('App\\Ui\\Access\\GrantedCounterPage')->click('button')->assertState('count', 1);
    }

    public function testTheIsGrantedOfAComponentClassAppliesInAComponentTest(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The #[IsGranted] attribute of an event handler needs the security of Symfony.');

        $this->mount('App\\Ui\\Access\\GrantedCounter')->click('button');
    }

    public function testMountWithAUserNeedsTheSecurityBundle(): void
    {
        // The fixture app has no security (see SignInTest for the security environment).
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A test with a user needs the security of Symfony: install symfony/security-bundle.');

        $this->mount(self::COUNTER, user: new InMemoryUser('Ada', null));
    }

    public function testVisitWithAUserNeedsTheSecurityBundle(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A test with a user needs the security of Symfony: install symfony/security-bundle.');

        $this->visit('/', user: new InMemoryUser('Ada', null));
    }

    public function testTheMountOfAComponentGetsTheRequestOfTheTest(): void
    {
        $this->mount('App\\Ui\\Arguments\\MountedMethod')->assertSee('GET 0');

        $this->mount('App\\Ui\\Arguments\\MountArgumentsPage')
            ->assertSee('- /arguments/mount test')
            ->assertSee('GET 0')
            ->click('button')
            ->assertSee('POST 1')
            ->assertSee('- /arguments/mount test');
    }

    public function testLoadingElementHasTheScopeOfItsHandler(): void
    {
        $html = $this->mount(self::COUNTER)->assertSelectorExists('span.spinner[hidden]')->html();

        self::assertSame(1, preg_match('/data-phem-on-click="([^"]+)"/', $html, $click));
        self::assertSame(1, preg_match('/data-phem-loading="([^"]+)"/', $html, $loading));
        self::assertSame($click[1], $loading[1], 'the same id, with no ~2: phem:loading does not register the handler again');
    }

    public function testEachEventGetsNewServices(): void
    {
        $counter = $this->mount(self::COUNTER)->click('button')->click('button');

        // The services of the container go into the component; the test can change them.
        $limits = self::getContainer()->get(Limits::class);
        self::assertInstanceOf(Limits::class, $limits);
        $limits->max = 2;

        $counter->click('button')->assertState('count', 2)->assertSee('Clicked 2 times');
    }

    public function testChangeTypesInATextField(): void
    {
        $this->mount(self::SIGNUP)
            ->change('[name=name]', 'Ada')
            ->assertSelectorTextContains('#hello', 'Hello Ada')
            ->assertState('name', 'Ada')
            ->assertSelectorExists('input[name=name][value=Ada]');
    }

    public function testChangeChecksACheckboxAndSelectsAnOption(): void
    {
        $this->mount(self::SIGNUP)
            ->change('[name=agree]', true)
            ->assertSee('agreed, free')
            ->change('[name=plan]', 'pro')
            ->assertSee('agreed, pro')
            ->assertState('plan', 'pro')
            ->change('[name=agree]', false)
            ->assertSee('not agreed, pro');
    }

    public function testFillSendsTheBoundValuesWithTheNextEvent(): void
    {
        $this->mount(self::PROFILE)
            ->assertSelectorExists('input[name=size][value=s][checked]')
            ->assertSelectorExists('select[name=plan] option[value=free][selected]')
            ->fill('input[name=name]', 'Ada')
            ->fill('input[name=age]', '36')
            ->fill('input[name=agree]', true)
            ->fill('input[name=tag-b]', true)
            ->fill('input[name=size]', 'l')
            ->fill('select[name=plan]', 'pro')
            ->fill('select[name=fields]', ['year'])
            ->fill('textarea[name=bio]', 'Hi')
            ->assertState('name', '')
            ->click('button[type=submit]')
            ->assertSelectorTextContains('#summary', 'Ada, 36, agreed, b, l, pro, year, Hi, saves 1')
            ->assertState('name', 'Ada')
            ->assertState('age', 36)
            ->assertState('tags', ['b'])
            ->assertState('size', 'l')
            ->assertSelectorExists('input[name=name][value=Ada]')
            ->assertSelectorExists('input[name=size][value=l][checked]')
            ->assertSelectorExists('select[name=plan] option[value=pro][selected]');
    }

    public function testABoundValueOfTheWrongTypeGetsTheServerValueBack(): void
    {
        $this->mount(self::PROFILE)
            ->fill('input[name=age]', 'abc')
            ->fill('input[name=name]', 'Ada')
            ->click('button[type=submit]')
            ->assertState('age', null)
            ->assertState('name', 'Ada')
            ->assertSelectorExists('input[name=age][value=""]');
    }

    public function testFillSendsTheValueOfABoundPath(): void
    {
        $this->mount(self::PROFILE)
            ->fill('input[name=status]', 'closed')
            ->fill('input[name=min]', '5')
            ->fill('select[name=ids]', ['3'])
            ->fill('input[name=row-0]', 'Grace')
            ->click('button[type=submit]')
            ->assertState('filters', ['status' => 'closed', 'min' => 5, 'ids' => [3]])
            ->assertState('rows', [['name' => 'Grace'], ['name' => 'Eve']])
            ->assertSelectorTextContains('#filters', 'closed, 5, 3, Grace+Eve');
    }

    public function testChangeOfALiveFieldSendsAnEventWithNoHandler(): void
    {
        $this->mount(self::PROFILE)
            ->change('input[name=query]', 'php')
            ->assertSee('Results for php')
            ->assertState('saves', 0);

        $this->visit('/bind')
            ->fill('input[name=name]', 'Ada')
            ->change('input[name=query]', 'php')
            ->assertSee('Results for php')
            ->assertSelectorTextContains('#summary', 'Ada,')
            ->click('button[type=submit]')
            ->assertSelectorTextContains('#summary', 'saves 1');
    }

    public function testABoundFieldInTheSlotOfAnotherComponent(): void
    {
        $this->visit('/bind-page')
            ->change('input[name=name]', 'Ada')
            ->assertSelectorTextContains('#hello', 'Hello Ada')
            ->assertState('name', 'Ada');
    }

    public function testKeyAndFocusEvents(): void
    {
        $this->mount(self::SIGNUP)
            ->keyDown('[name=name]', 'Enter')
            ->focus('[name=name]')
            ->assertSee('key Enter, focused');
    }

    public function testCallSendsTheDetailToTheOnCallHandler(): void
    {
        $this->mount('App\Ui\Call\Board')
            ->call('#cards', ['card' => 'c', 'index' => 0])
            ->assertSelectorTextContains('#order', 'c,a,b')
            // An element in the list calls the handler of the list.
            ->call('#card-a', ['card' => 'a', 'index' => 2])
            ->assertSelectorTextContains('#order', 'c,b,a')
            // The handler checks the detail.
            ->call('#cards', 'not a move')
            ->assertSelectorTextContains('#order', 'c,b,a');
    }

    public function testCallOfAnElementWithNoOnCallHandlerFails(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('has no handler for the "call" event');

        $this->mount('App\Ui\Call\Board')->call('#order', []);
    }

    public function testVisibleSendsTheOnVisibleEvent(): void
    {
        $this->mount('App\Ui\Triggers\Timeline')
            ->assertSee('Item 2')
            ->assertDontSee('Item 3')
            ->visible('#more')
            ->assertSee('Item 4')
            ->visible('#more')
            ->assertSee('Item 6')
            // No more items: the trigger is gone.
            ->assertSelectorNotExists('#more');
    }

    public function testVisibleOfAnElementInTheTriggerFails(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('has no handler for the "visible" event');

        // The browser sends the event of the element itself, not of an element in it.
        $this->mount('App\Ui\Triggers\Timeline')->visible('#items');
    }

    public function testPollSendsTheOnPollEventUntilTheIntervalIsGone(): void
    {
        $tester = $this->mount('App\Ui\Triggers\Timeline')
            ->poll('#status')
            ->assertSee('Polls: 1')
            ->poll('#status')
            ->assertSee('Polls: 2');

        // The render gives no interval now: the browser does not poll.
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('The element "#status" has no "phem:poll" interval: the browser does not poll it.');
        $tester->poll('#status');
    }

    public function testKeyFiltersAndEventModifiers(): void
    {
        $this->mount('App\Ui\Modifiers\Inbox')
            // phem:key: the other keys send no event.
            ->keyDown('#draft', 'Enter')
            ->keyDown('#draft', 'Enter', ['ctrl'])
            ->keyUp('#search', 'a')
            ->keyUp('#search', 'Escape')
            // phem:stop: a click on the star does not open the row, and a click on the tags runs no handler.
            ->click('#star')
            ->click('#subject')
            ->assertSelectorTextContains('#log', 'send Enter, close Escape, star, open')
            ->assertSelectorExists('#row[data-phem-prevent]');
    }

    public function testShortcutClicksTheFirstElementThatCanRun(): void
    {
        $this->mount('App\Ui\Modifiers\Inbox')
            ->shortcut('k', ['mod'])
            ->shortcut('k', ['meta'])
            // The disabled button does not run: the next one with the shortcut gets the key.
            ->shortcut('e')
            // A field gets the focus in the browser, and sends no event.
            ->shortcut('/')
            ->shortcut('n')
            // A link with no onClick opens its page in the browser, and sends no event.
            ->shortcut('g')
            // A closed dialog and the content of a closed details do not run.
            ->shortcut('a')
            ->assertSelectorTextContains('#log', 'palette, palette, archive, archive');
    }

    public function testShortcutWithNoElementFails(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('No element that can run has the shortcut "ctrl+e" (`phem:shortcut`).');

        $this->mount('App\Ui\Modifiers\Inbox')->shortcut('e', ['ctrl']);
    }

    public function testClickInAStoppedElementWithNoHandlerFails(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('has no onClick handler');

        $this->mount('App\Ui\Modifiers\Inbox')->click('#tags');
    }

    public function testSubmitSendsTheFieldsOfTheForm(): void
    {
        $tester = $this->mount(self::SIGNUP, ['title' => 'Join'])
            ->assertSee('Join')
            ->change('[name=name]', 'Ada')
            ->submit('form', ['bio' => 'Mathematician', 'size' => 's', 'tags[]' => ['b']]);

        self::assertSame(['name' => 'Ada', 'plan' => 'free', 'size' => 's', 'tags[]' => 'b', 'bio' => 'Mathematician'], $tester->state()['submitted']);
    }

    public function testASubmitButtonIsAFieldOfTheForm(): void
    {
        $tester = $this->mount(self::SIGNUP)->click('button[value=save]');

        self::assertSame(['name' => '', 'plan' => 'free', 'size' => 'l', 'bio' => '', 'action' => 'save'], $tester->state()['submitted']);
        $tester->assertNoRedirect();
    }

    public function testAHandlerThatRedirects(): void
    {
        $this->mount(self::SIGNUP)
            ->submit('button[value=leave]')
            ->assertRedirect('/about');
    }

    public function testAnElementWithoutAHandlerFails(): void
    {
        $tester = $this->mount(self::SIGNUP);

        $this->assertFails(static fn () => $tester->click('#inert'), 'The element "#inert" has no onClick handler');
        $this->assertFails(static fn () => $tester->click('#off'), 'The element "#off" is disabled');
        $this->assertFails(static fn () => $tester->click('#missing'), 'No element matches "#missing"');
        $this->assertFails(static fn () => $tester->submit('form', ['unknown' => 'x']), 'The form has no field "unknown"');
        $this->assertFails(static fn () => $tester->change('[name=plan]', 'gold'), 'The select "[name=plan]" has no option "gold"');
        $this->assertFails(static fn () => $tester->assertState('count', 1), 'The state has no "count" property');
    }

    public function testVisitLoadsAPageAndSendsItsEventsOverHttp(): void
    {
        $this->visit('/signup')
            ->assertStatus(200)
            ->assertSelectorTextContains('title', 'Signup')
            ->assertSee('Join')
            ->change('[name=name]', 'Grace')
            ->assertStatus(200)
            ->assertSelectorTextContains('#hello', 'Hello Grace')
            ->change('[name=agree]', true)
            ->assertSee('agreed, free');
    }

    public function testVisitAssertsTheStateOfThePage(): void
    {
        $this->visit('/')
            ->assertState('count', 0)
            ->click('button.btn')
            ->assertState('count', 1)
            ->assertSee('Clicked 1 times');
    }

    /** As the browser, visit() sends only the signature, and the state again on a miss of the cache. */
    public function testVisitSendsTheStateWhenTheCacheDoesNotHaveIt(): void
    {
        $tester = $this->visit('/')->click('button.btn')->assertState('count', 1);

        $pool = static::getContainer()->get(StateCache::POOL);
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();

        $tester->click('button.btn')
            ->assertState('count', 2) // one click, also with the second request
            ->click('button.btn')
            ->assertState('count', 3);
    }

    public function testAssertStateOfAChildComponent(): void
    {
        $tester = $this->visit('/')
            ->click('button[data-count]')
            ->assertState('count', 1, in: 'button[data-count]')
            ->assertState('count', 0)
            ->assertState('count', 0, in: '#add')
            ->assertState('count', 0, in: 'title')
            ->click('#toggle')
            ->assertState('on', true, in: '#toggle')
            ->assertState('on', true, in: '#yes');

        self::assertSame(['on' => true], $tester->state(in: '#toggle'));
        $this->assertFails(static fn () => $tester->assertState('count', 1, in: '#toggle'), 'The state of the component around "#toggle" has no "count" property');
        $this->assertFails(static fn () => $tester->assertState('on', false, in: '#toggle'), 'The "on" state property of the component around "#toggle"');
        $this->assertFails(static fn () => $tester->assertState('on', true, in: '#missing'), 'No element matches "#missing"');
    }

    public function testMountAssertsTheStateOfAnElementOfTheComponent(): void
    {
        $this->mount(self::COUNTER)
            ->click('button')
            ->assertState('count', 1, in: 'button');
    }

    public function testVisitFollowsARedirectToAPage(): void
    {
        $this->visit('/go')
            ->click('#item')
            ->assertRedirect('/items/5?tab=notes')
            ->followRedirect()
            ->assertSelectorExists('#item');
    }

    public function testVisitFollowsTheRedirectOfAPageMount(): void
    {
        $this->visit('/guard/closed')
            ->assertRedirect('/items/7')
            ->followRedirect()
            ->assertSelectorExists('#item');
    }

    public function testVisitFollowsTheRedirectOfAHandler(): void
    {
        $this->visit('/leave')
            ->click('#leave')
            ->assertRedirect('/about')
            ->followRedirect()
            ->assertStatus(200)
            ->assertSelectorExists('#about');
    }

    public function testVisitOpensAUrlInTheSameBrowser(): void
    {
        $first = $this->visit('/cookies?set=theme=dark', ['HTTP_ACCEPT_LANGUAGE' => 'es']);
        self::assertSame('none', self::sent($first));
        self::assertSame(['theme' => 'dark'], $first->cookies());

        // The cookie of the first page, and its server values, go to the next page of the browser.
        $second = $first->visit('/cookies')->assertSelectorTextContains('#language', 'es');
        self::assertSame('theme=dark', self::sent($second));

        // The two pages share the cookies: a cookie of the second page goes with the events of the first page.
        $second->visit('/cookies?set=size=xl');
        self::assertSame(['size' => 'xl', 'theme' => 'dark'], $first->cookies());
        self::assertSame('size=xl theme=dark', self::sent($first->click('#again')));

        $first->visit('/cookies?clear=theme');
        self::assertSame('size=xl', self::sent($second->visit('/cookies')));
        self::assertSame(['size' => 'xl'], $second->cookies());

        // A new browser has no cookies.
        $other = $this->visit('/cookies');
        self::assertSame('none', self::sent($other));
        self::assertSame([], $other->cookies());

        $this->assertFails(fn () => $this->mount(self::COUNTER)->visit('/cookies'), 'A mounted component has no browser');
        $this->assertFails(fn () => $this->mount(self::COUNTER)->cookies(), 'A mounted component has no browser');
    }

    public function testVisitGivesCookiesToTheBrowser(): void
    {
        $page = $this->visit('/cookies', cookies: ['theme' => 'dark']);
        self::assertSame('theme=dark', self::sent($page));

        // The next pages of the browser get them too, with the cookies that they add.
        self::assertSame('size=xl theme=dark', self::sent($page->visit('/cookies/admin', ['size' => 'xl'])));
        self::assertSame('size=xl theme=dark', self::sent($page->click('#again')));

        // A given cookie replaces the cookie of a response on its host and the path "/", and a response replaces a given cookie.
        $page->visit('/cookies?set=theme=light')->visit('/cookies', ['theme' => 'blue']);
        self::assertSame(['size' => 'xl', 'theme' => 'blue'], $page->cookies());
        self::assertSame(['size' => 'xl', 'theme' => 'light'], $page->visit('/cookies?set=theme=light')->cookies());

        // A cookie of a response with a longer path stays, and wins on its path.
        $page->visit('/cookies?set=size=admin&path=/cookies/admin')->visit('/cookies', ['size' => 's']);
        self::assertSame('size=s theme=light', self::sent($page->visit('/cookies')));
        self::assertSame('size=admin theme=light', self::sent($page->visit('/cookies/admin')));

        // A given cookie goes to the host of the URL only.
        $page = $this->visit('http://shop.example/cookies', cookies: ['host' => 'only']);
        self::assertSame('host=only', self::sent($page));
        self::assertSame('none', self::sent($page->visit('http://www.shop.example/cookies')));
    }

    public function testVisitChecksTheGivenCookies(): void
    {
        // As in a browser, a __Secure- or a __Host- cookie goes on HTTPS and on localhost only.
        $page = $this->visit('http://shop.example/cookies', cookies: ['__Secure-token' => '1', '__Host-id' => '2']);
        self::assertSame('none', self::sent($page));
        self::assertSame('__Host-id=2 __Secure-token=1', self::sent($page->visit('https://shop.example/cookies')));
        self::assertSame('__Host-id=2 __Secure-token=1', self::sent($this->visit('/cookies', cookies: ['__Secure-token' => '1', '__Host-id' => '2'])));

        $this->assertThrows(fn () => $this->visit('/cookies', cookies: ['count' => 1]), 'The value of the cookie "count" is "int": give a string.'); // @phpstan-ignore argument.type
        $this->assertThrows(fn () => $this->visit('/cookies')->visit('/cookies', ['' => 'x']), 'A cookie cannot have the name ""');
    }

    public function testVisitOpensARelativeUrlFromThePage(): void
    {
        $page = $this->visit('http://shop.example/cookies/admin', cookies: ['host' => 'shop']);

        // As a link of the page: on its scheme and its host, and on its path.
        self::assertSame('http://shop.example/cookies', $page->visit('/cookies')->url());
        self::assertSame('b=1 host=shop', self::sent($page->visit('/cookies', ['b' => '1'])));
        self::assertSame('http://shop.example/cookies/admin', $page->visit('admin')->url());
        self::assertSame('http://shop.example/cookies/admin?set=a=1', $page->visit('?set=a=1')->url());
        self::assertSame('https://www.shop.example/cookies', $this->visit('https://shop.example/cookies')->visit('//www.shop.example/cookies')->url());

        // The relative redirect of a handler opens on the host of the page.
        $about = $this->visit('http://shop.example/leave')->click('#leave')->assertRedirect('/about')->followRedirect();
        $about->assertStatus(200)->assertSelectorExists('#about');
        self::assertSame('http://shop.example/about', $about->url());

        // A page with a relative URL stays on the host of Request::create().
        self::assertSame('/cookies/admin', $this->visit('/cookies/admin')->visit('admin')->url());
    }

    public function testVisitSendsACookieOnlyToItsHostAndPath(): void
    {
        $page = $this->visit('/cookies?set=area=admin&path=/cookies/admin');
        self::assertSame('none', self::sent($page->visit('/cookies')));
        self::assertSame([], $page->visit('/cookies')->cookies());
        self::assertSame('area=admin', self::sent($page->visit('/cookies/admin')));
        self::assertSame(['area' => 'admin'], $page->visit('/cookies/admin')->cookies());

        // A cookie with no Domain goes to its host only. A cookie with a Domain goes to its subdomains too.
        $page = $this->visit('http://shop.example/cookies?set=host=only');
        self::assertSame('host=only', self::sent($page->visit('http://shop.example/cookies')));
        self::assertSame('none', self::sent($page->visit('http://www.shop.example/cookies')));
        self::assertSame([], $page->visit('http://www.shop.example/cookies')->cookies());
        $page->visit('http://shop.example/cookies?set=domain=all&domain=shop.example');
        self::assertSame('domain=all', self::sent($page->visit('http://www.shop.example/cookies')));

        // An empty Domain (the default session.cookie_domain of PHP) is no Domain.
        $page = $this->visit('/cookies?set=session=1&domain=');
        self::assertSame('session=1', self::sent($page->visit('/cookies')));
        self::assertSame(['session' => '1'], $page->visit('/cookies')->cookies());
        $page = $this->visit('http://shop.example/cookies?set=session=1&domain=');
        self::assertSame('none', self::sent($page->visit('http://www.shop.example/cookies')));

        // A Secure cookie goes on HTTPS and on localhost only.
        $page = $this->visit('http://shop.example/cookies?set=token=1&secure=1');
        self::assertSame('none', self::sent($page->visit('http://shop.example/cookies')));
        self::assertSame('token=1', self::sent($page->visit('https://shop.example/cookies')));
        self::assertSame(['token' => '1'], $page->visit('https://shop.example/cookies')->cookies());
        self::assertSame('token=1', self::sent($this->visit('/cookies?set=token=1&secure=1')->visit('/cookies')));
    }

    public function testVisitAssertsTheStatusOfAPage(): void
    {
        $this->visit('/private/counter')->assertStatus(403);
        $this->visit('/denied')->assertStatus(403);
    }

    public function testVisitSeesTheRateLimitOfThePage(): void
    {
        if (!class_exists(RateLimit::class)) {
            self::markTestSkipped('The #[RateLimit] attribute needs Symfony 8.1.');
        }

        // The limit of the fixture app is 2 events in a minute: the third click does not run.
        $this->visit('/limited')
            ->click('button')
            ->click('button')
            ->assertState('count', 2)
            ->click('button')
            ->assertStatus(429)
            ->assertState('count', 2);
    }

    public function testAssertDispatchedChecksTheBrowserEventsOfTheLastAction(): void
    {
        $tester = $this->mount(self::NOTIFIER)
            ->click('#save')
            ->assertDispatched('toast')
            ->assertDispatched('toast', ['message' => 'Saved 1'])
            ->assertDispatched('saved', 1)
            ->assertNotDispatched('clicked');

        $this->assertFails(static fn () => $tester->assertDispatched('clicked'), 'The last action did not dispatch the browser event "clicked" (it dispatched "toast", "saved")');
        $this->assertFails(static fn () => $tester->assertDispatched('saved', 2), 'The detail of the browser event "saved"');
        $this->assertFails(static fn () => $tester->assertNotDispatched('toast'), 'The last action dispatched the browser event "toast"');

        // Each action starts with no browser events.
        $tester->click('#quiet')->assertNotDispatched('toast');
        $this->assertFails(static fn () => $tester->assertDispatched('toast'), 'The last action did not dispatch the browser event "toast".');
    }

    public function testAssertToastChecksTheToastsOfTheLastAction(): void
    {
        $tester = $this->mount(self::NOTIFIER)
            ->click('#toast')
            ->assertToast('Saved')
            ->assertToast('Saved', ToastType::Success);

        $this->assertFails(static fn () => $tester->assertToast('Saved', ToastType::Error), 'The last action did not show the toast error "Saved" (it showed success "Saved").');
        $this->assertFails(static fn () => $tester->assertToast('Gone'), 'The last action did not show the toast "Gone" (it showed success "Saved").');

        // A toast of the dispatcher with no type has no type, as the controller shows it.
        $tester->click('#save')->assertToast('Saved 1');
        $this->assertFails(static fn () => $tester->assertToast('Saved 1', ToastType::Info), 'The last action did not show the toast info "Saved 1" (it showed "Saved 1").');

        $tester->click('#quiet');
        $this->assertFails(static fn () => $tester->assertToast('Saved 1'), 'The last action did not show the toast "Saved 1".');
    }

    public function testAssertToastChecksTheTitleOfAToast(): void
    {
        $tester = $this->mount(self::NOTIFIER)
            ->click('#export')
            ->assertToast('The file is in your downloads.')
            ->assertToast('The file is in your downloads.', ToastType::Success, 'Export complete')
            ->assertToast('The file is in your downloads.', title: 'Export complete')
            ->assertDispatched('toast', ['message' => 'The file is in your downloads.', 'type' => 'success', 'title' => 'Export complete']);

        $this->assertFails(static fn () => $tester->assertToast('The file is in your downloads.', title: 'Done'), 'The last action did not show the toast "Done: The file is in your downloads." (it showed success "Export complete: The file is in your downloads.").');
    }

    public function testAssertToastReadsTheDetailAsTheController(): void
    {
        $tester = $this->mount(self::NOTIFIER)
            ->click('#raw')
            // A string detail is the message.
            ->assertToast('Plain')
            // The controller shows a type that it does not know as no type.
            ->assertToast('Odd')
            ->assertToast('["a","b"]');

        $this->assertFails(static fn () => $tester->assertToast('Plain', ToastType::Info), 'The last action did not show the toast info "Plain" (it showed "Plain", "Odd", "["a","b"]").');

        // A toast with no message does not show.
        $this->assertFails(static fn () => $tester->assertToast(''), 'The last action did not show the toast "" (it showed "Plain", "Odd", "["a","b"]").');
    }

    public function testAssertAnnouncedChecksTheAnnouncementsOfTheLastAction(): void
    {
        $tester = $this->mount(self::NOTIFIER)
            ->click('#announce')
            ->assertAnnounced('3 results')
            ->assertAnnounced('Saved')
            ->assertDispatched('announce', ['message' => '3 results'])
            ->assertNotDispatched('toast');

        $this->assertFails(static fn () => $tester->assertAnnounced('Gone'), 'The last action did not announce "Gone" (it announced "3 results", "Saved").');
        // The browser does not announce an empty message.
        $this->assertFails(static fn () => $tester->assertAnnounced(' '), 'The last action did not announce " "');

        $this->visit('/notify')
            ->click('#announce')
            ->assertAnnounced('3 results');

        $tester->click('#quiet');
        $this->assertFails(static fn () => $tester->assertAnnounced('3 results'), 'The last action did not announce "3 results".');
    }

    public function testAssertAnnouncedSeesTheNewTextOfAPhemAnnounceElement(): void
    {
        // The page load does not announce.
        $tester = $this->mount(self::SEARCH)->assertSee('4 results');
        $this->assertFails(static fn () => $tester->assertAnnounced('4 results'), 'The last action did not announce "4 results".');

        // The grid has no handler: the event of the parent renders it again with a new text.
        $tester->click('#apples')->assertAnnounced('2 results')->assertNotDispatched('announce');
        $tester->click('#bananas')->assertAnnounced('1 results');

        // The same text again announces nothing.
        $tester->click('#star');
        $this->assertFails(static fn () => $tester->assertAnnounced('1 results'), 'The last action did not announce "1 results".');

        // An event of the browser does not announce.
        $tester->poll('#status')->assertSee('4 results');
        $this->assertFails(static fn () => $tester->assertAnnounced('4 results'), 'The last action did not announce "4 results".');
    }

    public function testAPushAndAReceiveWithNoRefreshDoNotAnnounce(): void
    {
        $other = $this->visit('/guestbook/lobby')
            ->click('#toggle')
            ->assertAnnounced('0 entries, open');

        // No push: the texts of the last event are gone.
        $other->receive();
        $this->assertFails(static fn () => $other->assertAnnounced('0 entries, open'), 'The last action did not announce "0 entries, open".');

        // The refresh of a push renders a new text, but does not announce it.
        $this->visit('/guestbook/lobby')->fill('input[name=text]', 'Hello')->click('#sign');
        $other->receive()->assertSee('1 entries, open');
        $this->assertFails(static fn () => $other->assertAnnounced('1 entries, open'), 'The last action did not announce "1 entries, open".');

        $other->click('#toggle')->assertAnnounced('1 entries');
    }

    public function testTheTesterHasTheBrowserEventsOfTheController(): void
    {
        $controller = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/dist/phem_controller.js');
        self::assertSame(1, preg_match('/const BROWSER_EVENTS = new Set\(\[([^\]]*)\]\)/', $controller, $match));
        preg_match_all('/"([^"]+)"/', $match[1], $names);

        self::assertSame($names[1], new \ReflectionClassConstant(ComponentTester::class, 'BROWSER_EVENTS')->getValue());
    }

    public function testAHandlerShowsAToastWithTheInjectedService(): void
    {
        $this->mount(self::NOTIFIER)
            ->click('#remind')
            ->assertToast('Check the stock', ToastType::Warning)
            ->assertDispatched('toast', ['message' => 'Check the stock', 'type' => 'warning', 'duration' => 0]);

        $this->visit('/notify')
            ->click('#remind')
            ->assertToast('Check the stock', ToastType::Warning);
    }

    public function testAssertDispatchedSeesTheEventsOfEachHandlerOfAnAction(): void
    {
        $this->mount(self::NOTIFIER)
            ->click('#send')
            ->assertDispatched('clicked', null)
            ->assertDispatched('submitted', ['action' => 'send']);
    }

    public function testAHandlerRepliesWithOnlyTheReplyOrWithTheEventToo(): void
    {
        // `toast(Reply $reply)`: only the reply.
        $tester = $this->mount(self::NOTIFIER)
            ->click('#toast')
            ->assertToast('Saved', ToastType::Success);

        // `submitted(Event $e, Reply $reply)`: the form of the event goes in the reply.
        $tester->click('#send')->assertDispatched('submitted', ['action' => 'send']);
    }

    public function testAHandlerThatRedirectsSendsItsBrowserEventsToTheNextPage(): void
    {
        $this->mount(self::NOTIFIER)->click('#leave')->assertRedirect('/about')->assertToast('Bye')->assertDispatched('toast', ['message' => 'Bye']);
        $this->visit('/notify')->click('#leave')->assertRedirect('/about')->assertToast('Bye')->assertDispatched('toast', ['message' => 'Bye'])->assertAnnounced('You left the page.');
        $this->visit('/flash/closing')->click('#close')->assertRedirect('/about')->assertToast('Closed');
        $this->visit('/go')->click('#about')->assertRedirect('/about')->assertNotDispatched('toast');
    }

    public function testVisitGetsTheBrowserEventsOverHttp(): void
    {
        $this->visit('/notify')
            ->click('#save')
            ->assertSee('Save 1')
            ->assertDispatched('toast', ['message' => 'Saved 1'])
            ->assertDispatched('saved', 1)
            ->click('#send')
            ->assertDispatched('submitted', ['action' => 'send'])
            ->assertNotDispatched('toast');
    }

    public function testAHandlerDispatchesWithTheInjectedDispatcher(): void
    {
        $this->mount(self::NOTIFIER)
            ->click('#greet')
            ->assertDispatched('toast', ['message' => 'Greeted 1'])
            ->assertDispatched('greeted', 'Hello')
            ->click('#quiet')
            ->assertNotDispatched('toast')
            ->assertNotDispatched('greeted');

        $this->visit('/notify')
            ->click('#greet')
            ->assertDispatched('toast', ['message' => 'Greeted 1'])
            ->assertDispatched('greeted', 'Hello')
            ->click('#quiet')
            ->assertNotDispatched('greeted');
    }

    public function testVisitWritesTheUrlPropertiesIntoTheUrl(): void
    {
        $tester = $this->visit('/url?q=php&page=abc&x=1')
            ->assertSee('q=php, page=1')
            ->assertQuery('q', 'php')
            ->assertQuery('page', null)
            ->assertQuery('x', '1');
        self::assertSame('/url?q=php&x=1', $tester->url());

        $tester->click('#next')
            ->click('#tab')
            ->fill('[name=q]', 'a b')
            ->click('#click')
            ->assertSee('q=a b, page=2')
            ->assertQuery('page', '2')
            ->assertQuery('tab', 'new');
        self::assertSame('/url?q=a%20b&x=1&page=2&tab=new', $tester->url());

        $tester->click('#clear')->assertQuery('q', null);
        self::assertSame('/url?x=1&tab=new', $tester->url());
        $this->assertFails(static fn () => $tester->assertQuery('tab', 'all'), 'The "tab" key in the query string of "/url?x=1&tab=new"');
    }

    public function testMountWritesTheUrlPropertiesIntoTheUrl(): void
    {
        $tester = $this->mount(self::CATALOG)->assertQuery('page', null);
        self::assertSame('/', $tester->url());

        $tester->click('#next')->assertQuery('page', '2');
        self::assertSame('/?page=2', $tester->url());
    }

    public function testUploadSendsTheFilesWithTheNextSubmit(): void
    {
        [$a, $b, $c] = self::files(['a.txt' => 'alpha', 'b.txt' => 'beta', 'c.txt' => 'gamma']);
        $open = ['mount' => fn () => $this->mount(self::UPLOADER), 'visit' => fn () => $this->visit('/upload')];

        foreach ($open as $how => $tester) {
            $tester()
                ->upload('input[name=photo]', $a)
                ->upload('input[name="photos[]"]', [$b, $c])
                ->upload('input[name="doc[file]"]', $c)
                ->submit()
                ->assertState('uploaded', ['a.txt 5 alpha', 'b.txt 4 beta', 'c.txt 5 gamma', 'c.txt 5 gamma'], in: 'form')
                ->assertSelectorTextContains('#request', 'Notes a.txt');

            $tester()->submit()->assertState('uploaded', [], in: 'form');
            $tester()->upload('input[name=photo]', $a)->submit()->submit()->assertState('uploaded', ['a.txt 5 alpha'], in: 'form');
            $tester()->upload('input[name=photo]', $a)->upload('input[name=photo]', [])->submit()->assertState('uploaded', [], in: 'form');
            $tester()->upload('input[name=photo]', $a)->click('button[value=move]')->assertSelectorTextContains('#request', 'moved');
            self::assertFileExists($a, $how.': the handler moves a copy of the file');
        }
    }

    public function testFilesOfAnInputWithAnUploadModeGoUpBeforeTheEvent(): void
    {
        [$a, $b, $c] = self::files(['a.mp4' => 'alpha', 'b.pdf' => 'beta', 'c.png' => 'gamma']);
        $open = ['mount' => fn () => $this->mount(self::UPLOAD_FORM), 'visit' => fn () => $this->visit('/upload-form')];

        foreach ($open as $how => $tester) {
            $tester()
                ->upload('input[name=video]', $a)
                ->upload('input[name="docs[]"]', [$b])
                ->upload('input[name=photo]', $c)
                ->submit()
                ->assertState('got', ['post c.png gamma', 'chunked a.mp4 alpha', 'direct b.pdf 4'], in: 'form');

            $tester()->drop('#zone', [$a])->assertState('got', ['chunked a.mp4 alpha'], in: 'form');
        }
    }

    public function testDropAndPasteSendTheirFilesAsAList(): void
    {
        [$a, $b] = self::files(['a.png' => 'alpha', 'b.png' => 'beta']);
        $open = ['mount' => fn () => $this->mount(self::DROP_ZONE), 'visit' => fn () => $this->visit('/upload')];

        foreach ($open as $tester) {
            $tester()->drop('#zone', [$a, $b])->assertState('received', ['drop a.png alpha', 'drop b.png beta'], in: '#zone');
            $tester()->paste('textarea', $b)->assertState('received', ['paste b.png beta'], in: '#zone');
            $tester()->drop('#zone')->assertState('received', [], in: '#zone');
            $tester()->paste('textarea', text: 'https://example.com')->assertState('received', ['paste text https://example.com'], in: '#zone');
        }
    }

    public function testClearFilesEmptiesTheFileInputsOfTheForm(): void
    {
        [$a, $b] = self::files(['a.txt' => 'alpha', 'b.txt' => 'beta']);
        $open = ['mount' => fn () => $this->mount(self::UPLOADER), 'visit' => fn () => $this->visit('/upload')];

        foreach ($open as $tester) {
            $tester()
                ->upload('input[name=photo]', $a)
                ->upload('input[name="photos[]"]', [$b])
                ->click('button[value=store]')
                ->assertState('uploaded', ['a.txt 5 alpha', 'b.txt 4 beta'], in: 'form')
                ->submit()
                ->assertState('uploaded', [], in: 'form');

            // A new pick after the clear goes with the next submit.
            $tester()->upload('input[name=photo]', $a)->click('button[value=store]')->upload('input[name=photo]', $b)->submit()->assertState('uploaded', ['b.txt 4 beta'], in: 'form');

            // A handler that renders the full page too.
            $tester()->upload('input[name=photo]', $a)->click('button[value=refresh]')->assertState('uploaded', ['a.txt 5 alpha'], in: 'form')->submit()->assertState('uploaded', [], in: 'form');
        }
    }

    public function testTheMorphDropsTheFilesOfAnInputThatItReplaces(): void
    {
        [$a, $b] = self::files(['a.txt' => 'alpha', 'b.txt' => 'beta']);
        $open = ['mount' => fn () => $this->mount(self::UPLOADER), 'visit' => fn () => $this->visit('/upload')];

        foreach ($open as $tester) {
            // The avatar input gets a new id: as in the browser, the new element has no files.
            // The photo input keeps its element and its files.
            $tester()
                ->upload('#avatar-0', $a)
                ->upload('input[name=photo]', $b)
                ->click('button[value=version]')
                ->assertState('uploaded', ['b.txt 4 beta', 'a.txt 5 alpha'], in: 'form')
                ->submit()
                ->assertState('uploaded', ['b.txt 4 beta'], in: 'form');
        }
    }

    public function testUploadFailsForAnInputThatTakesNoSuchFiles(): void
    {
        [$a, $b] = self::files(['a.txt' => 'alpha', 'b.txt' => 'beta']);
        $tester = $this->mount(self::UPLOADER);

        $this->assertFails(static fn () => $tester->upload('input[name=title]', $a), 'The element "input[name=title]" is not a file input.');
        $this->assertFails(static fn () => $tester->upload('input[name=photo]', [$a, $b]), 'has no "multiple" attribute');
        $this->assertFails(static fn () => $tester->upload('input[name=off]', $a), 'is disabled');
        $this->assertFails(static fn () => $tester->upload('input[name=photo]', $a.'.missing'), 'does not exist');
    }

    public function testSubmitSendsAPlainGetFormToItsAction(): void
    {
        $results = $this->visit('/plain')->submit('#search button[value=new]', ['q' => 'Marie Curie']);

        // The fields replace the query, the fragment stays, and the submitter and the hidden field go too.
        self::assertSame('/plain/results?q=Marie+Curie&from=plain&sort=new#top', $results->url());
        $results->assertStatus(200)
            ->assertSelectorTextContains('#method', 'GET')
            ->assertSelectorTextContains('#query', 'q=Marie+Curie&from=plain&sort=new');

        // The `formaction` of the submitter wins, and its query goes away.
        $old = $this->visit('/plain')->submit('#search button[value=old]', ['q' => 'Ada']);
        self::assertSame('/plain/results?q=Ada&from=plain&sort=old', $old->url());

        // The events of the next page go to its URL.
        $results->click('#again')->assertStatus(200);
    }

    public function testSubmitSendsAPlainPostFormToItsAction(): void
    {
        $results = $this->visit('/plain')
            ->upload('#save input[name=photo]', __FILE__)
            ->submit('#save', ['user[name]' => 'Ada']);

        self::assertSame('/plain/results', $results->url());
        $results->assertStatus(200)
            ->assertSelectorTextContains('#method', 'POST')
            ->assertSelectorTextContains('#body', '{"user":{"name":"Ada"},"tags":["a","b"],"_token":"secret"}')
            ->assertSelectorTextContains('#files', 'InteractsWithPhemTest.php')
            ->click('#again')
            ->assertStatus(200);

        // A form that is not multipart sends the name of each file, not the file.
        $page = $this->visit('/plain')
            ->upload('#save input[name=photo]', __FILE__)
            ->submit('#save button[formenctype]')
            ->assertSelectorTextContains('#body', '"_token":"secret","photo":"InteractsWithPhemTest.php"');
        self::assertSame('', trim($page->document()->querySelector('#files')->textContent ?? ''));
    }

    public function testClickOnTheSubmitButtonOfAPlainFormSendsIt(): void
    {
        $results = $this->visit('/plain')->fill('#search [name=q]', 'Ada')->click('#search button[value=new]');

        self::assertSame('/plain/results?q=Ada&from=plain&sort=new#top', $results->url());
    }

    public function testClickOnASubmitButtonWithAnOnClickHandlerSendsThePlainFormToo(): void
    {
        // As the browser: the click event goes, and then the form goes to its action.
        $results = $this->visit('/plain')->click('#track button:not([data-phem-prevent])');

        self::assertSame('/plain/results', $results->url());
        $results->assertSelectorTextContains('#body', '"_token":"secret"');

        // `phem:prevent` cancels the click, so the form stays.
        self::assertSame('/plain', $this->visit('/plain')->click('#track button[data-phem-prevent]')->url());

        // Also on the ancestor whose handler gets the click.
        self::assertSame('/plain', $this->visit('/plain')->click('#wrapped button')->url());

        // The form goes as it was at the click: the answer of the click renders it again.
        $this->visit('/plain')
            ->click('#tracked button')
            ->assertSelectorTextContains('#body', '{"_token":"secret","clicks":"0"}');
    }

    public function testClickOnTheSubmitButtonOfAPlainPostFormSendsItWithItsOverrides(): void
    {
        $results = $this->visit('/plain')->click('#save button[formenctype]');

        self::assertSame('/plain/results', $results->url());
        $results->assertSelectorTextContains('#method', 'POST')
            ->assertSelectorTextContains('#body', '"_token":"secret"');

        self::assertSame('/plain/results?q=&from=plain&sort=old', $this->visit('/plain')->click('#search button[value=old]')->url());
    }

    public function testAnImageSubmitterSendsThePointOfTheClick(): void
    {
        $results = $this->visit('/plain')->click('#search input[type=image]');

        self::assertSame('/plain/results?q=&from=plain&go.x=0&go.y=0#top', $results->url());
        $results->assertSelectorTextContains('#query', 'go_x=0&go_y=0');
    }

    public function testATextPlainFormSendsEachFieldOnALine(): void
    {
        $results = $this->visit('/plain')->click('#track button[formenctype]');

        // The body as JSON: the page shows a CR as a line break.
        $results->assertSelectorTextContains('#content', '"_token=secret\\r\\nmode=plain\\r\\n"')
            ->assertSelectorTextContains('#body', '[]');
    }

    public function testARequiredFieldWithNoValueBlocksAPlainForm(): void
    {
        $page = $this->visit('/plain');

        $this->assertFails(static fn () => $page->submit('#signup'), 'The element "#signup" submits a form with no onSubmit handler, but its field "email" is required and has no value: the browser does not send the form.');
        $this->assertFails(static fn () => $page->submit('#signup', ['email' => 'ada@example.com']), 'its field "terms" is required');

        // A hidden input is not checked, and `formnovalidate` sends the form as it is.
        self::assertSame('/plain/results', $page->submit('#signup', ['email' => 'ada@example.com', 'terms' => true])->url());
        self::assertSame('/plain/results', $this->visit('/plain')->click('#signup button[formnovalidate]')->url());
    }

    public function testAPlainFormPostSendsTheServerValuesOfTheBrowser(): void
    {
        $this->visit('/plain', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr'])
            ->submit('#save')
            ->assertSelectorTextContains('#language', 'fr');
    }

    public function testAPlainFormGetsTheStatusOfItsAnswer(): void
    {
        $this->visit('/plain')->submit('#missing')->assertStatus(404);
    }

    public function testClickOnAButtonWithNoHandlerOutsideAFormFails(): void
    {
        $page = $this->visit('/plain');

        $this->assertFails(static fn () => $page->click('#nothing'), 'The element "#nothing" has no onClick handler, and it does not submit a form.');
    }

    public function testAPlainFormPostSendsTheOriginOfThePage(): void
    {
        $this->visit('/plain')->submit('#save')->assertSelectorTextContains('#origin', 'http://localhost same-origin');
        $this->visit('https://app.test:8443/plain')->submit('#save')->assertSelectorTextContains('#origin', 'https://app.test:8443 same-origin');
    }

    public function testAPlainFormKeepsTheCookiesOfTheBrowser(): void
    {
        $page = $this->visit('/plain', cookies: ['theme' => 'dark']);

        self::assertSame('theme=dark', self::sent($page->submit('#search')));
        self::assertSame('theme=dark', self::sent($page->submit('#save')));
    }

    public function testSubmitOfAPlainFormInAMountedComponentFails(): void
    {
        $search = $this->mount('App\Ui\Form\PlainSearch');

        $this->assertFails(static fn () => $search->submit('form'), 'The element "form" submits a form with no onSubmit handler. The browser sends it to its action, but a mounted component has no browser');
        $this->assertFails(static fn () => $search->click('button'), 'The element "button" submits a form with no onSubmit handler.');
    }

    public function testSubmitOfADialogFormFails(): void
    {
        $page = $this->visit('/plain');

        $this->assertFails(static fn () => $page->submit('#close'), 'The element "#close" submits a form with no onSubmit handler. The form has the method "dialog"');
    }

    /** The cookies that the server got for the page (see CookiesPage.phem), as the page shows them. */
    private static function sent(ComponentTester $page): string
    {
        return trim($page->document()->querySelector('#cookies')->textContent ?? '');
    }

    private function assertThrows(\Closure $action, string $message): void
    {
        try {
            $action();
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString($message, $e->getMessage());

            return;
        }

        self::fail(\sprintf('The action does not throw "%s".', $message));
    }

    private function assertFails(\Closure $action, string $message): void
    {
        try {
            $action();
        } catch (AssertionFailedError $e) {
            self::assertStringContainsString($message, $e->getMessage());

            return;
        }

        self::fail(\sprintf('The action does not fail with "%s".', $message));
    }

    /**
     * @param array<string, string> $contents file name => content
     *
     * @return list<string> the paths, in a new directory
     */
    private static function files(array $contents): array
    {
        $dir = sys_get_temp_dir().'/'.uniqid('phem-upload-');
        mkdir($dir);

        $paths = [];
        foreach ($contents as $name => $content) {
            file_put_contents($paths[] = $dir.'/'.$name, $content);
        }

        return $paths;
    }
}
