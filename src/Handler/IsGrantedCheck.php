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

use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Checks one `#[IsGranted]` attribute of Symfony, as its listener does for a controller: the
 * methods of the attribute, its subject, and the exception of a denied access. The caller gives
 * the value of a subject name: an argument of a handler call, a property of a component, or a
 * #[Path] prop of a page (see IsGrantedMiddleware and PageIsGrantedListener).
 */
final class IsGrantedCheck
{
    public function __construct(
        private readonly ?AuthorizationCheckerInterface $authorization = null,
        private readonly ?ExpressionLanguage $expressionLanguage = null,
    ) {
    }

    /**
     * @param \Closure(string): mixed $named the value of a subject name
     * @param string                  $of    what has the attribute, for the errors: `an event handler`
     *
     * @throws AccessDeniedException when the access is denied
     * @throws HttpException         when the access is denied and the attribute has a status code
     */
    public function check(IsGranted $attribute, HandlerContext $context, \Closure $named, string $of): void
    {
        if (null !== $context->request && $attribute->methods && !\in_array($context->request->getMethod(), array_map(strtoupper(...), $attribute->methods), true)) {
            return;
        }

        $authorization = $this->authorization ?? throw new \LogicException(\sprintf('The #[IsGranted] attribute of %s needs the security of Symfony. Try running "composer require symfony/security-bundle".', $of));

        $subject = null;
        if (\is_array($attribute->subject)) {
            foreach ($attribute->subject as $key => $reference) {
                $subject[\is_string($key) ? $key : (string) $reference] = $this->subject($reference, $context, $named);
            }
        } elseif (null !== $attribute->subject) {
            $subject = $this->subject($attribute->subject, $context, $named);
        }

        $decision = new AccessDecision();
        $decision->isGranted = $authorization->isGranted($attribute->attribute, $subject, $decision);
        if ($decision->isGranted) {
            return;
        }

        $message = $attribute->message ?: $decision->getMessage();
        if (null !== $attribute->statusCode) {
            throw HttpException::fromStatusCode($attribute->statusCode, $message, code: $attribute->exceptionCode ?? 0);
        }

        $e = new AccessDeniedException($message, code: $attribute->exceptionCode ?? 403);
        $e->setAttributes([$attribute->attribute]);
        $e->setSubject($subject);
        $e->setAccessDecision($decision);

        throw $e;
    }

    /**
     * @param \Closure(string): mixed $named
     */
    private function subject(string|Expression|\Closure $reference, HandlerContext $context, \Closure $named): mixed
    {
        if (\is_string($reference)) {
            return $named($reference);
        }

        $language = $this->expressionLanguage ?? (class_exists(ExpressionLanguage::class) ? new ExpressionLanguage() : null);

        return $context->evaluate($reference, $language, 'an #[IsGranted] subject');
    }
}
