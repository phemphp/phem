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

namespace Phem\Twig;

use Phem\Binding\SpreadProps;
use Phem\ClassList;
use Phem\Dom\Attributes;
use Phem\Dom\DynamicTag;
use Phem\Handler\HandlerCall;
use Phem\Handler\MemberHandler;
use Phem\Manifest\Manifest;
use Phem\Pwa\PwaHead;
use Phem\Routing\PageUrlGenerator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The `{% phem_component %}` tag and the `phem_*` functions that compiled templates use.
 */
final class PhemExtension extends AbstractExtension
{
    public function __construct(private readonly Manifest $manifest)
    {
    }

    public function getFilters(): array
    {
        return [
            // `{% apply phem_feed_item(feed, item) %}` around the body of the loop of `phem:feed`.
            new TwigFilter('phem_feed_item', [PhemRuntime::class, 'feedItem'], ['is_safe' => ['html']]),
            // `{% apply phem_head %}` around the children of a `<Head>`.
            new TwigFilter('phem_head', [PhemRuntime::class, 'head'], ['is_safe' => ['html']]),
        ];
    }

    public function getTokenParsers(): array
    {
        return [new ComponentTokenParser($this->manifest)];
    }

    public function getFunctions(): array
    {
        $safe = ['is_safe' => ['html']];

        return [
            new TwigFunction('phem_on', [PhemRuntime::class, 'on'], $safe),
            new TwigFunction('phem_on_submit', [PhemRuntime::class, 'onSubmit'], $safe),
            new TwigFunction('phem_loading', [PhemRuntime::class, 'loading'], $safe),
            new TwigFunction('phem_progress', [PhemRuntime::class, 'progress'], $safe),
            new TwigFunction('phem_cancel', [PhemRuntime::class, 'cancel'], $safe),
            new TwigFunction('phem_stream', [PhemRuntime::class, 'stream'], $safe),
            new TwigFunction('phem_stream_target', [PhemRuntime::class, 'streamTarget']),
            new TwigFunction('phem_bind', [PhemRuntime::class, 'bind'], $safe),
            new TwigFunction('phem_bound', [PhemRuntime::class, 'bound']),
            new TwigFunction('phem_error', [PhemRuntime::class, 'error']),
            new TwigFunction('phem_feed', [PhemRuntime::class, 'feed'], $safe + ['needs_context' => true]),
            new TwigFunction('phem_feed_items', [PhemRuntime::class, 'feedItems']),
            new TwigFunction('phem_feed_end', [PhemRuntime::class, 'feedEnd'], $safe),
            new TwigFunction('phem_bind_value', Attributes::bindValue(...)),
            new TwigFunction('phem_selected', Attributes::selected(...), $safe),
            new TwigFunction('phem_key', Attributes::key(...), $safe),
            new TwigFunction('phem_key_scope', [PhemRuntime::class, 'keyScope']),
            new TwigFunction('phem_key_scope_end', [PhemRuntime::class, 'keyScopeEnd']),
            new TwigFunction('phem_attr', Attributes::attr(...), $safe),
            new TwigFunction('phem_style', Attributes::style(...), $safe),
            new TwigFunction('phem_timing', Attributes::timing(...), $safe),
            new TwigFunction('phem_key_filter', Attributes::keyFilter(...), $safe),
            new TwigFunction('phem_shortcut', Attributes::shortcut(...), $safe),
            new TwigFunction('phem_poll', Attributes::poll(...), $safe),
            new TwigFunction('phem_keep_scroll', Attributes::keepScroll(...), $safe),
            new TwigFunction('phem_prefetch', Attributes::prefetch(...), $safe),
            new TwigFunction('phem_tag', DynamicTag::of(...)),
            new TwigFunction('phem_image', [ImageRuntime::class, 'image']),
            new TwigFunction('phem_end_tag', DynamicTag::close(...), $safe),
            new TwigFunction('phem_class', [PhemRuntime::class, 'class'], $safe),
            new TwigFunction('phem_attrs', [PhemRuntime::class, 'attrs'], $safe),
            new TwigFunction('phem_control_attrs', [PhemRuntime::class, 'controlAttrs'], $safe),
            new TwigFunction('phem_form_attrs', [PhemRuntime::class, 'formAttrs'], $safe),
            new TwigFunction('phem_props', SpreadProps::merge(...)),
            new TwigFunction('classes', ClassList::of(...)),
            new TwigFunction('theme_script', ThemeScript::render(...)),
            new TwigFunction('palette_script', PaletteScript::render(...)),
            new TwigFunction('head', [PhemRuntime::class, 'headTags'], $safe),
            new TwigFunction('pwa_head', [PwaHead::class, 'render'], $safe),
            new TwigFunction('phem_method', MemberHandler::of(...)),
            new TwigFunction('phem_call', HandlerCall::bind(...)),
            new TwigFunction('phem_constant', 'constant', ['node_class' => ConstantFunction::class]),
            new TwigFunction('phem_path', [PageUrlGenerator::class, 'path']),
            new TwigFunction('phem_url', [PageUrlGenerator::class, 'url']),
        ];
    }
}
