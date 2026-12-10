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

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Twig\Environment;

/**
 * The plain Symfony controllers of an app that moves to Phem page by page (env `flash`, see
 * FlashTest): one adds a flash and redirects to a Phem page, and two are Twig pages that show
 * the flashes with `app.flashes`.
 */
final class FlashController
{
    public function __construct(
        private readonly RequestStack $requests,
        private readonly Environment $twig,
    ) {
    }

    public function save(): RedirectResponse
    {
        $session = $this->requests->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);
        $session->getFlashBag()->add('success', 'Your profile is saved.');
        $session->getFlashBag()->add('alert', 'For Twig only.');

        return new RedirectResponse('/flash/shop');
    }

    public function legacy(): Response
    {
        $template = $this->twig->createTemplate(<<<'TWIG'
            <h1>Legacy</h1>
            {% for type, messages in app.flashes(['info', 'success', 'warning', 'error']) %}
                {% for message in messages %}<p class="alert alert-{{ type }}">{{ message }}</p>{% endfor %}
            {% endfor %}
            TWIG);

        return new Response($template->render());
    }

    /**
     * A Twig page that lists the flashes of all the types.
     */
    public function all(): Response
    {
        $template = $this->twig->createTemplate(<<<'TWIG'
            <h1>All</h1>
            {% for type, messages in app.flashes %}
                {% for message in messages %}<p class="alert alert-{{ type }}">{{ message }}</p>{% endfor %}
            {% endfor %}
            TWIG);

        return new Response($template->render());
    }
}
