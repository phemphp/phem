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

use Doctrine\ORM\EntityManagerInterface;
use Phem\Async\SlowHandlerCheck;
use Phem\DependencyInjection\CachePass;
use Phem\DependencyInjection\ComponentPass;
use Phem\DependencyInjection\DirectUploaderPass;
use Phem\DependencyInjection\EntityBroadcastPass;
use Phem\DependencyInjection\ListenerPass;
use Phem\DependencyInjection\LoginCheckPathPass;
use Phem\DependencyInjection\TailwindTheme;
use Phem\DependencyInjection\TestCachePurgerPass;
use Phem\DependencyInjection\TestPublisherPass;
use Phem\DependencyInjection\TestServerErrorsPass;
use Phem\DependencyInjection\TestStreamConnectionPass;
use Phem\Dom\TailwindClassMerger;
use Phem\EventListener\LogoutHistoryListener;
use Phem\EventListener\PageIsGrantedListener;
use Phem\EventListener\PwaPageCacheListener;
use Phem\Handler\HandlerMiddleware;
use Phem\Handler\IsGrantedCheck;
use Phem\Handler\IsGrantedMiddleware;
use Phem\Handler\RateLimitMiddleware;
use Phem\HotReload\HotDocuments;
use Phem\HotReload\HotOpcache;
use Phem\HotReload\HotPage;
use Phem\HotReload\HotRefresh;
use Phem\HotReload\HotReloadUrl;
use Phem\Http\EarlyHints;
use Phem\Image\ImageAssets;
use Phem\Image\TemplateImageUrls;
use Phem\Manifest\Manifest;
use Phem\Path\PathValueConverter;
use Phem\Profiler\PhemDataCollector;
use Phem\Profiler\Profile;
use Phem\Profiler\ProfiledStreamPublisher;
use Phem\Profiler\ProfiledTransactionRunner;
use Phem\Profiler\ProfilerMiddleware;
use Phem\Pwa\OfflineRoutesLoader;
use Phem\Pwa\ServiceWorkerController;
use Phem\Pwa\ServiceWorkerScript;
use Phem\Pwa\WebAppManifest;
use Phem\Pwa\WebAppManifestController;
use Phem\Pwa\WebAppRoutesLoader;
use Phem\Rendering\SkippedRenderCheck;
use Phem\State\StateCache;
use Phem\Stream\HubPublisher;
use Phem\Stream\SapiPublisher;
use Phem\Stream\SubscriberToken;
use Phem\Upload\DirectUploader;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Form\FormTypeExtensionInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use TalesFromADev\TailwindMerge\TailwindMerge;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

/**
 * Integrates `.phem` components in a Symfony application.
 *
 * @phpstan-type CacheConfig array{purger: string|null, tags_header: string, tags_separator: string, souin: array{url: string}}
 * @phpstan-type ClassMergerConfig array{tailwind: array{enabled: bool, prefix: string|null, cache: string|null, css: string|null, theme: array<string, list<string>>}, service: string|null}
 * @phpstan-type ImagesConfig array{url: string|null, urls: string|null, widths: list<int>, quality: int}
 * @phpstan-type MercureConfig array{hub_url: string, subscriber_key: string|null, issuer: string, cookie_name: string, publisher_key: string|null, publish_url: string|null}
 * @phpstan-type PwaConfig array{enabled: bool, name: string|null, short_name: string|null, description: string|null, lang: string|null, start_url: string, scope: string, display: string, theme_color: string|null, background_color: string|null, icons: list<array{src: string, sizes: string, type: string|null, purpose: string|null}>, offline_page: string|null, manifest_path: string, service_worker_path: string, cache: array{pages: bool, max_pages: int, assets: bool, assets_prefix: string, precache: list<string>}}
 * @phpstan-type Config array{build_dir: string, secret: string, state_max_age: int, state_bind_session: bool, state_cache: bool, state_cache_min_size: int, max_event_size: int, max_upload_size: int, upload_chunk_size: int, upload_dir: string, upload_dir_max_size: int, upload_dir_max_files: int, upload_rate_limiter: string|null, suspense_stream: bool, private_pages_no_store: bool, early_hints: bool, hot_reload: bool, slow_handler_threshold: int, images: ImagesConfig, toast: array{flashes: array<string, string>}, cache: CacheConfig, show_exceptions: bool|null, class_merger: ClassMergerConfig, mercure: MercureConfig, pwa: PwaConfig}
 */
