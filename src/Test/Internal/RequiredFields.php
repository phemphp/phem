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

namespace Phem\Test\Internal;

use Dom\Element;

/**
 * The `required` check of the browser before it sends a form with no `onSubmit` handler: a
 * required field with no value blocks the submit, unless the form has `novalidate` or the
 * submitter has `formnovalidate`. The other constraints (`pattern`, `minlength`, `type="email"`)
 * are not checked.
 *
 * @internal
 */
final class RequiredFields
{
    private const NOT_VALIDATED = ['hidden', 'submit', 'image', 'reset', 'button', 'range', 'color'];

    /**
     * The first required field with no value, or null when the browser sends the form.
     *
     * @param list<Element>             $controls the inputs, selects and textareas of the form, in tree order
     * @param \Closure(Element): string $value    the value of a field
     * @param \Closure(Element): bool   $hasFiles whether a file input has files
     */
    public static function firstMissing(Element $form, ?Element $submitter, array $controls, \Closure $value, \Closure $hasFiles): ?Element
    {
        if ($form->hasAttribute('novalidate') || (null !== $submitter && $submitter->hasAttribute('formnovalidate'))) {
            return null;
        }

        foreach ($controls as $control) {
            if (!$control->hasAttribute('required') || self::isNotValidated($control)) {
                continue;
            }

            $type = 'input' === $control->localName ? strtolower($control->getAttribute('type') ?? 'text') : $control->localName;
            $missing = match ($type) {
                'checkbox' => !$control->hasAttribute('checked'),
                'radio' => !self::hasCheckedRadio($controls, (string) $control->getAttribute('name')),
                'file' => !$hasFiles($control),
                default => '' === $value($control),
            };

            if ($missing) {
                return $control;
            }
        }

        return null;
    }

    /**
     * A field that the browser does not check: disabled, read-only, or of a type with no value
     * to give.
     */
    private static function isNotValidated(Element $control): bool
    {
        if ($control->hasAttribute('disabled') || null !== $control->closest('fieldset[disabled]')) {
            return true;
        }

        if ('select' === $control->localName) {
            return false;
        }

        return $control->hasAttribute('readonly') || ('input' === $control->localName && \in_array(strtolower($control->getAttribute('type') ?? 'text'), self::NOT_VALIDATED, true));
    }

    /**
     * Whether a radio of the group is checked: a required radio needs one of its group.
     *
     * @param list<Element> $controls
     */
    private static function hasCheckedRadio(array $controls, string $name): bool
    {
        foreach ($controls as $control) {
            if ('input' === $control->localName && 'radio' === strtolower($control->getAttribute('type') ?? '') && $name === $control->getAttribute('name') && $control->hasAttribute('checked')) {
                return true;
            }
        }

        return false;
    }
}
