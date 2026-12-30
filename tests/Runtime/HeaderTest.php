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

use Phem\Binding\PropError;
use Phem\Http\HeaderValues;
use Phem\Metadata\ComponentMetadata;
use Phem\Tests\Fixtures\HeaderPages\AlsoAPath;
use Phem\Tests\Fixtures\HeaderPages\Defaults;
use Phem\Tests\Fixtures\HeaderPages\IntType;
use Phem\Tests\Fixtures\HeaderPages\NoDefault;
use Phem\Tests\Fixtures\HeaderPages\NoDefaultBool;
use Phem\Tests\Fixtures\HeaderPages\NullableBool;
use Phem\Tests\Fixtures\HeaderPages\OnAComponent;
use Phem\Tests\Fixtures\HeaderPages\OnAState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require_once \dirname(__DIR__).'/Fixtures/HeaderPages.php';

/**
 * The #[Header] properties of tests/Fixtures/app/src/Ui/Header/HeaderPage.phem: they get the
 * headers of the request (see Phem\Attribute\Header).
 */
final class HeaderTest extends TestCase
{
    use FixtureApp;

    public function testARequestWithNoHeaderGivesTheDefaultValues(): void
    {
        $html = $this->html($this->visit('/header'));

        self::assertStringContainsString('<p id="modal">page</p>', $html);
        self::assertStringContainsString('<p id="country">none</p>', $html, 'null for a ?string property');
        self::assertStringContainsString('<p id="save-data">off</p>', $html, 'the default value of a string property');
    }

    public function testThePropertiesGetTheHeadersOfTheRequest(): void
    {
        $html = $this->html($this->visit('/header', ['HTTP_X_PHEM_MODAL' => '1', 'HTTP_CF_IPCOUNTRY' => 'ES', 'HTTP_SAVE_DATA' => 'on']));

        self::assertStringContainsString('<p id="modal">modal</p>', $html, 'true when the request has the header');
        self::assertStringContainsString('<p id="country">ES</p>', $html);
        self::assertStringContainsString('<p id="save-data">on</p>', $html);
    }

    public function testTheResponseVariesOnTheHeaders(): void
    {
        self::assertSame(['X-Phem-Modal', 'CF-IPCountry', 'Save-Data'], $this->visit('/header')->getVary());
    }

    public function testEachEventReadsTheHeadersAgain(): void
    {
        $html = $this->html($this->visit('/header', ['HTTP_X_PHEM_MODAL' => '1', 'HTTP_CF_IPCOUNTRY' => 'ES']));
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/<button id="increment" data-phem-on-click="([^"]+)"/', $html, $increment));
        $payload = ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $increment[1], 'event' => ['type' => 'click']];

        $streams = $this->streams($this->event('/header', $payload, ['HTTP_X_PHEM_MODAL' => '1', 'HTTP_CF_IPCOUNTRY' => 'ES']));
        self::assertStringContainsString('<p id="modal">modal</p>', $streams, 'the event of a modal has the header');
        self::assertStringContainsString('<p id="country">ES</p>', $streams);
        self::assertStringContainsString('>1</button>', $streams);

        $streams = $this->streams($this->event('/header', $payload, ['HTTP_CF_IPCOUNTRY' => 'FR']));
        self::assertStringContainsString('<p id="modal">page</p>', $streams, 'not the value of the first render');
        self::assertStringContainsString('<p id="country">FR</p>', $streams);
    }

    public function testTheResolverGivesTheValuesOfAPage(): void
    {
        $headers = new HeaderValues();
        $page = 'App\\Ui\\Header\\HeaderPage';
        $this->fixtureKernel();

        self::assertSame(['modal' => false, 'country' => null, 'saveData' => 'off'], $headers->resolve($page, Request::create('/header')));
        self::assertSame(['modal' => true, 'country' => 'ES', 'saveData' => 'off'], $headers->resolve($page, Request::create('/header', server: ['HTTP_X_PHEM_MODAL' => '', 'HTTP_CF_IPCOUNTRY' => 'ES'])), 'an empty header is there');
        self::assertSame([], $headers->resolve(OnAComponent::class.'Missing', Request::create('/')), 'no class');
    }

    public function testAMissingHeaderGivesTheDefaultValue(): void
    {
        $request = Request::create('/header/defaults');
        $request->headers->remove('Accept-Language');

        self::assertSame(['country' => 'US', 'language' => null, 'locale' => 'en'], (new HeaderValues())->resolve(Defaults::class, $request), 'also a ?string with a default');
    }

    public function testVaryHasEachHeaderOnce(): void
    {
        $response = new Response();
        (new HeaderValues())->vary(Defaults::class, $response);

        self::assertSame(['CF-IPCountry', 'Accept-Language'], $response->getVary(), 'the names are case-insensitive');
    }

    /**
     * @param class-string             $class
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('wrongProperties')]
    public function testAWrongPropertyIsAnError(string $class, string $exception, string $message): void
    {
        $this->expectException($exception);
        $this->expectExceptionMessage($message);

        // The props of a component, which no request reads.
        (new ComponentMetadata())->props($class);
    }

    /**
     * @return iterable<string, array{class-string, class-string<\Throwable>, string}>
     */
    public static function wrongProperties(): iterable
    {
        yield 'a component' => [OnAComponent::class, \LogicException::class, 'The #[Header] property "language" of <OnAComponent> must be on a #[Page]: a component gets the value as a prop.'];
        yield 'an int' => [IntType::class, \LogicException::class, 'The #[Header] property "length" of <IntType> must be a bool, a string or a ?string.'];
        yield 'a ?bool' => [NullableBool::class, \LogicException::class, 'The #[Header] property "modal" of <NullableBool> must be a bool, a string or a ?string.'];
        yield 'no default' => [NoDefault::class, \LogicException::class, 'The #[Header] property "language" of <NoDefault> needs a default value for a request with no "Accept-Language" header.'];
        yield 'a bool with no default' => [NoDefaultBool::class, \LogicException::class, 'The #[Header] property "modal" of <NoDefaultBool> needs a default value for a request with no "X-Phem-Modal" header.'];
        yield 'also a #[Path]' => [AlsoAPath::class, \LogicException::class, 'The #[Header] property "country" of <AlsoAPath> cannot also be a #[Path]: it gets either a route value or a header.'];
        yield 'a state' => [OnAState::class, PropError::class, 'The #[Header] property "modal" of <OnAState> must be a prop: public, not static, not promoted, and not #[State].'];
    }

    /**
     * @param array<string, string> $server
     */
    private function visit(string $uri, array $server = []): Response
    {
        return $this->request('GET', $uri, null, $server);
    }

    private function html(Response $response): string
    {
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return (string) $response->getContent();
    }

    private function streams(Response $response): string
    {
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR)['streams'];
    }
}