final class PhemBundle extends AbstractBundle
{
    protected string $extensionAlias = 'phem';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * @param Config $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('phem.build_dir', $config['build_dir']);
        $container->import('../config/services.php');
        $container->services()->get('phem.error_page_renderer')
            ->arg('$showExceptions', $config['show_exceptions'] ?? param('kernel.debug'));

        $this->loadState($config, $container);
        $this->loadPages($config, $container);
        $this->loadImages($config['images'], $container);
        $this->loadCache($config['cache'], $config['state_max_age'], $container);
        $this->loadClassMerger($config['class_merger'], $container, $builder);
        $this->loadEvents($config, $container);
        $this->loadUploads($config, $container);
        $this->loadSecrets($config['secret'], $container);
        $this->loadMercure($config['mercure'], $config['state_max_age'], $container);

        if ($config['pwa']['enabled']) {
            $this->loadPwa($config['pwa'], $container);
        }

        if ($builder->getParameter('kernel.debug')) {
            $this->loadDebug($config, $container);
        }

        $this->loadDoctrine($container, $builder);

        if (interface_exists(FormTypeExtensionInterface::class)) {
            $container->import('../config/form.php');
        }

        if (class_exists(RateLimit::class) && interface_exists(RateLimiterFactoryInterface::class)) {
            $this->loadRateLimit($container);
        }

        if (class_exists(LogoutEvent::class)) {
            $this->loadLogout($container);
        }

