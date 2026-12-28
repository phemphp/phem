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

namespace Phem\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * The request of a streamed response, after the kernel finished it: the `<Suspense>` boundaries
 * of a page (see PageStream) and the handlers of a #[Streamed] event (see EventStream) run as in
 * the request, with its session, its locale and the request stack.
 */
final class LateRequestScope
{
    /**
     * The request attribute of a streamed response (see Phem\EventListener\StreamedResponseListener).
     */
    public const ATTRIBUTE = '_phem_stream';

    public function __construct(
        private readonly ?RequestStack $requests = null,
        private readonly ?LocaleAwareInterface $locales = null,
    ) {
    }

    /**
     * Before the headers: no cache keeps the response, and the session starts, so its cookie goes
     * with the headers. The session of an #[Async] handler stays closed (see SessionRelease).
     */
    public function prepare(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, true);

        if ($request->hasSession() && !SessionRelease::isReleased($request)) {
            $request->getSession()->start();
        }
    }

    /**
     * Enters the request again, after the kernel finished it. Returns the function that leaves it:
     * it saves the session and restores the locale.
     *
     * @return \Closure(): void
     */
    public function enter(Request $request): \Closure
    {
        $this->requests?->push($request);
        $locale = $this->locales?->getLocale();
        $this->locales?->setLocale($request->getLocale());

        return function () use ($request, $locale): void {
            if ($request->hasSession(true) && $request->getSession()->isStarted()) {
                $request->getSession()->save();
            }

            if (null !== $locale) {
                $this->locales?->setLocale($locale);
            }

            $this->requests?->pop();
        };
    }
}
