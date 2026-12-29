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

namespace Phem\Tests\Fixtures;

use Phem\Test\TestKernel as PhemTestKernel;
use Phem\Tests\Fixtures\Listen\AddToCartHandler;
use Phem\Tests\Fixtures\Listen\Cart;
use Phem\Tests\Fixtures\Listen\CartNote;
use Phem\Tests\Fixtures\Shop\ShopCustomers;
use Symfony\Bundle\FrameworkBundle\Controller\RedirectController;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\Messenger\MessengerBundle;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * A Symfony application for the fixture project in tests/Fixtures/app.
 */
final class TestKernel extends PhemTestKernel
{
    public function registerBundles(): iterable
    {
        $bundles = [...parent::registerBundles()];
        if ('profiler' === $this->environment) {
            $bundles[] = new WebProfilerBundle();
        }

        // The Doctrine services of Phem, with the `doctrine` service of the test (see CachePurgeContainerTest).
        if ('doctrine' === $this->environment) {
            $bundles[] = new DoctrineBundle();
        }

        // A firewall with a logout (see LogoutHistoryTest), a firewall with a form login (see
        // FormLoginTest), and a firewall with a provider of user entities (see DoctrinePropsTest).
        if (\in_array($this->environment, ['security', 'form_login', 'doctrine'], true)) {
            $bundles[] = new SecurityBundle();
        }

        return $bundles;
    }

    public function getProjectDir(): string
    {
        return __DIR__.'/app';
    }

