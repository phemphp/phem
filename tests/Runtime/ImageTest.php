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

use Phem\Http\EarlyHints;
use Phem\Image\ImageTags;
use Phem\Image\TemplateImageUrls;
use Phem\PhemBundle;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;

/**
 * The `<Image>` tags of a page (app/src/Ui/Image/ImagePage.phem, see Phem\Image\ImageTags).
 */
final class ImageTest extends TestCase
{
    use FixtureApp;

    #[Before]
    public function trustTheHost(): void
    {
        Request::setTrustedHosts(['^localhost$']);
    }

    #[After]
    public function forgetTheTrustedHosts(): void
    {
        Request::setTrustedHosts([]);
    }

    public function testAnImageHasItsSizeAndLoadsLazily(): void
    {
        $html = (string) $this->request('GET', '/image')->getContent();

        self::assertStringContainsString('<img src="/images/hero.jpg" alt="Our team at the summit" width="1600" height="900" loading="eager" fetchpriority="high" decoding="async">', $html, 'the LCP image loads first');
        self::assertStringContainsString('<img src="/images/team.jpg" alt="The team" width="400" height="300" loading="eager" decoding="async" class="rounded" id="team">', $html, 'the attributes of the markup replace the ones of Phem');
        self::assertStringContainsString('<img src="https://example.com/avatar.jpg" alt="" width="48" height="48" loading="lazy" decoding="async">', $html, 'no srcset without phem.images.url');
        self::assertStringNotContainsString('srcset', $html);
    }

    public function testThePriorityImageIsPreloadedAndInTheEarlyHints(): void
    {
        $response = $this->request('GET', '/image');
        $html = (string) $response->getContent();

        self::assertSame(1, preg_match('#<head>(.*?)</head>#s', $html, $head));
        self::assertStringContainsString('<link rel="preload" as="image" href="/images/hero.jpg" fetchpriority="high" data-phem-head="">', $head[1], 'the preload is in the <head> of the document');
        self::assertStringContainsString('<template data-phem-head="8"><link rel="preload" as="image" href="/images/hero.jpg" fetchpriority="high"></template><img src="/images/hero.jpg"', $html, 'the template of the preload stays next to the image');

        $header = '</images/hero.jpg>; rel="preload"; as="image"; fetchpriority="high"';
        self::assertSame($header, $response->headers->get('Link'));
        self::assertSame($header, $this->service('phem.early_hints', EarlyHints::class)->find('app_ui_image_imagepage'), 'the next request sends it in a 103');
    }

    public function testTheComponentIdGoesOnTheImage(): void
    {
        $html = (string) $this->request('GET', '/image')->getContent();

        self::assertSame(1, preg_match('#<img src="/images/avatar.png" alt="Me" width="32" height="32" loading="lazy" decoding="async" data-phem-c="[^"]+">#', $html), 'a component whose root is an <Image> has no <phem-c> wrapper');
    }

    public function testAnEventChangesTheImage(): void
    {
        $html = (string) $this->request('GET', '/image')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/id="next" type="button" data-phem-on-click="([^"]+)"/', $html, $h));

        $response = $this->event('/image', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => html_entity_decode($h[1])]);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<img src=\"/images/office.jpg\" alt=\"The team\" width=\"400\" height=\"300\" loading=\"eager\" decoding=\"async\" class=\"rounded\" id=\"team\">', (string) $response->getContent());
    }

    public function testAUrlTemplateGivesTheSrcset(): void
    {
        $this->kernel = new TestKernel('images', true);
        $this->kernel->boot();

        $html = (string) $this->request('GET', '/image')->getContent();

        $srcset = '/cdn/w=640,q=75/images/hero.jpg 640w, /cdn/w=1080,q=75/images/hero.jpg 1080w, /cdn/w=1600,q=75/images/hero.jpg 1600w, /cdn/w=1920,q=75/images/hero.jpg 1920w, /cdn/w=3200,q=75/images/hero.jpg 3200w';
        $sizes = '(min-width: 1600px) 1600px, 100vw';
        self::assertStringContainsString('<img src="/cdn/w=1600,q=75/images/hero.jpg" srcset="'.$srcset.'" sizes="'.$sizes.'" alt="Our team at the summit" width="1600" height="900" loading="eager" fetchpriority="high" decoding="async">', $html);
        self::assertStringContainsString('<link rel="preload" as="image" href="/cdn/w=1600,q=75/images/hero.jpg" imagesrcset="'.$srcset.'" imagesizes="'.$sizes.'" fetchpriority="high" data-phem-head="">', $html, 'the preload has the same candidates');
        self::assertStringContainsString('<img src="https://example.com/avatar.jpg" alt="" width="48" height="48" loading="lazy" decoding="async">', $html, 'the template resizes only the images of the app');
    }

    public function testTheConfigSetsTheUrlsOfTheImages(): void
    {
        $tags = self::load([])->getDefinition('phem.image_tags');
        self::assertNull($tags->getArgument('$urls'), 'no URLs by default');
        self::assertSame(ImageTags::QUALITY, $tags->getArgument('$quality'));

        $container = self::load(['images' => ['url' => '/cdn/{width}{src}', 'quality' => 60]]);
        self::assertSame(TemplateImageUrls::class, $container->getDefinition('phem.image_urls.template')->getClass());
        self::assertEquals(new Reference('phem.image_urls.template'), $container->getDefinition('phem.image_tags')->getArgument('$urls'));
        self::assertSame(60, $container->getDefinition('phem.image_tags')->getArgument('$quality'));

        $container = self::load(['images' => ['urls' => 'app.image_urls', 'widths' => [800, 400]]]);
        self::assertEquals(new Reference('app.image_urls'), $container->getDefinition('phem.image_tags')->getArgument('$urls'));
        self::assertSame([800, 400], $container->getDefinition('phem.image_srcset')->getArgument('$screens'));
    }

    public function testTheConfigRefusesTwoSourcesOfUrls(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Set phem.images.url or phem.images.urls, not both.');

        self::load(['images' => ['url' => '/cdn/{width}{src}', 'urls' => 'app.image_urls']]);
    }

    public function testTheConfigRefusesATemplateWithNoWidth(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('needs "{src}" and "{width}"');

        self::load(['images' => ['url' => '/cdn{src}']]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', []);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $extension = new PhemBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
