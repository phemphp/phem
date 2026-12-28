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

namespace Phem\EventListener;

use Phem\Controller\EventController;
use Phem\Handler\HandlerContext;
use Phem\Handler\IsGrantedCheck;
use Phem\Http\EventResponse;
use Phem\Http\HeaderValues;
use Phem\Http\RouteValues;
use Phem\Metadata\ComponentMetadata;
use Phem\Path\PathResolver;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Phem\Upload\UploadController;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Checks the `#[IsGranted]` attribute of a page component (a class or a function) for all the
 * requests of the page: its render, its events and its uploads. A subject name is a #[Path] or
 * #[Header] prop of the page (the parameter of a function page), with the value that the page
 * gets: the entity of `{key:project}`, not the `key`. Else it is an argument of the controller
 * (`request`) or a request attribute, as for a controller. An Expression or a Closure gets the #[Path] and
 * #[Header] props and the arguments of the controller as `args`.
 *
 * PageAttributesListener gives the other attributes of the page to the controller, not this one:
 * the controller of the page has no argument with the name of a #[Path] prop.
 */
final class PageIsGrantedListener
{
    /**
     * @var array<string, list<IsGranted>>
     */
    private array $attributes = [];

    public function __construct(
        private readonly IsGrantedCheck $check = new IsGrantedCheck(),
        private readonly PathResolver $paths = new PathResolver(),
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly HeaderValues $headers = new HeaderValues(),
    ) {
    }

    /**
     * @throws NotFoundHttpException when a #[Path] prop gets no value (for example no entity), except for an event
     */
    public function onKernelControllerArguments(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();
        $page = $request->attributes->get('_phem_page');
        if (!\is_string($page) || '' === $page) {
            return;
        }

        $attributes = $this->attributesOf($page);
        if ([] === $attributes) {
            return;
        }

        // The entities of the route values only load for a subject.
        $props = [];
        if (array_any($attributes, static fn (IsGranted $a): bool => null !== $a->subject)) {
            $props = $this->props($page, $request);
            if (null === $props) {
                // No check and no handler: the browser loads the page again, and gets the 404.
                $event->setController(static fn (): JsonResponse => EventResponse::reload());

                return;
            }
        }

        $context = new HandlerContext($props + $event->getNamedArguments(), $request, null);
        $named = fn (string $reference): mixed => $this->subject($reference, $page, $context);

        foreach ($attributes as $attribute) {
            $this->check->check($attribute, $context, $named, 'a page');
        }
    }

    /**
     * The #[Path] and #[Header] props of the page, as the page renderer resolves them. Null for an
     * event when a prop gets no value (for example the entity was deleted): the event answers 409
     * in place of its controller, and the browser loads the page again to show its 404.
     *
     * @return array<string, mixed>|null
     *
     * @throws NotFoundHttpException when a #[Path] prop gets no value, for the other requests
     */
    private function props(string $page, Request $request): ?array
    {
        $values = array_intersect_key(RouteValues::fromRequest($request), $this->metadata->pathProps($page));

        try {
            return $this->paths->resolve($page, $values) + $this->headers->resolve($page, $request);
        } catch (\UnexpectedValueException $e) {
            // An upload runs before the checks of the state: it gets the 404.
            if ($request->headers->has(EventController::HEADER) && !$request->headers->has(UploadController::HEADER)) {
                return null;
            }

            throw new NotFoundHttpException($e->getMessage(), $e);
        }
    }

    private function subject(string $reference, string $page, HandlerContext $context): mixed
    {
        if (\array_key_exists($reference, $context->arguments)) {
            return $context->arguments[$reference];
        }

        if (null !== $context->request && $context->request->attributes->has($reference)) {
            return $context->request->attributes->get($reference);
        }

        throw new \RuntimeException(\sprintf('Could not find the subject "%s" for the #[IsGranted] attribute of the page "%s". Add a #[Path] or #[Header] property "$%s" to the page (a "$%s" parameter to a function page): the subject of a page is a route value, a header, an argument of the controller or a request attribute, and the other properties of the page get their values after the check.', $reference, $page, $reference, $reference));
    }

    /**
     * @return list<IsGranted>
     */
    private function attributesOf(string $page): array
    {
        if (isset($this->attributes[$page])) {
            return $this->attributes[$page];
        }

        $reflection = match (true) {
            class_exists($page) => new \ReflectionClass($page),
            \function_exists($page) => new \ReflectionFunction($page),
            default => null,
        };

        return $this->attributes[$page] = array_map(
            static fn (\ReflectionAttribute $a): IsGranted => $a->newInstance(),
            $reflection?->getAttributes(IsGranted::class, \ReflectionAttribute::IS_INSTANCEOF) ?? [],
        );
    }
}
