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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Phem\Announcements;
use Phem\Argument\CallableArguments;
use Phem\Argument\CallValueResolver;
use Phem\Argument\HeardEventValueResolver;
use Phem\Argument\MappedArgumentValueResolver;
use Phem\Argument\PathValueResolver;
use Phem\Argument\RequestAttributeValueResolver;
use Phem\Argument\ServiceValueResolver;
use Phem\Binding\PropBinder;
use Phem\BrowserEventDispatcher;
use Phem\BrowserHistory;
use Phem\Cache\PageCacheTags;
use Phem\Cache\SouinCachePurger;
use Phem\Command\RenderCommand;
use Phem\Command\WarmupCommand;
use Phem\Controller\EventController;
use Phem\Controller\PageController;
use Phem\DependencyInjection\ListenerPass;
use Phem\Detail\DetailMapper;
use Phem\Dom\ClassAttribute;
use Phem\Dom\ClassMerger;
use Phem\Dom\UniqueClassMerger;
use Phem\Event;
use Phem\EventListener\CachedPageListener;
use Phem\EventListener\ClearHistoryListener;
use Phem\EventListener\EarlyHintsListener;
use Phem\EventListener\FlashMarkListener;
use Phem\EventListener\PageAttributesListener;
use Phem\EventListener\PreloadListener;
use Phem\EventListener\PrivatePageCacheListener;
use Phem\EventListener\SourceMapListener;
use Phem\EventListener\StreamedResponseListener;
use Phem\EventListener\StreamListener;
use Phem\Form\FormMapper;
use Phem\Form\UploadedFileMapper;
use Phem\Handler\BroadcastMiddleware;
use Phem\Handler\HandlerFingerprint;
use Phem\Handler\HandlerInvoker;
use Phem\Handler\MappedArgumentsMiddleware;
use Phem\Handler\PayloadAttributeMiddleware;
use Phem\Handler\RedirectMiddleware;
use Phem\Handler\StreamsMiddleware;
use Phem\Handler\TransactionalMiddleware;
use Phem\Handler\ValidationMiddleware;
use Phem\Http\AnswerEvents;
use Phem\Http\EarlyHints;
use Phem\Http\ErrorPageRenderer;
use Phem\Http\ErrorPages;
use Phem\Http\ErrorPagesWarmer;
use Phem\Http\EventAnswer;
use Phem\Http\EventBody;
use Phem\Http\EventOpener;
use Phem\Http\EventReader;
use Phem\Http\EventStream;
use Phem\Http\FeedStreams;
use Phem\Http\FlashedEvents;
use Phem\Http\FlashTypes;
use Phem\Http\HeaderValues;
use Phem\Http\LateRequestScope;
use Phem\Http\PageRenderer;
use Phem\Http\PageStream;
use Phem\Http\RedirectAnswer;
use Phem\Http\SapiStreamConnection;
use Phem\Http\StatelessAuthentication;
use Phem\Http\StatelessPageRenderer;
use Phem\Http\TurboStreams;
use Phem\Image\ImageAssets;
use Phem\Image\ImageTags;
use Phem\Image\Srcset;
use Phem\Listener\HeardEvents;
use Phem\Listener\HeardEventsMiddleware;
use Phem\Listener\HeardMessagesMiddleware;
use Phem\Listener\HearingEventDispatcher;
use Phem\Listener\ListenerMetadata;
use Phem\Listener\ListenerRounds;
use Phem\Manifest\Manifest;
use Phem\Manifest\PreloadWarmer;
use Phem\Manifest\SourceMap;
use Phem\Metadata\BroadcastMetadata;
use Phem\Metadata\CacheMetadata;
use Phem\Metadata\ComponentMetadata;
use Phem\Metadata\ContextMetadata;
use Phem\Metadata\PageMetadata;
use Phem\Metadata\PropMetadata;
use Phem\Metadata\StateMetadata;
use Phem\Path\EntityPathConverter;
use Phem\Path\PathResolver;
use Phem\Path\ScalarPathConverter;
use Phem\Pwa\PwaHead;
use Phem\Rendering\ClassComponentRenderer;
use Phem\Rendering\ContainerComponentFactory;
use Phem\Rendering\ContextResolver;
use Phem\Rendering\ErrorBoundaryRenderer;
use Phem\Rendering\EventRenderer;
use Phem\Rendering\FeedBinder;
use Phem\Rendering\FeedIdentity;
use Phem\Rendering\FeedItemToken;
use Phem\Rendering\FieldErrors;
use Phem\Rendering\FunctionComponentRenderer;
use Phem\Rendering\FunctionPageRenderer;
use Phem\Rendering\InputsComparator;
use Phem\Rendering\MarkupResolver;
use Phem\Rendering\PersistentLayout;
use Phem\Rendering\Renderer;
use Phem\Rendering\RootElement;
use Phem\Rendering\SuspenseRenderer;
use Phem\Rendering\SuspenseStream;
use Phem\Rendering\TemplateComponentRenderer;
use Phem\Reply;
use Phem\Routing\ControllersLoader;
use Phem\Routing\LoginCheckPaths;
use Phem\Routing\PageLoader;
use Phem\Routing\PageMatcher;
use Phem\Routing\PageRoutes;
use Phem\Routing\PageRoutesLoader;
use Phem\Routing\PageRouteValues;
use Phem\Routing\PageUrlGenerator;
use Phem\Routing\PageUrlKeys;
use Phem\Routing\PageUrlValues;
use Phem\State\BoundValues;
use Phem\State\PersistedState;
use Phem\State\StateAccessor;
use Phem\State\StateCache;
use Phem\State\StateCodec;
use Phem\State\StateCopies;
use Phem\State\StateObjects;
use Phem\State\StateSizeLimit;
use Phem\State\StateValidator;
use Phem\State\Type\BackedEnumType;
use Phem\State\Type\ObjectType;
use Phem\State\Type\StateValueType;
use Phem\State\UrlQuery;
use Phem\Stream\BroadcastKeys;
use Phem\Stream\FrankenPhpPublisher;
use Phem\Stream\PathTopicValues;
use Phem\Stream\SenderRefreshes;
use Phem\Stream\SenderToken;
use Phem\Stream\Streams;
use Phem\Stream\Subscription;
use Phem\Stream\Topics;
use Phem\Toasts;
use Phem\Twig\CacheKeyLoader;
use Phem\Twig\EnvironmentConfigurator;
use Phem\Twig\ImageRuntime;
use Phem\Twig\PhemExtension;
use Phem\Twig\PhemRuntime;
use Phem\Twig\TemplateLoader;
use Phem\Twig\TemplateWarmer;
use Phem\Upload\ChunkedUploadMode;
use Phem\Upload\ChunkStore;
use Phem\Upload\DirectUploadMode;
use Phem\Upload\UploadController;
use Phem\Upload\UploadResolver;
use Phem\Upload\UploadToken;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;

