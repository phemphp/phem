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
    public const URLENCODED = 'application/x-www-form-urlencoded';

    public const MULTIPART = 'multipart/form-data';

    public const TEXT_PLAIN = 'text/plain';

    /**
     * @param 'GET'|'POST'                      $method
     * @param string                            $origin     the origin of the page that sends the form, or "" when its URL has no host
     * @param array<mixed>                      $parameters the body of a urlencoded or multipart POST, in the shape that PHP gives it ($_POST)
     * @param list<array{0: string, 1: string}> $files      [field name, path] pairs (multipart only)
     * @param string                            $enctype    the encoding of the body of a POST: URLENCODED, MULTIPART or TEXT_PLAIN
     * @param string|null                       $content    the body of a text/plain POST
     */
    private function __construct(
        public string $method,
        public string $url,
        public string $origin,
        public array $parameters = [],
        public array $files = [],
        public string $enctype = self::URLENCODED,
        public ?string $content = null,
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
        $origin = RelativeUrl::origin($from);
        $enctype = 'post' === $method ? self::enctype($form, $submitter) : self::URLENCODED;

        // As the browser: a form that is not multipart sends the name of each file as its value.
        if (self::MULTIPART !== $enctype) {
            foreach ($files as $file) {
                $fields[] = [$file[0], basename($file[1])];
            }
        }

        // As the browser: the line breaks of the names and the values go as CRLF.
        $fields = array_map(static fn (array $f): array => [self::crlf($f[0]), self::crlf($f[1])], $fields);

        if ('post' !== $method) {
            return new self('GET', self::withQuery($url, self::encode($fields)), $origin);
        }

        if (self::TEXT_PLAIN === $enctype) {
            return new self('POST', $url, $origin, enctype: $enctype, content: implode('', array_map(static fn (array $f): string => $f[0].'='.$f[1]."\r\n", $fields)));
        }

        $parameters = [];
        parse_str(implode('&', array_map(static fn (array $f): string => rawurlencode($f[0]).'='.rawurlencode($f[1]), $fields)), $parameters);

        // As the browser: only a multipart form sends the content of its files.
        $pairs = self::MULTIPART === $enctype ? array_map(static fn (array $f): array => [$f[0], $f[1]], $files) : [];

        return new self('POST', $url, $origin, $parameters, $pairs, $enctype);
    }

    /**
     * The encoding of a POST: an unknown `enctype` is urlencoded, as in the browser.
     */
    private static function enctype(Element $form, ?Element $submitter): string
    {
        $enctype = strtolower(trim(self::attribute($form, $submitter, 'enctype') ?? ''));

        return \in_array($enctype, [self::MULTIPART, self::TEXT_PLAIN], true) ? $enctype : self::URLENCODED;
    }

    private static function crlf(string $value): string
    {
        return (string) preg_replace('/\r\n|\r|\n/', "\r\n", $value);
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
