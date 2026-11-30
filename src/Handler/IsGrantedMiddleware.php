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

use Phem\Event;
use Phem\Reply;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Checks the `#[IsGranted]` attribute of Symfony on an event handler, as on a controller
 * method: on the handler method, on a closure in `render()`, and on the class of a component
 * for all its handlers.
 */
final class IsGrantedMiddleware implements HandlerCallMiddleware
{
    /**
     * @var array<class-string, list<IsGranted>>
     */
    private array $classes = [];

    public function __construct(
        private readonly ?AuthorizationCheckerInterface $authorization = null,
        private readonly ?ExpressionLanguage $expressionLanguage = null,
        private readonly ?RequestStack $requests = null,
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
    ) {
    }

    public function handle(\Closure $handler, Event $event, Reply $reply, \Closure $next): mixed
    {
        return $this->handleCall($handler, [], $event, $reply, $next);
    }

    public function handleCall(\Closure $handler, array $arguments, Event $event, Reply $reply, \Closure $next): mixed
    {
        $context = HandlerContext::of($handler, $arguments, $this->requests?->getCurrentRequest());
        $attributes = [...$this->classAttributes($handler, $context), ...$this->attributes->of($handler, IsGranted::class)];

        foreach ($attributes as $attribute) {
            if (null !== $context->request && $attribute->methods && !\in_array($context->request->getMethod(), array_map(strtoupper(...), $attribute->methods), true)) {
                continue;
            }

            $this->check($attribute, $context, $handler);
        }

        return $next();
    }

    /**
     * The `#[IsGranted]` of the class of the component, not of the page of the request:
     * PageAttributesListener checks it.
     *
     * @return list<IsGranted>
     */
    private function classAttributes(\Closure $handler, HandlerContext $context): array
    {
        $class = null !== $context->component ? $context->component::class : new \ReflectionFunction($handler)->getClosureScopeClass()?->name;
        if (null === $class || $class === $context->request?->attributes->get('_phem_page')) {
            return [];
        }

        return $this->classes[$class] ??= array_map(
            static fn (\ReflectionAttribute $a): IsGranted => $a->newInstance(),
            new \ReflectionClass($class)->getAttributes(IsGranted::class, \ReflectionAttribute::IS_INSTANCEOF),
        );
    }

    private function check(IsGranted $attribute, HandlerContext $context, \Closure $handler): void
    {
        $authorization = $this->authorization ?? throw new \LogicException('The #[IsGranted] attribute of an event handler needs the security of Symfony. Try running "composer require symfony/security-bundle".');

        $subject = null;
        if (\is_array($attribute->subject)) {
            foreach ($attribute->subject as $key => $reference) {
                $subject[\is_string($key) ? $key : (string) $reference] = $this->subject($reference, $context, $handler);
            }
        } elseif (null !== $attribute->subject) {
            $subject = $this->subject($attribute->subject, $context, $handler);
        }

        $decision = new AccessDecision();
        $decision->isGranted = $authorization->isGranted($attribute->attribute, $subject, $decision);
        if ($decision->isGranted) {
            return;
        }

        $message = $attribute->message ?: $decision->getMessage();
        if (null !== $attribute->statusCode) {
            throw new HttpException($attribute->statusCode, $message, code: $attribute->exceptionCode ?? 0);
        }

        $e = new AccessDeniedException($message, code: $attribute->exceptionCode ?? 403);
        $e->setAttributes([$attribute->attribute]);
        $e->setSubject($subject);
        $e->setAccessDecision($decision);

        throw $e;
    }

    private function subject(string|Expression|\Closure $reference, HandlerContext $context, \Closure $handler): mixed
    {
        if (!\is_string($reference)) {
            $language = $this->expressionLanguage ?? (class_exists(ExpressionLanguage::class) ? new ExpressionLanguage() : null);

            return $context->evaluate($reference, $language, 'an #[IsGranted] subject');
        }

        if (\array_key_exists($reference, $context->arguments)) {
            return $context->arguments[$reference];
        }

        // A parameter that the call doesn't give gets its value after the check: the property
        // with its name is another value, so the voter would check another object.
        foreach (new \ReflectionFunction($handler)->getParameters() as $parameter) {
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