// A service has named arguments when PhemBundle or a compiler pass changes one of them: they find it
// by its name, and a wrong name fails.
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    /*
     * Build: the manifest of the compiled .phem files
     */

    $services->set('phem.manifest', Manifest::class)
        ->public()
        ->args([param('phem.build_dir')]);
    $services->alias(Manifest::class, 'phem.manifest');

    $services->set('phem.source_map', SourceMap::class)
        ->args([service('phem.manifest'), param('kernel.project_dir')]);

    $services->set('phem.preload_warmer', PreloadWarmer::class)
        ->args([service('phem.manifest')])
        ->tag('kernel.cache_warmer');

    /*
     * Props and state
     */

    $services->set('phem.component_metadata', ComponentMetadata::class);

    $services->set('phem.prop_metadata', PropMetadata::class);

    $services->set('phem.state_metadata', StateMetadata::class);

    $services->set('phem.page_metadata', PageMetadata::class)
        ->args([service('phem.prop_metadata')]);

    $services->set('phem.broadcast_metadata', BroadcastMetadata::class)
        ->args([service('phem.component_metadata')]);

    $services->set('phem.cache_metadata', CacheMetadata::class)
        ->args([service('phem.component_metadata')]);

    $services->set('phem.prop_binder', PropBinder::class)
        ->args([service('phem.prop_metadata')]);

    $services->set('phem.context_metadata', ContextMetadata::class);

    $services->set('phem.context_resolver', ContextResolver::class)
        ->args([service('phem.context_metadata')]);

    $services->set('phem.state_objects', StateObjects::class)
        ->args([
            service('serializer')->nullOnInvalid(),
            service('phem.object_identifier')->nullOnInvalid(),
        ]);

    // The types of the #[State] properties: the first that supports a type keeps its values.
    $services->set('phem.state_type.state_value', StateValueType::class)
        ->tag('phem.state_type', ['priority' => 20]);

    $services->set('phem.state_type.backed_enum', BackedEnumType::class)
        ->tag('phem.state_type', ['priority' => 10]);

    $services->set('phem.state_type.object', ObjectType::class)
        ->args([service('phem.state_objects')])
        ->tag('phem.state_type', ['priority' => -100]);

    $services->set('phem.state_accessor', StateAccessor::class)
        ->args([service('phem.state_metadata'), tagged_iterator('phem.state_type'), service('phem.listener_metadata')]);

    $services->set('phem.bound_values', BoundValues::class)
        ->args([service('phem.state_metadata'), service('phem.state_objects')]);

    $services->set('phem.url_query', UrlQuery::class)
        ->args([service('phem.state_metadata')]);

    $services->set('phem.state_codec', StateCodec::class)
        ->args([
            '$secret' => abstract_arg('secret, set by PhemBundle'),
            '$maxAge' => 86400,
            '$bindSession' => false,
            '$clock' => null,
            '$metadata' => service('phem.cache_metadata'),
        ]);
    $services->alias(StateCodec::class, 'phem.state_codec');

    $services->set('phem.state_validator', StateValidator::class)
        ->args([
            service('validator')->nullOnInvalid(),
            service('phem.state_metadata'),
            service('phem.state_accessor'),
        ]);

    $services->set('phem.state_copies', StateCopies::class)
        ->args([service('phem.state_metadata'), service('phem.state_objects')]);

    $services->set('phem.state_cache', StateCache::class)
        ->args(['$pool' => service(StateCache::POOL), '$minSize' => 4096]);

    $services->set('phem.state_size_limit', StateSizeLimit::class)
        ->args(['$maxEventSize' => 1048576, '$debug' => param('kernel.debug'), '$logger' => service('logger')->nullOnInvalid()]);

    /*
     * Path values: the converters of the #[Path] props
     */

    $services->set('phem.path_resolver', PathResolver::class)
        ->args([service('phem.page_metadata'), tagged_iterator('phem.path_converter')]);

    $services->set('phem.path_converter.scalar', ScalarPathConverter::class)
        ->tag('phem.path_converter', ['priority' => -100]);

    $services->set('phem.path_converter.entity', EntityPathConverter::class)
        ->args([service('phem.entity_finder')->nullOnInvalid()])
        ->tag('phem.path_converter', ['priority' => -100]);

    /*
     * Arguments: the function pages, the event handlers and the mount() of the class components
     * get them as a Symfony controller
     */

    $services->set('phem.callable_arguments', CallableArguments::class)
        ->args([service('argument_resolver')]);

    // Before all the other resolvers: the arguments of a handler call in the markup.
    $services->set('phem.argument_resolver.call', CallValueResolver::class)
        ->tag('controller.argument_value_resolver', ['priority' => 200, 'name' => CallValueResolver::class]);

    $services->set('phem.argument_resolver.event', RequestAttributeValueResolver::class)
        ->args([Event::class, CallableArguments::EVENT])
        ->tag('controller.argument_value_resolver', ['priority' => 150, 'name' => 'phem.argument_resolver.event']);

    $services->set('phem.argument_resolver.reply', RequestAttributeValueResolver::class)
        ->args([Reply::class, CallableArguments::REPLY])
        ->tag('controller.argument_value_resolver', ['priority' => 150, 'name' => 'phem.argument_resolver.reply']);

    // The event of a listener (see Phem\Attribute\On), by its type.
    $services->set('phem.argument_resolver.heard_event', HeardEventValueResolver::class)
        ->tag('controller.argument_value_resolver', ['priority' => 150, 'name' => HeardEventValueResolver::class]);

    // The values of the mapped parameters that the mapped_arguments middleware mapped and validated.
    $services->set('phem.argument_resolver.mapped', MappedArgumentValueResolver::class)
        ->args([tagged_iterator('phem.argument_mapper')])
        ->tag('controller.argument_value_resolver', ['priority' => 150, 'name' => MappedArgumentValueResolver::class]);

    $services->set('phem.form_mapper', FormMapper::class)
        ->args([service('serializer')->nullOnInvalid(), service('validator')->nullOnInvalid()])
        ->tag('phem.argument_mapper');

    $services->set('phem.uploaded_file_mapper', UploadedFileMapper::class)
        ->args([service('validator')->nullOnInvalid()])
        ->tag('phem.argument_mapper');

    $services->set('phem.detail_mapper', DetailMapper::class)
        ->args([service('serializer')->nullOnInvalid(), service('validator')->nullOnInvalid()])
        ->tag('phem.argument_mapper');

    // Before the EntityValueResolver of Doctrine (110): the entity is already in the value.
    $services->set('phem.argument_resolver.path', PathValueResolver::class)
        ->tag('controller.argument_value_resolver', ['priority' => 150, 'name' => PathValueResolver::class]);

    // As the Symfony ServiceValueResolver.
    $services->set('phem.argument_resolver.service', ServiceValueResolver::class)
        ->args(['$pages' => abstract_arg('function pages, set by ComponentPass')])
        ->tag('controller.argument_value_resolver', ['priority' => -50, 'name' => ServiceValueResolver::class]);

    /*
     * Event handlers: the middleware around them, in the order that they run. The middleware with
     * the highest priority is the outermost one.
     */

    $services->set('phem.handler_fingerprint', HandlerFingerprint::class)
        ->args([service('phem.object_identifier')->nullOnInvalid()]);

    $services->set('phem.handler_invoker', HandlerInvoker::class)
        ->args([tagged_iterator('phem.handler_middleware'), service('phem.callable_arguments')]);

    // Inside the profiler: it sees the RedirectResponse.
    $services->set('phem.handler_middleware.redirect', RedirectMiddleware::class)
        ->args([service('phem.page_url_generator')])
        ->tag('phem.handler_middleware', ['priority' => 10]);

    // Outside the transaction: a commit that fails drops the streams too.
    $services->set('phem.handler_middleware.streams', StreamsMiddleware::class)
        ->args([service('phem.streams')])
        ->tag('phem.handler_middleware', ['priority' => 0]);

    // Outside the transaction: a commit that fails drops the events of the handler, so no
    // component hears of a change that did not commit (see Phem\Listener\HeardEvents).
    $services->set('phem.handler_middleware.heard_events', HeardEventsMiddleware::class)
        ->args([service('phem.heard_events')])
        ->tag('phem.handler_middleware', ['priority' => 0]);

    // Before the transaction: a component with errors opens no transaction.
    $services->set('phem.handler_middleware.validation', ValidationMiddleware::class)
        ->args([service('phem.state_validator')])
        ->tag('phem.handler_middleware', ['priority' => -50]);

    // Before the map: a Symfony payload attribute on a handler parameter is an error.
    $services->set('phem.handler_middleware.payload_attribute', PayloadAttributeMiddleware::class)
        ->tag('phem.handler_middleware', ['priority' => -60]);

    // Before the transaction: a mapped parameter with errors opens no transaction.
    $services->set('phem.handler_middleware.mapped_arguments', MappedArgumentsMiddleware::class)
        ->args([tagged_iterator('phem.argument_mapper'), service('phem.state_validator')])
        ->tag('phem.handler_middleware', ['priority' => -60]);

    $services->set('phem.handler_middleware.transactional', TransactionalMiddleware::class)
        ->args([service('phem.transaction_runner')->nullOnInvalid()])
        ->tag('phem.handler_middleware', ['priority' => -100]);

    // The last one before the handler: a middleware that stops the event refreshes nothing.
    $services->set('phem.handler_middleware.broadcast', BroadcastMiddleware::class)
        ->args([
            service('phem.streams'),
            service('phem.renderer'),
            service('phem.broadcast_keys'),
            service('phem.broadcast_metadata'),
        ])
        ->tag('phem.handler_middleware', ['priority' => -1000]);

    /*
     * Component events: the #[On] of the components hear the events of the handlers, from the
     * EventDispatcher and the Messenger buses (see ListenerPass), and run in rounds after them.
     */

    $services->set('phem.heard_events', HeardEvents::class)
        ->tag('kernel.reset', ['method' => 'reset']);
    // Every event of the EventDispatcher, by its object: an #[On] of an interface hears it too.
    $services->set('phem.hearing_event_dispatcher', HearingEventDispatcher::class)
        ->decorate('event_dispatcher', null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
        ->args([service('.inner'), service('phem.heard_events')]);
    if (interface_exists(MiddlewareInterface::class)) {
        $services->set(ListenerPass::MIDDLEWARE, HeardMessagesMiddleware::class)
            ->args([service('phem.heard_events')]);
    }

    $services->set('phem.listener_metadata', ListenerMetadata::class)
        ->args([service('phem.state_metadata')]);
    $services->set('phem.listener_rounds', ListenerRounds::class)
        ->args([service('phem.heard_events'), service('phem.state_accessor'), service('phem.listener_metadata')]);

    /*
     * Browser events, toasts and announcements
     */

    $services->set('phem.browser_event_dispatcher', BrowserEventDispatcher::class)
        ->tag('kernel.reset', ['method' => 'reset']);
    $services->alias(BrowserEventDispatcher::class, 'phem.browser_event_dispatcher');

    // The history of the browser after the user changes (a logout): the cookie of the response
    // tells all the tabs to clear their Turbo cache.
    $services->set('phem.browser_history', BrowserHistory::class)
        ->tag('kernel.reset', ['method' => 'reset']);
    $services->alias(BrowserHistory::class, 'phem.browser_history');
    $services->set('phem.listener.clear_history', ClearHistoryListener::class)
        ->args([service('phem.browser_history')])
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse']);

    // No copy of a page of a logged-in user in the HTTP cache of the browser (see
    // phem.private_pages_no_store). Before the stream of the page (-1001).
    $services->set('phem.listener.private_page_cache', PrivatePageCacheListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -999]);

    // No cookie in the response of a preload of a `phem:prefetch="mount"` link: after the session
    // listener (-1000).
    $services->set('phem.listener.preload', PreloadListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -1100]);

    $services->set('phem.stateless_authentication', StatelessAuthentication::class)
        ->args([service('security.untracked_token_storage')->nullOnInvalid()]);

    // The 103 Early Hints of a page: after the controller attributes (priority 20 in Symfony 7.4
    // and 8.0, -10000 with the ControllerAttributesListener of 8.1), and after the #[IsGranted]
    // of the page (priority 20, see PhemBundle).
    $services->set('phem.early_hints', EarlyHints::class)
        ->args([service(EarlyHints::POOL)]);

    $services->set('phem.listener.early_hints', EarlyHintsListener::class)
        ->args([service('phem.early_hints'), service('phem.stateless_authentication')])
        ->tag('kernel.event_listener', ['event' => 'kernel.controller_arguments', 'method' => 'onKernelControllerArguments', 'priority' => -10100])
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse']);

    $services->set('phem.toasts', Toasts::class)
        ->args([service('phem.browser_event_dispatcher')]);
    $services->alias(Toasts::class, 'phem.toasts');

    $services->set('phem.announcements', Announcements::class)
        ->args([service('phem.browser_event_dispatcher')]);
    $services->alias(Announcements::class, 'phem.announcements');

    /*
     * Rendering
     */

    $services->set('phem.component_factory', ContainerComponentFactory::class)
        ->args(['$components' => abstract_arg('class components, set by ComponentPass')]);

    $services->set('phem.component_renderer.class', ClassComponentRenderer::class)
        ->args([
            '$factory' => service('phem.component_factory'),
            '$props' => service('phem.prop_binder'),
            '$state' => service('phem.state_accessor'),
            '$url' => service('phem.url_query'),
            '$metadata' => service('phem.state_metadata'),
            '$contexts' => service('phem.context_resolver'),
            '$feeds' => service('phem.feed_binder'),
            '$arguments' => service('phem.callable_arguments'),
            '$requests' => service('request_stack'),
        ])
        ->tag('phem.component_renderer');

    // Before the class renderer: <Suspense> is a built-in class component.
    $services->set('phem.component_renderer.suspense', SuspenseRenderer::class)
        ->args([
            service_closure('phem.renderer'),
            service('phem.prop_binder'),
            service('phem.state_accessor'),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('phem.component_renderer', ['priority' => 10]);

    // Before the class renderer: <ErrorBoundary> is a built-in class component.
    $services->set('phem.component_renderer.error_boundary', ErrorBoundaryRenderer::class)
        ->args([
            service_closure('phem.renderer'),
            service('phem.prop_binder'),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('phem.component_renderer', ['priority' => 10]);

    // Before the function renderer: a function page gets the arguments of a controller.
    $services->set('phem.component_renderer.function_page', FunctionPageRenderer::class)
        ->args([
            service('phem.manifest'),
            service('phem.callable_arguments'),
            service('request_stack'),
        ])
        ->tag('phem.component_renderer', ['priority' => 10]);

    $services->set('phem.component_renderer.function', FunctionComponentRenderer::class)
        ->args([service('phem.prop_binder'), service('phem.context_resolver')])
        ->tag('phem.component_renderer');

    $services->set('phem.template_renderer', TemplateComponentRenderer::class)
        ->args([service('phem.prop_binder')]);

    $services->set('phem.markup_resolver', MarkupResolver::class)
        ->args([service('twig')])
        ->tag('kernel.reset', ['method' => 'reset']);

    // The `class` attribute: the phem.class_merger option of PhemBundle selects the merger.
    $services->set('phem.class_merger.unique', UniqueClassMerger::class);
    $services->alias('phem.class_merger', 'phem.class_merger.unique');
    $services->alias(ClassMerger::class, 'phem.class_merger');

    $services->set('phem.class_attribute', ClassAttribute::class)
        ->args([service('phem.class_merger')]);

    $services->set('phem.root_element', RootElement::class)
        ->args([service('phem.class_attribute')]);

    $services->set('phem.field_errors', FieldErrors::class)
        ->args([service('phem.state_metadata')]);

    $services->set('phem.persisted_state', PersistedState::class)
        ->args([service('phem.state_codec'), service('request_stack'), service('phem.state_metadata')]);

    $services->set('phem.persistent_layout', PersistentLayout::class)
        ->args([service('phem.persisted_state'), service('phem.state_accessor'), service('phem.cache_metadata'), service('phem.component_metadata'), service('phem.state_metadata')]);

    $services->set('phem.renderer', Renderer::class)
        ->args([
            '$manifest' => service('phem.manifest'),
            '$markup' => service('phem.markup_resolver'),
            '$renderers' => tagged_iterator('phem.component_renderer'),
            '$handlers' => service('phem.handler_invoker'),
            '$fingerprints' => service('phem.handler_fingerprint'),
            '$metadata' => service('phem.state_metadata'),
            '$profiler' => null,
            '$contexts' => service('phem.context_resolver'),
            '$broadcasts' => service('phem.broadcast_keys'),
            '$rootElement' => service('phem.root_element'),
            '$fieldErrors' => service('phem.field_errors'),
            '$persistent' => service('phem.persistent_layout'),
        ])
        ->tag('kernel.reset', ['method' => 'reset']);
    $services->alias(Renderer::class, 'phem.renderer');

    /*
     * Feeds: the lists whose items the browser keeps (see Phem\Feed)
     */

    $services->set('phem.feed_identity', FeedIdentity::class)
        ->args([service('phem.object_identifier')->nullOnInvalid()]);

    $services->set('phem.feed_item_token', FeedItemToken::class)
        ->args(['$secret' => abstract_arg('secret, set by PhemBundle')]);

    $services->set('phem.feed_binder', FeedBinder::class)
        ->args([
            service('phem.state_metadata'),
            service('phem.feed_item_token'),
            service('phem.entity_finder')->nullOnInvalid(),
            service('phem.broadcast_keys'),
            service('phem.feed_identity'),
        ]);

    $services->set('phem.feed_streams', FeedStreams::class)
        ->args([service('phem.feed_identity')]);

    /*
     * Streams: the push to the pages with #[Broadcast], through the Mercure hub
     */

    $services->set('phem.path_topic_values', PathTopicValues::class)
        ->args([
            service('phem.page_metadata'),
            service('phem.object_identifier')->nullOnInvalid(),
            service('phem.entity_finder')->nullOnInvalid(),
        ]);

    $services->set('phem.topics', Topics::class)
        ->args([
            '$broadcasts' => service('phem.broadcast_metadata'),
            '$caches' => service('phem.cache_metadata'),
            '$components' => service('phem.component_metadata'),
            '$pages' => service('phem.page_metadata'),
            '$secret' => abstract_arg('secret, set by PhemBundle'),
            '$routes' => service('phem.page_route_values'),
            '$values' => service('phem.path_topic_values'),
        ])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set('phem.sender_token', SenderToken::class)
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set('phem.broadcast_keys', BroadcastKeys::class)
        ->args([
            '$secret' => abstract_arg('secret, set by PhemBundle'),
            '$objects' => service('phem.object_identifier')->nullOnInvalid(),
            '$broadcastMetadata' => service('phem.broadcast_metadata'),
            '$componentMetadata' => service('phem.component_metadata'),
            '$propMetadata' => service('phem.prop_metadata'),
            '$stateMetadata' => service('phem.state_metadata'),
        ]);

    $services->set('phem.stream_publisher.frankenphp', FrankenPhpPublisher::class)
        ->args([service('logger')->nullOnInvalid()]);
    $services->alias('phem.stream_publisher', 'phem.stream_publisher.frankenphp');

    $services->set('phem.sender_refreshes', SenderRefreshes::class)
        ->args([service('phem.topics'), service('phem.broadcast_keys')])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set('phem.streams', Streams::class)
        ->args([
            '$renderer' => service('phem.renderer'),
            '$publisher' => service('phem.stream_publisher'),
            '$topics' => service('phem.topics'),
            '$private' => false,
            '$keys' => service('phem.broadcast_keys'),
            '$sender' => service('phem.sender_token'),
            '$feedTokens' => service('phem.feed_item_token'),
            '$feedIdentity' => service('phem.feed_identity'),
            '$refreshes' => service('phem.sender_refreshes'),
        ])
        ->tag('kernel.reset', ['method' => 'reset']);
    $services->alias(Streams::class, 'phem.streams');

    $services->set('phem.subscription', Subscription::class)
        ->args([
            '$topics' => service('phem.topics'),
            '$tokens' => null,
            '$hub' => '/.well-known/mercure',
            '$cookie' => '__Secure-mercure_access_token',
            '$logger' => service('logger')->nullOnInvalid(),
        ]);

    $services->set('phem.listener.stream', StreamListener::class)
        ->args([service('phem.streams'), service('phem.subscription')])
        // Before the profiler collects the data of the request (-100).
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -50])
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'onKernelTerminate'])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'onProcessEnd'])
        ->tag('kernel.event_listener', ['event' => 'Symfony\\Component\\Messenger\\Event\\WorkerMessageHandledEvent', 'method' => 'onProcessEnd']);

    /*
     * Twig
     */

    $services->set('phem.twig.extension', PhemExtension::class)
        ->args([service('phem.manifest')])
        ->tag('twig.extension');

    $services->set('phem.twig.runtime', PhemRuntime::class)
        ->args([
            service('phem.renderer'),
            service('phem.template_renderer'),
            service('phem.class_attribute'),
            service('phem.feed_identity'),
            service('phem.feed_item_token'),
        ])
        ->tag('twig.runtime')
        ->tag('kernel.reset', ['method' => 'reset']);

    // phem_image(): the <Image> tags. PhemBundle sets the widths, the URLs and the quality.
    $services->set('phem.image_assets', ImageAssets::class)
        ->args([
            service(AssetMapperInterface::class)->nullOnInvalid(),
            service(ImageAssets::POOL),
            service('assets.packages')->nullOnInvalid(),
        ]);

    $services->set('phem.image_srcset', Srcset::class)
        ->args(['$screens' => abstract_arg('the widths of the screens, set by PhemBundle')]);

    $services->set('phem.image_tags', ImageTags::class)
        ->args([
            '$assets' => service('phem.image_assets'),
            '$srcset' => service('phem.image_srcset'),
            '$urls' => null,
            '$quality' => abstract_arg('the quality, set by PhemBundle'),
        ]);

    $services->set('phem.twig.image', ImageRuntime::class)
        ->args([service('phem.renderer'), service('phem.image_tags')])
        ->tag('twig.runtime');

    // pwa_head(): phem.pwa sets the web app manifest when it is enabled (see PhemBundle).
    $services->set('phem.twig.pwa_head', PwaHead::class)
        ->args(['$manifest' => null])
        ->tag('twig.runtime');

    $services->set('phem.twig.loader', TemplateLoader::class)
        ->args(['%phem.build_dir%/templates'])
        ->tag('twig.loader');

    $services->set('phem.twig.cache_key_loader', CacheKeyLoader::class)
        ->decorate('twig.loader')
        ->args([service('.inner'), service('phem.manifest')]);

    $services->set('phem.twig.environment_configurator', EnvironmentConfigurator::class)
        ->decorate('twig.configurator.environment')
        ->args([service('.inner')]);

    $services->set('phem.twig.template_warmer', TemplateWarmer::class)
        ->args([service('twig'), service('phem.manifest')])
        ->tag('kernel.cache_warmer');

    /*
     * Routing: the routes and the URLs of the pages
     */

    $services->set('phem.route_loader', PageLoader::class)
        ->args([service('phem.manifest'), param('kernel.environment'), service('phem.page_metadata')])
        ->tag('routing.loader');

    // The pages in the routing.controllers resource of config/routes.yaml (Symfony 7.4+).
    $services->set('phem.route_loader.controllers', ControllersLoader::class)
        ->decorate('routing.loader.attribute.services', null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
        ->args([service('.inner'), service('phem.route_loader')]);

    // The event routes, and the pages of the route files, after all the imports.
    // The check_path of each form_login and json_login (see LoginCheckPathPass).
    $services->set('phem.login_check_paths', LoginCheckPaths::class)
        ->args(['$logins' => []]);

    $services->set('phem.page_routes', PageRoutes::class)
        ->args([service('phem.manifest'), service('phem.page_metadata'), service('parameter_bag')->nullOnInvalid(), service('phem.login_check_paths')]);

    $services->set('phem.route_loader.pages', PageRoutesLoader::class)
        ->decorate('routing.loader')
        ->args([service('.inner'), service('phem.page_routes')]);

    $services->set('phem.page_route_values', PageRouteValues::class)
        ->args([service('router')]);

    $services->set('phem.page_url_keys', PageUrlKeys::class)
        ->args([service('router'), '%kernel.cache_dir%', '%kernel.debug%'])
        ->tag('kernel.cache_warmer');

    $services->set('phem.page_url_values', PageUrlValues::class)
        ->args([service('phem.page_url_keys'), service('phem.object_identifier')->nullOnInvalid()]);

    $services->set('phem.page_url_generator', PageUrlGenerator::class)
        ->args([service('router'), service('phem.page_url_values')])
        // phem_path() and phem_url() in the compiled templates.
        ->tag('twig.runtime');
    $services->alias(PageUrlGenerator::class, 'phem.page_url_generator');

    /*
     * Pages: the GET request of a page
     */

    $services->set('phem.turbo_streams', TurboStreams::class);

    $services->set('phem.suspense_stream', SuspenseStream::class)
        ->args([service('phem.renderer')]);

    // The request of a streamed response, after the kernel: the pages with <Suspense> boundaries,
    // and the events with a #[Streamed] handler.
    $services->set('phem.late_request_scope', LateRequestScope::class)
        ->args([
            service('request_stack')->nullOnInvalid(),
            service('translation.locale_switcher')->nullOnInvalid(),
        ]);

    $services->set('phem.page_stream', PageStream::class)
        ->args([
            service('phem.suspense_stream'),
            service('phem.late_request_scope'),
            service('logger')->nullOnInvalid(),
            param('kernel.debug'),
        ]);

    $services->set('phem.listener.streamed_response', StreamedResponseListener::class)
        // After the session listener of Symfony (-1000).
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -1001]);

    /*
     * The shared HTTP cache of the pages with #[Cache]
     */

    $services->set('phem.page_cache_tags', PageCacheTags::class)
        ->args([service('phem.topics'), service('phem.cache_metadata')]);

    $services->set('phem.listener.cached_page', CachedPageListener::class)
        ->args([
            '$subscription' => service('phem.subscription'),
            '$header' => abstract_arg('the header of the cache tags, set by PhemBundle'),
            '$separator' => abstract_arg('the separator of the cache tags, set by PhemBundle'),
            '$stateMaxAge' => abstract_arg('the state_max_age option, set by PhemBundle'),
            '$debug' => param('kernel.debug'),
            '$logger' => service('logger')->nullOnInvalid(),
            '$stateless' => service('phem.stateless_authentication'),
        ])
        // After the session listener of Symfony (-1000) and the cookie of the hub (-50).
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -1001]);

    if (class_exists(HttpClient::class)) {
        $services->set('phem.cache.souin_purger', SouinCachePurger::class)
            ->args([
                '$client' => service('http_client'),
                '$url' => abstract_arg('the URL of the Souin API, set by PhemBundle'),
                '$logger' => service('logger')->nullOnInvalid(),
            ]);
    }

    $services->set('phem.page_renderer', PageRenderer::class)
        ->args([
            '$renderer' => service('phem.renderer'),
            '$codec' => service('phem.state_codec'),
            '$urls' => service('phem.page_url_generator'),
            '$caches' => service('phem.cache_metadata'),
            '$pages' => service('phem.page_metadata'),
            '$paths' => service('phem.path_resolver'),
            '$state' => service('phem.state_accessor'),
            '$url' => service('phem.url_query'),
            '$cache' => service('phem.state_cache'),
            '$subscription' => service('phem.subscription'),
            '$stream' => service('phem.page_stream'),
            '$limit' => service('phem.state_size_limit'),
            '$cacheTags' => service('phem.page_cache_tags'),
            '$dispatcher' => service('phem.browser_event_dispatcher'),
            '$flash' => service('phem.flashed_events'),
            '$persisted' => service('phem.persisted_state'),
            '$headers' => service('phem.header_values'),
        ]);
    $services->alias(PageRenderer::class, 'phem.page_renderer');

    $services->set('phem.flash_types', FlashTypes::class)
        ->args(['$aliases' => []]);
    $services->set('phem.flashed_events', FlashedEvents::class)
        ->args([service('phem.flash_types')]);
    // The cookie of the toasts in the flash bag: before the session listener of Symfony (-1000),
    // which saves the session.
    $services->set('phem.listener.flash_mark', FlashMarkListener::class)
        ->args([service('phem.flashed_events')])
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -900]);
    $services->set('phem.page_matcher', PageMatcher::class)
        ->args([service('router')]);

    $services->set('phem.header_values', HeaderValues::class)
        ->args([service('phem.page_metadata'), service('phem.prop_metadata')]);

    $services->set('phem.controller.page', PageController::class)
        ->public()
        ->args([service('phem.page_renderer')]);

    $services->set('phem.listener.page_attributes', PageAttributesListener::class)
        ->args([param('kernel.debug'), service('logger')->nullOnInvalid()])
        ->tag('kernel.event_listener', ['event' => 'kernel.controller', 'method' => 'onKernelController']);

    /*
     * Error pages
     */

    $services->set('phem.stateless_page_renderer', StatelessPageRenderer::class)
        ->args([service('phem.renderer'), service('phem.page_metadata'), service('phem.path_resolver')]);

    $services->set('phem.error_pages', ErrorPages::class)
        ->args([service('phem.manifest')]);

    $services->set('phem.error_pages_warmer', ErrorPagesWarmer::class)
        ->args([service('phem.error_pages'), service('phem.manifest')])
        ->tag('kernel.cache_warmer');

    // Outside the Twig renderer (priority 0): the error page, then the Twig template, then
    // the page of Symfony.
    $services->set('phem.error_page_renderer', ErrorPageRenderer::class)
        ->decorate('error_renderer.html', null, -1, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
        ->args([
            '$inner' => service('.inner'),
            '$pages' => service('phem.error_pages'),
            '$renderer' => service('phem.stateless_page_renderer'),
            '$requests' => service('request_stack'),
            '$showExceptions' => abstract_arg('show_exceptions, set by PhemBundle'),
            '$debug' => param('kernel.debug'),
            '$logger' => service('logger')->nullOnInvalid(),
            '$charset' => param('kernel.charset'),
            '$context' => service('router.request_context')->nullOnInvalid(),
            '$metadata' => service('phem.page_metadata'),
        ]);

    $services->set('phem.listener.source_map', SourceMapListener::class)
        ->args([service('phem.source_map')])
        ->tag('kernel.event_listener', ['event' => 'kernel.exception', 'method' => 'onKernelException', 'priority' => 128])
        ->tag('kernel.event_listener', ['event' => 'console.error', 'method' => 'onConsoleError', 'priority' => 128]);

    /*
     * Events: the POST request of an event in the browser
     */

    $services->set('phem.inputs_comparator', InputsComparator::class)
        ->args([service('phem.handler_fingerprint')]);

    $services->set('phem.event_renderer', EventRenderer::class)
        ->args([
            '$renderer' => service('phem.renderer'),
            '$urls' => service('phem.page_url_generator'),
            '$bound' => service('phem.bound_values'),
            '$state' => service('phem.state_accessor'),
            '$inputs' => service('phem.inputs_comparator'),
            '$metadata' => service('phem.state_metadata'),
            '$check' => null,
            '$validator' => service('phem.state_validator'),
            '$copies' => service('phem.state_copies'),
            '$history' => service('phem.browser_history'),
            '$logger' => service('logger')->nullOnInvalid(),
            '$refreshes' => service('phem.sender_refreshes'),
            '$rounds' => service('phem.listener_rounds'),
        ]);
    $services->alias(EventRenderer::class, 'phem.event_renderer');

    $services->set('phem.event_body', EventBody::class)
        ->args(['$maxSize' => 1048576]);

    // The uploads of the inputs with `data-phem-upload`, before their event. The modes are in a
    // locator: an event builds no DirectUploader.
    $services->set('phem.upload_token', UploadToken::class)
        ->args(['$secret' => '%kernel.secret%']);
    $services->set('phem.chunk_store', ChunkStore::class)
        ->args([
            '$dir' => '%kernel.project_dir%/var/phem_uploads',
            '$maxSize' => 1073741824,
            '$minSize' => 2097152,
            '$maxCount' => 1000,
        ]);
    $services->set('phem.upload_mode.chunked', ChunkedUploadMode::class)
        ->args(['$store' => service('phem.chunk_store'), '$tokens' => service('phem.upload_token'), '$chunkSize' => 2097152])
        ->tag('phem.upload_mode', ['mode' => 'chunked']);
    // The DirectUploader of the application (see DirectUploaderPass).
    $services->set('phem.upload_mode.direct', DirectUploadMode::class)
        ->args([service('phem.upload_token'), service('phem.direct_uploader')->nullOnInvalid()])
        ->tag('phem.upload_mode', ['mode' => 'direct']);
    $services->set('phem.upload_resolver', UploadResolver::class)
        ->args([
            '$tokens' => service('phem.upload_token'),
            '$modes' => tagged_locator('phem.upload_mode', 'mode'),
            '$maxUploadSize' => 8388608,
        ]);
    $services->set('phem.controller.upload', UploadController::class)
        ->args(['$modes' => tagged_locator('phem.upload_mode', 'mode'), '$maxUploadSize' => 8388608]);

    // The tests replace the connection (see TestStreamConnectionPass).
    $services->set('phem.stream_connection', SapiStreamConnection::class);

    $services->set('phem.event_stream', EventStream::class)
        ->args([
            service('phem.late_request_scope'),
            service('phem.stream_connection'),
            service('logger')->nullOnInvalid(),
            param('kernel.debug'),
        ])
        // Ends the event of a streamed response that did not send its content.
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'onKernelTerminate']);

    // An event, in its order: the request, the page of its state, the handlers (phem.event_renderer)
    // and the answer.
    $services->set('phem.event_reader', EventReader::class)
        ->args(['$body' => service('phem.event_body'), '$maxUploadSize' => 8388608]);

    $services->set('phem.event_opener', EventOpener::class)
        ->args([
            service('phem.state_codec'),
            service('phem.state_cache'),
            service('phem.page_metadata'),
            service('phem.path_resolver'),
            service('phem.header_values'),
        ]);

    $services->set('phem.answer_events', AnswerEvents::class)
        ->args([service('phem.browser_event_dispatcher'), service('phem.flashed_events')]);

    $services->set('phem.event_answer', EventAnswer::class)
        ->args([
            service('phem.state_codec'),
            service('phem.state_accessor'),
            service('phem.state_cache'),
            service('phem.state_size_limit'),
            service('phem.url_query'),
            service('phem.turbo_streams'),
            service('phem.feed_streams'),
            service('phem.answer_events'),
            service('phem.sender_token'),
            service('phem.persisted_state'),
        ]);

    $services->set('phem.redirect_answer', RedirectAnswer::class)
        ->args([
            service('phem.answer_events'),
            service('phem.sender_token'),
            service('phem.flashed_events'),
            service('phem.page_matcher'),
        ]);

    $services->set('phem.controller.event', EventController::class)
        ->public()
        ->args([
            '$events' => service('phem.event_renderer'),
            '$opener' => service('phem.event_opener'),
            '$answer' => service('phem.event_answer'),
            '$redirects' => service('phem.redirect_answer'),
            '$reader' => service('phem.event_reader'),
            '$eventStream' => service('phem.event_stream'),
            '$dispatcher' => service('phem.browser_event_dispatcher'),
            '$sender' => service('phem.sender_token'),
            '$pages' => service('phem.controller.page'),
            '$subscription' => service('phem.subscription'),
            '$uploads' => service('phem.controller.upload'),
            '$resolver' => service('phem.upload_resolver'),
            '$flash' => service('phem.flashed_events'),
            '$logger' => service('logger')->nullOnInvalid(),
        ]);

    /*
     * Console
     */

    $services->set('phem.command.warmup', WarmupCommand::class)
        ->args([service('phem.twig.template_warmer'), service('router'), param('kernel.cache_dir')])
        ->tag('console.command');

    $services->set('phem.command.render', RenderCommand::class)
        ->args([service('http_kernel')])
        ->tag('console.command');
};