    protected function sourceDir(): string
    {
        return 'src';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $container->extension('framework', [
            // For the #[RateLimit] page of access.phem. The storage is in memory, so each test starts with no hits.
            'rate_limiter' => ['phem_events' => ['policy' => 'fixed_window', 'limit' => 2, 'interval' => '1 minute', 'lock_factory' => null, 'storage_service' => InMemoryStorage::class]],
            // For the live validation of validation.phem. FrameworkBundle does not enable it when symfony/validator is a dev package of the root.
            'validation' => ['enabled' => true],
            // For the live validation of the Symfony form of form.phem, for the same reason.
            'form' => ['enabled' => true],
            'property_access' => ['enabled' => true],
            // For the #[MapForm] handlers of map_form.phem, for the same reason. PropertyInfo gives the
            // types of the properties to the Serializer.
            'serializer' => ['enabled' => true],
            'property_info' => ['enabled' => true],
        ]);
        // TwigBundle does not load the form functions (form_row()) for the same reason.
        $container->import(\dirname((string) (new \ReflectionClass(TwigBundle::class))->getFileName()).'/Resources/config/form.php');

        // The buses of listen.phem: a command bus, an event bus for the domain events, and an
        // async transport that a worker would read. Messenger has its own bundle since Symfony 8.2.
        $messenger = [
            'default_bus' => 'command.bus',
            'buses' => ['command.bus' => [], 'event.bus' => ['default_middleware' => ['enabled' => true, 'allow_no_handlers' => true]]],
            'transports' => ['async' => 'in-memory://'],
            'routing' => [CartNote::class => 'async'],
        ];
        if (class_exists(MessengerBundle::class)) {
            $container->extension('messenger', $messenger);
        } else {
            $container->extension('framework', ['messenger' => $messenger]);
        }

        if ('nostream' === $this->environment) {
            // The browser loads all the <Suspense> boundaries with an event.
            $container->extension('phem', ['suspense_stream' => false]);
        }

        if ('small_events' === $this->environment) {
            // The calls of $reply->then() have a limit (see AsyncTest).
            $container->extension('phem', ['max_event_size' => 4000]);
        }

        if ('images' === $this->environment) {
            // The URLs of a CDN for the srcset of an <Image> (see ImageTest).
            $container->extension('phem', ['images' => ['url' => '/cdn/w={width},q={quality}{src}', 'widths' => [640, 1080, 1920]]]);
        }

        if ('slow_handlers' === $this->environment) {
            // Each handler that sleeps is slow (see SlowHandlerTest).
            $container->extension('phem', ['slow_handler_threshold' => 1]);
        }

        if ('nohot' === $this->environment) {
            // The hot reload is off (see HotReloadTest).
            $container->extension('phem', ['hot_reload' => false]);
        }

        if ('pwa' === $this->environment) {
            // The web app manifest and the service worker (see PwaTest).
            $container->extension('phem', ['pwa' => [
                'name' => 'Fixture Shop',
                'short_name' => 'Shop',
                'theme_color' => '#4f46e5',
                'icons' => [['src' => '/icons/icon-192.png', 'sizes' => '192x192'], ['src' => '/icons/icon.svg']],
                'offline_page' => '/offline',
                'cache' => ['pages' => true, 'precache' => ['/']],
            ]]);
            // The pages of Ui/Pwa use the session.
            $container->extension('framework', ['session' => ['storage_factory_id' => 'session.storage.factory.mock_file']]);
        }

        if ('flash' === $this->environment) {
            // The browser events of a page-load redirect go in the flash bag of the session, and
            // the plain controllers of FlashController add flashes (see FlashTest).
            $container->extension('framework', ['session' => ['storage_factory_id' => 'session.storage.factory.mock_file']]);
            $container->extension('phem', ['toast' => ['flashes' => ['notice' => 'info']]]);
            $container->services()->set(FlashController::class)->autowire()->public()->tag('controller.service_arguments');
        }

        if ('cache' === $this->environment || 'cache_nodebug' === $this->environment) {
            // The pages with #[Cache] with a session, private updates, and the header of Cloudflare (see CachedPageTest).
            $container->extension('phem', [
                'cache' => ['purger' => null, 'tags_header' => 'Cache-Tag'],
                'mercure' => ['subscriber_key' => 'subscriber-key-of-the-tests-32-bytes!'],
            ]);
            $container->extension('framework', ['session' => ['storage_factory_id' => 'session.storage.factory.mock_file']]);
        }

        if ('errors' === $this->environment) {
            // The error pages of the app (errors.phem) in the debug mode, as in the e2e tests of an
            // app. `error:dump` renders them at the host of the router.
            $container->extension('phem', ['show_exceptions' => false]);
            $container->extension('framework', [
                'router' => ['default_uri' => 'https://shop.example'],
                'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            ]);
        }

        if ('security' === $this->environment) {
            // The logout of the firewall clears the history of the browser, also with the cookies of
            // the site (see LogoutHistoryTest). The users log in with HTTP Basic, and ScientistVoter
            // gives them their own scientist (see PageIsGrantedTest).
            $container->extension('framework', ['session' => ['storage_factory_id' => 'session.storage.factory.mock_file']]);
            $container->extension('security', [
                'password_hashers' => [InMemoryUser::class => 'plaintext'],
                // The `admin` firewall has its own provider: a mounted component loads its user
                // again with the provider of its firewall only (see SignInTest).
                'providers' => [
                    'users' => ['memory' => ['users' => [
                        'Ada' => ['password' => 'ada'],
                        'Marie' => ['password' => 'marie'],
                    ]]],
                    'admins' => ['memory' => ['users' => ['Root' => ['password' => 'root']]]],
                ],
                'firewalls' => [
                    'admin' => ['pattern' => '^/admin', 'lazy' => true, 'provider' => 'admins', 'http_basic' => null],
                    'main' => [
                        'lazy' => true,
                        'provider' => 'users',
                        'http_basic' => null,
                        'logout' => ['path' => '/logout', 'target' => '/flash/shop', 'clear_site_data' => ['cookies']],
                    ],
                ],
            ]);
            $container->services()->set(ScientistVoter::class)->tag('security.voter');
        }

        if ('doctrine' === $this->environment) {
            // The users are ShopCustomer entities of the entity manager of the test.
            $container->services()->set(ShopCustomers::class)->autowire();
            $container->extension('security', [
                'providers' => ['customers' => ['id' => ShopCustomers::class]],
                'firewalls' => ['main' => ['lazy' => true, 'provider' => 'customers']],
            ]);
        }

        if ('form_login' === $this->environment) {
            // The login page of Ui/Login: the firewall checks the password at `login_check`, and
            // the page is UI only (see FormLoginTest).
            $container->extension('framework', [
                'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
                'csrf_protection' => true,
            ]);
            $container->extension('security', [
                'password_hashers' => [InMemoryUser::class => 'plaintext'],
                'providers' => ['users' => ['memory' => ['users' => ['ada' => ['password' => 'ada', 'roles' => ['ROLE_USER']]]]]],
                'firewalls' => ['main' => [
                    'lazy' => true,
                    'provider' => 'users',
                    'form_login' => [
                        // The route alias of the page class.
                        'login_path' => 'App\\Ui\\Login\\LoginPage',
                        'check_path' => 'login_check',
                        'enable_csrf' => true,
                        'default_target_path' => '/login/account',
                    ],
                ]],
                'access_control' => [['path' => '^/login/account', 'roles' => 'ROLE_USER']],
            ]);
        }

        if ('profiler' === $this->environment) {
            $container->extension('framework', ['profiler' => ['enabled' => true, 'collect' => true]]);
            $container->extension('web_profiler', ['toolbar' => false]);
        }

        $container->services()
            ->set(InMemoryStorage::class)
            // The direct uploads of UploadsPage: Phem finds the service by its interface.
            ->set(FakeDirectUploader::class)->autoconfigure()
            // FrameworkBundle removes this service when symfony/expression-language is a dev package of the root.
            // The Expression key of a #[RateLimit] in access.phem needs it.
            ->set('controller.expression_language', ExpressionLanguage::class)
            ->set(Limits::class)->autowire()
            ->set(Greeter::class)->autowire()
            ->set(Guestbook::class)
            ->set(CookieSetter::class)
                ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse'])
            ->set(AccessListener::class)
                ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 8])
                ->tag('kernel.event_listener', ['event' => 'kernel.controller_arguments', 'method' => 'onKernelControllerArguments'])
            ->set(ScientistFinder::class)
            ->set(Chat::class)
            // The cart of listen.phem, and the handler of its command bus.
            ->set(Cart::class)
            ->set(AddToCartHandler::class)->autowire()->autoconfigure()
            ->set(FixtureFinder::class)->autowire()
            ->set('logger', RecordingLogger::class)
                ->public();

        // The #[Path] entity props of the fixture pages get their entities from ScientistFinder,
        // and the feeds of chat.phem get their messages from Chat. The `doctrine` environment
        // keeps the Doctrine services of Phem (see DoctrinePropsTest).
        if ('doctrine' !== $this->environment) {
            $container->services()
                ->alias('phem.entity_finder', FixtureFinder::class)
                ->alias('phem.object_identifier', Chat::class);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        if ('profiler' === $this->environment) {
            $routes->import('@WebProfilerBundle/Resources/config/routing/profiler.php')->prefix('/_profiler');
        }

        parent::configureRoutes($routes);

        // The logout path of the firewall: the firewall answers it before the controller.
        if ('security' === $this->environment) {
            $routes->add('logout', '/logout')->controller(RedirectController::class)->defaults(['path' => '/', 'permanent' => false]);
        }

        // The plain Symfony controllers of an app that moves to Phem (see FlashTest).
        if ('flash' === $this->environment) {
            $routes->add('flash_save', '/flash/save')->controller([FlashController::class, 'save']);
            $routes->add('flash_legacy', '/flash/legacy')->controller([FlashController::class, 'legacy']);
            $routes->add('flash_all', '/flash/all')->controller([FlashController::class, 'all']);
        }

        // The check path of the form login: the firewall answers it before a controller.
        if ('form_login' === $this->environment) {
            $routes->add('login_check', '/login_check');
        }

        // The preview of the error pages of Symfony: /_error/{code}.
        $routes->import('@FrameworkBundle/Resources/config/routing/errors.php')->prefix('/_error');

        // The pages of the fixture package (app/vendor/acme/ui).
        $routes->import('acme/ui', 'phem')->prefix('/ui');

        // Pages in the routes of the application, as controllers: a second URL of a page, and
        // a page with no path in its #[Page] (see Phem\Routing\PageRoutes).
        $routes->add('pages_again', '/again/{page}')->controller('App\\Ui\\Path\\PagedListPage')->defaults(['page' => 2]);
        $routes->add('routed_in_config', '/routed-in-config/{id:scientist}')->controller('App\\Ui\\Path\\RoutedInConfigPage');
    }
}
