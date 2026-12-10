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

namespace Phem\Tests\Test\Internal;

use Dom\Element;
use Dom\HTMLDocument;
use Phem\Test\Internal\RequiredFields;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequiredFieldsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function forms(): iterable
    {
        yield 'an empty text field' => ['<form><input name="a" required></form>', 'a'];
        yield 'a text field with a value' => ['<form><input name="a" value="x" required></form>', null];
        yield 'an unchecked radio group' => ['<form><input type="radio" name="r" value="1" required><input type="radio" name="r" value="2"></form>', 'r'];
        yield 'a radio group with a checked radio' => ['<form><input type="radio" name="r" value="1" required><input type="radio" name="r" value="2" checked></form>', null];
        yield 'a select on its placeholder' => ['<form><select name="s" required><option value="">Pick</option><option>A</option></select></form>', 's'];
        yield 'a select on an option' => ['<form><select name="s" required><option value="">Pick</option><option selected>A</option></select></form>', null];
        yield 'an empty textarea' => ['<form><textarea name="t" required></textarea></form>', 't'];
        yield 'a file input with no files' => ['<form><input type="file" name="f" required></form>', 'f'];
        yield 'a file input with files' => ['<form><input type="file" name="f" id="has-files" required></form>', null];
        yield 'a disabled field' => ['<form><input name="a" required disabled></form>', null];
        yield 'a field in a disabled fieldset' => ['<form><fieldset disabled><input name="a" required></fieldset></form>', null];
        yield 'a readonly field' => ['<form><input name="a" required readonly></form>', null];
        yield 'a form with novalidate' => ['<form novalidate><input name="a" required></form>', null];
        yield 'a submitter with formnovalidate' => ['<form><input name="a" required><button formnovalidate>Go</button></form>', null];
    }

    #[DataProvider('forms')]
    public function testTheFirstRequiredFieldWithNoValue(string $html, ?string $missing): void
    {
        $document = HTMLDocument::createFromString('<!DOCTYPE html>'.$html, \LIBXML_NOERROR);
        $form = $document->querySelector('form');
        \assert($form instanceof Element);

        $controls = iterator_to_array($form->querySelectorAll('input, select, textarea'), false);
        $value = static fn (Element $e): string => match ($e->localName) {
            'textarea' => $e->textContent ?? '',
            'select' => self::optionValue($e->querySelector('option[selected]') ?? $e->querySelector('option')),
            default => $e->getAttribute('value') ?? '',
        };

        $field = RequiredFields::firstMissing($form, $form->querySelector('button'), $controls, $value, static fn (Element $e): bool => 'has-files' === $e->id);

        self::assertSame($missing, $field?->getAttribute('name'));
    }

    /**
     * The value of an option: its `value`, or its text.
     */
    private static function optionValue(?Element $option): string
    {
        return $option?->getAttribute('value') ?? $option?->textContent ?? '';
    }
}