        if (class_exists(IsGranted::class)) {
            $this->loadIsGranted($container);
        }
    }

    /**
     * The signature of the state of a page, and its cache on the server.
     *
     * @param Config $config
     */
    private function loadState(array $config, ContainerConfigurator $container): void
    {
        $container->services()->get('phem.state_codec')
            ->arg('$secret', $config['secret'])
            ->arg('$maxAge', $config['state_max_age'])
            ->arg('$bindSession', $config['state_bind_session']);
        $container->services()->get('phem.state_cache')
            ->arg('$minSize', $config['state_cache_min_size']);

        if (!$config['state_cache']) {
            $container->services()->get('phem.state_cache')->arg('$pool', null);
        }
    }

    /**
     * The response of a page: its stream, its `Cache-Control` and its 103 Early Hints.
     *
     * @param Config $config
     */
    private function loadPages(array $config, ContainerConfigurator $container): void
    {
        if (!$config['suspense_stream']) {
            $container->services()->get('phem.page_renderer')->arg('$stream', null);
            $container->services()->remove('phem.page_stream');
        }

        if (!$config['private_pages_no_store']) {
            $container->services()->remove('phem.listener.private_page_cache');
        }

        if (!$config['early_hints']) {
            $container->services()->remove('phem.listener.early_hints');
            $container->services()->remove('phem.early_hints');
        }
    }

    /**
     * The widths, the quality and the URLs of the `<Image>`.
     *
     * @param ImagesConfig $images
     */
    private function loadImages(array $images, ContainerConfigurator $container): void
    {
        $container->services()->get('phem.image_srcset')
            ->arg('$screens', $images['widths']);
        $container->services()->get('phem.image_tags')
            ->arg('$quality', $images['quality']);

        if (null !== $images['urls']) {
            $container->services()->get('phem.image_tags')->arg('$urls', service($images['urls']));
        } elseif (null !== $images['url']) {
            $container->services()->set('phem.image_urls.template', TemplateImageUrls::class)
                ->args([$images['url']]);
            $container->services()->get('phem.image_tags')
                ->arg('$urls', service('phem.image_urls.template'));
        }
    }

    /**
     * The cached pages: the header of their tags, and the purger.
     *
     * @param CacheConfig $cache
     */
    private function loadCache(array $cache, int $stateMaxAge, ContainerConfigurator $container): void
    {
        $container->parameters()
            ->set('phem.cache.purger', $cache['purger'])
            ->set('phem.cache.tags_header', $cache['tags_header'])
            ->set('phem.cache.tags_separator', $cache['tags_separator']);
        $container->services()->get('phem.listener.cached_page')
            ->arg('$header', $cache['tags_header'])
            ->arg('$separator', $cache['tags_separator'])
            ->arg('$stateMaxAge', $stateMaxAge);

        $souin = class_exists(HttpClient::class);
        if ($souin) {
            $container->services()->get('phem.cache.souin_purger')
                ->arg('$url', $cache['souin']['url']);
        }

        // With no Symfony HttpClient, the Souin purger does not exist (see CachePass).
        if (null !== $cache['purger'] && ($souin || 'phem.cache.souin_purger' !== $cache['purger'])) {
            $container->services()->alias('phem.cache.purger', $cache['purger']);
        }
    }

    /**
     * The service that merges the CSS classes: the one of the application, or TailwindMerge.
     *
     * @param ClassMergerConfig $merger
     */
    private function loadClassMerger(array $merger, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (null !== $merger['service']) {
            $container->services()->alias('phem.class_merger', $merger['service']);
        } elseif ($merger['tailwind']['enabled']) {
            $tailwind = $merger['tailwind'];

            // The theme of the Phem\Ui components, when the app gives no entry CSS.
            $css = TailwindTheme::fromCss($tailwind['css'] ?? \dirname(__DIR__).'/assets/ui/theme.css');
            foreach ($css->files as $file) {
                $builder->addResource(new FileResource($file));
            }

            // The names of the configuration win over the names of the CSS.
            $theme = [...$css->names, ...$tailwind['theme']];

            // A theme turns off the precompiled class map of TailwindMerge: give it only when it
            // has names.
            $container->services()
                ->set('phem.class_merger.tailwind.merge', TailwindMerge::class)
                    ->args([array_filter(['prefix' => $tailwind['prefix'], 'theme' => array_filter($theme)]), null !== $tailwind['cache'] ? service($tailwind['cache']) : null])
                ->set('phem.class_merger.tailwind', TailwindClassMerger::class)
                    ->args([service('phem.class_merger.tailwind.merge')])
                ->alias('phem.class_merger', 'phem.class_merger.tailwind');
        }
    }

    /**
     * The toasts of the flash messages, and the size of an event.
     *
     * @param Config $config
     */
    private function loadEvents(array $config, ContainerConfigurator $container): void
    {
        $container->services()->get('phem.flash_types')
            ->arg('$aliases', $config['toast']['flashes']);
        $container->services()->get('phem.event_body')
            ->arg('$maxSize', $config['max_event_size']);
        $container->services()->get('phem.state_size_limit')
            ->arg('$maxEventSize', $config['max_event_size']);
    }

    /**
     * The size, the chunks and the rate limit of the uploads.
     *
     * @param Config $config
     */
    private function loadUploads(array $config, ContainerConfigurator $container): void
    {
        $container->services()->get('phem.controller.event')
            ->arg('$maxUploadSize', $config['max_upload_size']);
        $container->services()->get('phem.controller.upload')
            ->arg('$maxUploadSize', $config['max_upload_size'])
            ->arg('$limiter', null !== $config['upload_rate_limiter'] ? service('limiter.'.$config['upload_rate_limiter']) : null);
        $container->services()->get('phem.upload_resolver')
            ->arg('$maxUploadSize', $config['max_upload_size']);
        $container->services()->get('phem.upload_mode.chunked')
            ->arg('$chunkSize', $config['upload_chunk_size']);
        $container->services()->get('phem.chunk_store')
            ->arg('$dir', $config['upload_dir'])
            ->arg('$maxSize', $config['upload_dir_max_size'])
            ->arg('$minSize', $config['upload_chunk_size'])
            ->arg('$maxCount', $config['upload_dir_max_files']);
    }

    /**
     * The secret of the services that sign a token or a name. loadState() gives it to the state.
     */
    private function loadSecrets(string $secret, ContainerConfigurator $container): void
    {
        $container->services()->get('phem.upload_token')
            ->arg('$secret', $secret);
        $container->services()->get('phem.topics')
            ->arg('$secret', $secret);
        $container->services()->get('phem.broadcast_keys')
            ->arg('$secret', $secret);
        $container->services()->get('phem.feed_item_token')
            ->arg('$secret', $secret);
    }

    /**
     * The hub of the pushes: the token of a subscriber, and the publisher.
     *
     * @param MercureConfig $mercure
     */
    private function loadMercure(array $mercure, int $stateMaxAge, ContainerConfigurator $container): void
    {
        if (null !== $mercure['subscriber_key']) {
            // A token lives as long as a state: an older page reloads on its next event.
            $container->services()->set('phem.subscriber_token', SubscriberToken::class)
                ->args([$mercure['subscriber_key'], $mercure['issuer'], $stateMaxAge ?: 86400]);
        }

        $container->services()->get('phem.subscription')
            ->arg('$tokens', null !== $mercure['subscriber_key'] ? service('phem.subscriber_token') : null)
            ->arg('$hub', $mercure['hub_url'])
            ->arg('$cookie', $mercure['cookie_name']);
        $container->services()->get('phem.streams')
            ->arg('$private', null !== $mercure['subscriber_key']);

        if (null !== $mercure['publisher_key']) {
            // mercure_publish() in a FrankenPHP request, the HTTP API of the hub in another SAPI.
            $container->services()
                ->set('phem.stream_publisher.hub', HubPublisher::class)
                    ->args([service('http_client'), $mercure['publish_url'], $mercure['publisher_key'], $mercure['issuer'], service('logger')->nullOnInvalid()])
                ->set('phem.stream_publisher', SapiPublisher::class)
                    ->args([service('phem.stream_publisher.frankenphp'), service('phem.stream_publisher.hub')]);
            $container->services()
                ->get('phem.subscription')
                    ->arg('$frankenphpOnly', false);
        }
    }

    /**
     * The checks, the panel of the profiler and the hot reload of the debug mode.
     *
     * @param Config $config
     */
    private function loadDebug(array $config, ContainerConfigurator $container): void
    {
        // Render the full page after each event, and warn when a kept component changed (a
        // render() that is not pure).
        $container->services()->set('phem.skipped_render_check', SkippedRenderCheck::class)
            ->args([service('phem.renderer'), service('logger')->nullOnInvalid()]);
        $container->services()->get('phem.event_renderer')
            ->arg('$check', service('phem.skipped_render_check'));

        if ($config['slow_handler_threshold'] > 0) {
            // Warn when a handler with no #[Async] holds the other events of the page.
            $container->services()->set('phem.slow_handler_check', SlowHandlerCheck::class)
                ->args(['$threshold' => $config['slow_handler_threshold'], '$logger' => service('logger')->nullOnInvalid()])
                ->tag('kernel.reset', ['method' => 'reset'])
                // As the profiler: outside the transaction, inside the rate limit.
                ->tag('phem.handler_middleware', ['priority' => 50]);
            $container->services()->get('phem.event_renderer')
                ->arg('$slow', service('phem.slow_handler_check'));
        }

        // The Phem panel of the Symfony profiler (see PhemDataCollector).
        $container->services()
            ->set('phem.profile', Profile::class)
                ->args([service('debug.stopwatch')->nullOnInvalid()])
                ->tag('kernel.reset', ['method' => 'reset'])
            ->set('phem.handler_middleware.profiler', ProfilerMiddleware::class)
                ->args([service('phem.profile')])
                // Outside the transaction, inside the rate limit.
                ->tag('phem.handler_middleware', ['priority' => 50])
            ->set('phem.data_collector', PhemDataCollector::class)
                ->args(['$profile' => service('phem.profile'), '$state' => service('phem.state_accessor'), '$metadata' => service('phem.metadata')])
                ->tag('data_collector', ['id' => 'phem', 'template' => '@Phem/Collector/phem.html.twig', 'priority' => 260])
            ->get('phem.renderer')
                ->arg('$profiler', service('phem.profile'));
        $container->services()->set('phem.stream_publisher.profiler', ProfiledStreamPublisher::class)
            ->decorate('phem.stream_publisher')
            ->args([service('.inner'), service('phem.profile'), service('phem.topics')]);

        if ($config['hot_reload']) {
            $this->loadHotReload($container);
        }
    }

    /**
     * The services for Doctrine, when the application has the DoctrineBundle.
     */
    private function loadDoctrine(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $bundles = $builder->getParameter('kernel.bundles');
        if (!\is_array($bundles) || !isset($bundles['DoctrineBundle']) || !interface_exists(EntityManagerInterface::class)) {
            return;
        }

        $container->import('../config/doctrine.php');

        if ($builder->getParameter('kernel.debug')) {
            $container->services()->set('phem.transaction_runner.profiler', ProfiledTransactionRunner::class)
                ->decorate('phem.transaction_runner')
                ->args([service('.inner'), service('phem.profile')]);
        }
    }

    /**
     * The #[RateLimit] attribute of Symfony 8.1 on a handler method. Before the transaction, so a
     * limited event does not open one.
     */
    private function loadRateLimit(ContainerConfigurator $container): void
    {
        $container->services()->set('phem.handler_middleware.rate_limit', RateLimitMiddleware::class)
            ->args([tagged_locator('rate_limiter', 'name'), service('controller.expression_language')->nullOnInvalid(), service('request_stack')])
            ->tag('phem.handler_middleware', ['priority' => 100]);
    }

    /**
     * A logout of a firewall clears the history of the browser. Symfony gives the listeners of
     * LogoutEvent to the dispatcher of each firewall.
     */
    private function loadLogout(ContainerConfigurator $container): void
    {
        $container->services()->set('phem.listener.logout_history', LogoutHistoryListener::class)
            ->args([service('phem.browser_history')])
            ->tag('kernel.event_listener', ['event' => LogoutEvent::class, 'method' => 'onLogout']);
    }

    /**
     * The #[IsGranted] attribute of Symfony, on a handler and on a page.
     */
    private function loadIsGranted(ContainerConfigurator $container): void
    {
        // The check of the #[IsGranted] attribute of Symfony, for the handlers and the pages.
        $container->services()->set('phem.is_granted_check', IsGrantedCheck::class)
            ->args([
                service('security.authorization_checker')->nullOnInvalid(),
                service('security.is_granted_attribute_expression_language')->nullOnInvalid(),
            ]);

        // On a handler, before the rate limit: a denied event uses no limit.
        $container->services()->set('phem.handler_middleware.is_granted', IsGrantedMiddleware::class)
            ->args([service('phem.is_granted_check'), service('request_stack')])
            ->tag('phem.handler_middleware', ['priority' => 200]);

        // The #[IsGranted] of a page, for its render and its events, at the priority of the
        // listener of Symfony: before #[RateLimit] and the 103 Early Hints.
        $container->services()->set('phem.listener.page_is_granted', PageIsGrantedListener::class)
            ->args([service('phem.is_granted_check'), service('phem.path_resolver'), service('phem.metadata'), service('phem.header_values')])
            ->tag('kernel.event_listener', ['event' => 'kernel.controller_arguments', 'method' => 'onKernelControllerArguments', 'priority' => 20]);
    }

    /**
     * The web app manifest, the service worker, their routes and the tags of pwa_head().
     *
     * @param PwaConfig $pwa
     */
    private function loadPwa(array $pwa, ContainerConfigurator $container): void
    {
        $manifest = array_intersect_key($pwa, array_flip(['name', 'short_name', 'description', 'lang', 'start_url', 'scope', 'display', 'theme_color', 'background_color', 'icons']));
        $worker = array_intersect_key($pwa, array_flip(['scope', 'offline_page', 'manifest_path', 'service_worker_path', 'cache']));

        $container->services()
            ->set('phem.pwa.manifest', WebAppManifest::class)
                ->args([$manifest, service('asset_mapper')->nullOnInvalid()])
            ->set('phem.pwa.service_worker', ServiceWorkerScript::class)
                ->args([$worker])
            ->set('phem.controller.pwa_manifest', WebAppManifestController::class)
                ->public()
                ->args([service('phem.pwa.manifest')])
            ->set('phem.controller.pwa_service_worker', ServiceWorkerController::class)
                ->public()
                ->args([service('phem.pwa.service_worker')])
            ->set('phem.route_loader.pwa', WebAppRoutesLoader::class)
                ->decorate('routing.loader')
                ->args([service('.inner'), $pwa['manifest_path'], $pwa['service_worker_path']])
            ->get('phem.twig.pwa_head')
                ->args([
                    '$manifest' => service('phem.pwa.manifest'),
                    '$manifestPath' => $pwa['manifest_path'],
                    '$serviceWorkerPath' => $pwa['service_worker_path'],
                    '$scope' => $pwa['scope'],
                ]);

        if ($pwa['cache']['pages']) {
            // Before the session listener of Symfony (-1000), which saves the session.
            $container->services()
                ->set('phem.listener.pwa_page_cache', PwaPageCacheListener::class)
                    ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -999])
                ->set('phem.route_loader.pwa_offline', OfflineRoutesLoader::class)
                    ->decorate('routing.loader')
                    ->args([service('.inner')]);
        }
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // The pools of StateCache and EarlyHints. The application can change its adapter and its lifetime in
        // framework.cache.pools.
        $builder->prependExtensionConfig('framework', [
            'cache' => [
                'pools' => [
                    StateCache::POOL => ['adapter' => 'cache.app', 'default_lifetime' => 3600],
                    // The hints of a route that no request renders any more go away.
                    EarlyHints::POOL => ['adapter' => 'cache.app', 'default_lifetime' => 86400],
                    // The size of an image file changes only with its digest, which is in the key.
                    ImageAssets::POOL => ['adapter' => 'cache.system'],
                ],
            ],
        ]);

        if (interface_exists(AssetMapperInterface::class)) {
            $builder->prependExtensionConfig('framework', [
                'asset_mapper' => [
                    // The theme of the Phem\Ui components: `@phem/ui/theme.css`.
                    'paths' => [\dirname(__DIR__).'/assets/dist' => 'phemjs', \dirname(__DIR__).'/assets/ui' => '@phem/ui'],
                ],
            ]);
        }
    }

    public function build(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(PathValueConverter::class)->addTag('phem.path_converter');
        $container->registerForAutoconfiguration(HandlerMiddleware::class)->addTag('phem.handler_middleware');
        $container->registerForAutoconfiguration(DirectUploader::class)->addTag(DirectUploaderPass::TAG);

        // Before the autoconfiguration passes, so the component services are autoconfigured.
        $container->addCompilerPass(new ComponentPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 200);
        $container->addCompilerPass(new EntityBroadcastPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 199);
        $container->addCompilerPass(new CachePass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 198);
        // Before MessengerPass, which reads the middleware of the buses.
        $container->addCompilerPass(new ListenerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 197);
        $container->addCompilerPass(new TestPublisherPass());
        $container->addCompilerPass(new TestCachePurgerPass());
        $container->addCompilerPass(new TestServerErrorsPass());
        $container->addCompilerPass(new TestStreamConnectionPass());
        $container->addCompilerPass(new DirectUploaderPass());
        $container->addCompilerPass(new LoginCheckPathPass());
    }

    public function boot(): void
    {
        // Function components cannot be autoloaded: load the compiled code once per boot. A stale
        // container (cache:clear just after Flex adds the bundle) has no Phem services.
        $manifest = $this->container?->get('phem.manifest', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        // With the hot reload, the request just after a build gets the new code (see HotOpcache).
        $opcache = $this->container?->get('phem.hot_opcache', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        if ($opcache instanceof HotOpcache) {
            $opcache->refreshBuild();
        }

        if ($manifest instanceof Manifest && $manifest->exists()) {
            $manifest->load();
        }
    }

    /**
     * The hot reload of `phemc watch`, in debug mode (see Phem\HotReload): the pages get the
     * URL of its stream, and an event of a hot refresh renders the full page.
     */
    private function loadHotReload(ContainerConfigurator $container): void
    {
        $container->services()
            ->set('phem.hot_opcache', HotOpcache::class)
                ->public()
                ->args([param('kernel.project_dir'), param('phem.build_dir'), param('kernel.cache_dir').'/phem_hot/opcache.stamp'])
            ->set('phem.hot_reload_url', HotReloadUrl::class)
                ->args([param('phem.build_dir').'/hot.json'])
            ->set('phem.hot_documents', HotDocuments::class)
                ->args([param('kernel.cache_dir').'/phem_hot'])
            ->set('phem.hot_page', HotPage::class)
                ->args([service('phem.hot_reload_url'), service('phem.hot_documents')])
            ->set('phem.hot_refresh', HotRefresh::class)
                ->args([service('phem.hot_opcache'), service('phem.hot_documents')])
            ->get('phem.page_renderer')
                ->arg('$hot', service('phem.hot_page'))
            ->get('phem.controller.event')
                ->arg('$hot', service('phem.hot_refresh'));
    }
}
