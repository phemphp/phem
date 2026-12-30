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

namespace Phem\Handler;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Checks the `#[IsGranted]` attribute of Symfony on an event handler, as on a controller
 * method: on the handler method, on a closure in `render()`, and on the class of a component
 * for all its handlers. A subject name is an argument of the call, or else a property of the
 * component.
 */
final class IsGrantedMiddleware implements HandlerMiddleware
{
    /**
     * @var array<class-string, list<IsGranted>>
     */
    private array $classes = [];

    public function __construct(
        private readonly IsGrantedCheck $check = new IsGrantedCheck(),
        private readonly ?RequestStack $requests = null,
    ) {
    }

    public function handle(HandlerCall $call, \Closure $next): mixed
    {
        $context = HandlerContext::of($call, $this->requests?->getCurrentRequest());
        $named = fn (string $reference): mixed => $this->subject($reference, $context, $call);

        foreach ([...$this->classAttributes($call, $context), ...$call->attributes(IsGranted::class)] as $attribute) {
            $this->check->check($attribute, $context, $named, 'an event handler');
        }

        return $next();
    }

    /**
     * The `#[IsGranted]` of the class of the component, not of the page of the request:
     * PageIsGrantedListener checks it.
     *
     * @return list<IsGranted>
     */
    private function classAttributes(HandlerCall $call, HandlerContext $context): array
    {
        $class = null !== $call->component ? $call->component::class : $call->function->getClosureScopeClass()?->name;
        if (null === $class || $class === $context->request?->attributes->get('_phem_page')) {
            return [];
        }

        return $this->classes[$class] ??= array_map(
            static fn (\ReflectionAttribute $a): IsGranted => $a->newInstance(),
            new \ReflectionClass($class)->getAttributes(IsGranted::class, \ReflectionAttribute::IS_INSTANCEOF),
        );
    }

    private function subject(string $reference, HandlerContext $context, HandlerCall $call): mixed
    {
        if (\array_key_exists($reference, $context->arguments)) {
            return $context->arguments[$reference];
        }

        // A parameter that the call doesn't give gets its value after the check: the property
        // with its name is another value, so the voter would check another object.
        foreach ($call->parameters() as $parameter) {
            if ($parameter->getName() === $reference) {
                throw new \RuntimeException(\sprintf('The subject "%s" of the #[IsGranted] attribute of an event handler is a parameter that the call in the markup doesn\'t give. Pass it in the markup (`delete(%s)`): Phem checks the access before it resolves the other arguments.', $reference, $reference));
            }
        }

        $component = $context->component;
        if (null === $component || !property_exists($component, $reference)) {
            throw new \RuntimeException(\sprintf('Could not find the subject "%s" for the #[IsGranted] attribute of an event handler. Pass it to the handler in the markup (`delete(%s)` for a "$%s" parameter), or add a "$%s" property to %s.', $reference, $reference, $reference, $reference, null !== $component ? '"'.$component::class.'"' : 'the component'));
        }

        return \Closure::bind(fn (): mixed => $this->{$reference}, $component, $component::class)();
    }
}
