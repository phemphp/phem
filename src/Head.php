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

namespace Phem;

/**
 * The `<Head>` tag: the `<title>`, `<meta>` and `<link>` tags of the page. It renders a
 * `<template data-phem-head>` with its tags where it stands, and the document prints the winning
 * tags of all the `<Head>` tags of the page with `{{ head() }}` in its `<head>`. When two tags are
 * duplicates, the deepest tag wins: all the `<title>` tags are duplicates, and two `<meta>` tags
 * with the same `name`, `property`, `http-equiv` or `charset` (see Phem\Rendering\HeadTags).
 */
final class Head
{
    private function __construct()
    {
    }
}
