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
 * The request that a browser sends for a form with no `onSubmit` handler: its method, its URL
 * and its body, as the form submission algorithm of HTML makes them.
 *
 * @internal
 */
final readonly class FormSubmission
{
    /**
     * @param 'GET'|'POST'                      $method
     * @param array<mixed>                      $parameters the body of a POST, in the shape that PHP gives it ($_POST)
     * @param list<array{0: string, 1: string}> $files      [field name, path] pairs (multipart only)
     * @param string                            $origin     the origin of the page that sends the form, or "" when its URL has no host
     */
    private function __construct(
        public string $method,
        public string $url,
        public string $origin,
        public array $parameters = [],
        public array $files = [],
        public bool $multipart = false,
    ) {
    }

    /**
     * @param list<array{string, string}>                   $fields [name, value] pairs of the form, with the submitter
     * @param list<array{0: string, 1: string, 2?: string}> $files  [name, path] pairs of the file inputs
     * @param string                                        $from   the URL of the page (the base of a relative action)
     *
     * @throws \LogicException for a form whose method is not a request (`dialog`)
     */
    public static function of(Element $form, ?Element $submitter, array $fields, array $files, string $from): self
    {
        $method = strtolower(trim(self::attribute($form, $submitter, 'method') ?? ''));
        if ('dialog' === $method) {
            throw new \LogicException('The form has the method "dialog": it closes its dialog, and the browser sends no request.');
        }

        $action = trim(self::attribute($form, $submitter, 'action') ?? '');
        $url = RelativeUrl::resolve($from, $action);

        if ('post' !== $method) {
            return new self('GET', self::withQuery($url, self::encode($fields)), RelativeUrl::origin($from));
        }

        $parameters = [];
        parse_str(implode('&', array_map(static fn (array $f): string => rawurlencode($f[0]).'='.rawurlencode($f[1]), $fields)), $parameters);

        // As the browser: only a multipart form sends the content of its files.
        $multipart = 'multipart/form-data' === strtolower(trim(self::attribute($form, $submitter, 'enctype') ?? ''));
        $pairs = $multipart ? array_map(static fn (array $f): array => [$f[0], $f[1]], $files) : [];

        return new self('POST', $url, RelativeUrl::origin($from), $parameters, $pairs, $multipart);
    }

    /**
     * An attribute of the form, or its override on the submitter (`formaction`, `formmethod`,
     * `formenctype`).
     */
    private static function attribute(Element $form, ?Element $submitter, string $name): ?string
    {
        if (null !== $submitter && $submitter->hasAttribute('form'.$name)) {
            return $submitter->getAttribute('form'.$name);
        }

        return $form->getAttribute($name);
    }

    /**
     * The pairs as `application/x-www-form-urlencoded` (spaces as `+`).
     *
     * @param list<array{string, string}> $fields
     */
    private static function encode(array $fields): string
    {
        return implode('&', array_map(static fn (array $f): string => urlencode($f[0]).'='.urlencode($f[1]), $fields));
    }

    /**
     * The URL with a new query: the fields replace the query of the action, and the fragment
     * stays.
     */
    private static function withQuery(string $url, string $query): string
    {
        $hash = strpos($url, '#');
        $fragment = false !== $hash ? substr($url, $hash) : '';
        $url = false !== $hash ? substr($url, 0, $hash) : $url;

        $mark = strpos($url, '?');
        $url = false !== $mark ? substr($url, 0, $mark) : $url;

        return $url.'?'.$query.$fragment;
    }
}
