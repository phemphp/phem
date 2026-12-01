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

namespace Phem\Pwa;

use Twig\Markup;

/**
 * The `pwa_head()` Twig function: the tags of `phem.pwa` for the `<head>` of the document. They
 * are the link of the web app manifest, the theme color, the icon of iOS and an inline script.
 * The script registers the service worker, keeps the `beforeinstallprompt` event of the browser
 * in `window.phemInstallPrompt`, and dispatches `phem:installable`, `phem:installed` and
 * `phem:pwa-updated` on `document`. With no manifest (`phem.pwa` is not enabled), it renders
 * nothing.
 */
final class PwaHead
{
    // %1$s is the URL of the worker, %2$s its scope.
    private const SCRIPT = <<<'JS'
        (()=>{const w=navigator.serviceWorker,d=document,f=(n,o)=>d.dispatchEvent(new CustomEvent(n,o));if(w){let c=!!w.controller;w.addEventListener("controllerchange",()=>{if(c)f("phem:pwa-updated");c=true});w.register(%1$s,{scope:%2$s}).catch(e=>console.error(e))}addEventListener("beforeinstallprompt",e=>{window.phemInstallPrompt=e;f("phem:installable",{detail:{prompt:e}})});addEventListener("appinstalled",()=>{window.phemInstallPrompt=null;f("phem:installed")})})()
        JS;

    public function __construct(
        private readonly ?WebAppManifest $manifest,
        private readonly string $manifestPath = '/manifest.webmanifest',
        private readonly string $serviceWorkerPath = '/sw.js',
        private readonly string $scope = '/',
    ) {
    }

    public function render(?string $nonce = null): Markup
    {
        if (null === $this->manifest) {
            return new Markup('', 'UTF-8');
        }

        $tags = [\sprintf('<link rel="manifest" href="%s" crossorigin="use-credentials">', self::escape($this->manifestPath))];

        $color = $this->manifest->themeColor();
        if (null !== $color) {
            $tags[] = \sprintf('<meta name="theme-color" content="%s">', self::escape($color));
        }

        $icon = $this->touchIcon();
        if (null !== $icon) {
            $tags[] = \sprintf('<link rel="apple-touch-icon" href="%s">', self::escape($icon));
        }

        $script = \sprintf(
            self::SCRIPT,
            json_encode($this->serviceWorkerPath, \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG | \JSON_THROW_ON_ERROR),
            json_encode($this->scope, \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG | \JSON_THROW_ON_ERROR),
        );
        $tags[] = \sprintf('<script%s>%s</script>', null === $nonce ? '' : \sprintf(' nonce="%s"', self::escape($nonce)), $script);

        return new Markup(implode("\n", $tags), 'UTF-8');
    }

    /**
     * The icon of the home screen of iOS: the first icon for any purpose that is not an SVG.
     */
    private function touchIcon(): ?string
    {
        foreach ($this->manifest?->icons() ?? [] as $icon) {
            $any = !isset($icon['purpose']) || \in_array('any', explode(' ', $icon['purpose']), true);

            if ($any && 'image/svg+xml' !== ($icon['type'] ?? null)) {
                return $icon['src'];
            }
        }

        return null;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }
}
