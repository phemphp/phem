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

namespace Phem\Ui;

use Phem\Html;
use Tempest\Highlight\Highlighter;

/**
 * The lines of a code for a CodeBlock, with the colors of its language. The `tempest/highlight`
 * package finds the tokens, on the server.
 */
final class CodeLines
{
    /** Goes into the markers of tempest/highlight. It is a private use character of Unicode. */
    private const string GUARD = "\u{E000}";

    /** The characters that tempest/highlight keeps for itself and removes from a code, for example of a comment `// ❶`. */
    private const array RESERVED = ['❶' => "\u{E001}", '❷' => "\u{E002}", '❸' => "\u{E003}", '❹' => "\u{E004}", '❿' => "\u{E005}"];

    /** The highlighter of an app that has no service for it. */
    private static ?Highlighter $default = null;

    /** The code with `\n` at the end of its lines, and with no line break after the last one. */
    public static function normalize(string $code): string
    {
        $code = str_replace(["\r\n", "\r"], "\n", $code);

        return str_ends_with($code, "\n") ? substr($code, 0, -1) : $code;
    }

    /**
     * The lines of a normalized code. With no language, or with a language that the highlighter does
     * not know, the lines have no colors.
     *
     * @return list<string|Html>
     */
    public static function of(string $code, ?string $language = null, ?Highlighter $highlighter = null): array
    {
        if (null === $language) {
            return explode("\n", $code);
        }

        if (!class_exists(Highlighter::class)) {
            throw new \LogicException('The "language" prop of a CodeBlockContent needs the tempest/highlight package. Try running "composer require tempest/highlight".');
        }

        // The highlighter reads markers in the code (`{+ added +}`, `{:class: text :}`) and removes
        // them. A code block shows the code as it is, so the guard breaks each marker.
        $guarded = strtr(preg_replace('/\{(?=[_*~+:-])/', '{'.self::GUARD, $code) ?? $code, self::RESERVED);
        $html = ($highlighter ?? self::$default ??= new Highlighter())->parse($guarded, $language);
        $html = strtr($html, [self::GUARD => '', ...array_flip(self::RESERVED)]);

        return self::split($html, $code) ?? explode("\n", $code);
    }

    /**
     * The lines of the HTML of the highlighter: a token on two lines (a comment) becomes one token on
     * each line. Null when the HTML is not the text of the code in `<span>` tags.
     *
     * @return ?list<Html>
     */
    private static function split(string $html, string $code): ?array
    {
        $parts = preg_split('~(<span(?: [^<>]*)?>|</span>|\n)~', $html, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY);
        $lines = [''];
        $text = '';
        $open = [];

        foreach ($parts ?: [] as $part) {
            $last = array_key_last($lines);

            if ("\n" === $part) {
                $lines[$last] .= str_repeat('</span>', \count($open));
                $lines[] = implode('', $open);
                $text .= "\n";
            } elseif ('</span>' === $part) {
                if (null === array_pop($open)) {
                    return null;
                }

                $lines[$last] .= $part;
            } elseif (str_starts_with($part, '<span')) {
                $open[] = $part;
                $lines[$last] .= $part;
            } elseif (str_contains($part, '<')) {
                return null;
            } else {
                $lines[$last] .= $part;
                $text .= html_entity_decode($part, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            }
        }

        if ([] !== $open || $text !== $code) {
            return null;
        }

        return array_map(static fn (string $line): Html => new Html($line), $lines);
    }
}
