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
use Phem\Test\Internal\FormSubmission;
use PHPUnit\Framework\TestCase;

final class FormSubmissionTest extends TestCase
{
    public function testAFormWithNoMethodSendsAGetToThePageUrl(): void
    {
        $submission = FormSubmission::of(self::form('<form>'), null, [['q', 'Ada']], [], 'https://shop.example/search?old=1');

        self::assertSame('GET', $submission->method);
        self::assertSame('https://shop.example/search?q=Ada', $submission->url);
        self::assertSame([], $submission->parameters);
    }

    public function testAGetReplacesTheQueryOfTheActionAndKeepsTheFragment(): void
    {
        $submission = FormSubmission::of(self::form('<form action="/results?page=2#top">'), null, [['q', 'Marie Curie'], ['tags[]', 'a&b']], [['photo', __FILE__]], 'https://shop.example/');

        self::assertSame('https://shop.example/results?q=Marie+Curie&tags%5B%5D=a%26b&photo=FormSubmissionTest.php#top', $submission->url, 'a GET sends the name of a file');
        self::assertSame([], $submission->files, 'a GET sends no files');
    }

    public function testAPostSendsTheFieldsInTheBodyInThePhpShape(): void
    {
        $submission = FormSubmission::of(self::form('<form method="post" action="/save">'), null, [['tags[]', 'a'], ['tags[]', 'b'], ['user[name]', 'Ada Lovelace'], ['_token', 'x=1&y']], [], '/');

        self::assertSame('POST', $submission->method);
        self::assertSame('/save', $submission->url);
        self::assertSame(['tags' => ['a', 'b'], 'user' => ['name' => 'Ada Lovelace'], '_token' => 'x=1&y'], $submission->parameters);
        self::assertSame(FormSubmission::URLENCODED, $submission->enctype);
    }

    public function testAPostKeepsTheQueryOfTheActionAndTheOriginOfThePage(): void
    {
        $submission = FormSubmission::of(self::form('<form method="post" action="https://other.test/save?next=/home">'), null, [['q', '1']], [], 'https://app.test:8443/form');

        self::assertSame('https://other.test/save?next=/home', $submission->url);
        self::assertSame('https://app.test:8443', $submission->origin, 'the origin of the page that sends the form, not of its action');
        self::assertSame('', FormSubmission::of(self::form('<form method="post">'), null, [], [], '/form')->origin);
    }

    public function testARelativeActionResolvesAgainstThePageUrl(): void
    {
        self::assertSame('https://shop.example/admin/orders?q=1', FormSubmission::of(self::form('<form action="orders">'), null, [['q', '1']], [], 'https://shop.example/admin/home')->url);
        self::assertSame('https://shop.example/admin/home', FormSubmission::of(self::form('<form method="post" action="">'), null, [], [], 'https://shop.example/admin/home')->url);
    }

    public function testTheSubmitterOverridesTheActionMethodAndEnctype(): void
    {
        $form = self::form('<form action="/a" method="get"><button formaction="/b" formmethod="post" formenctype="multipart/form-data">Go</button></form>');
        $submitter = $form->querySelector('button');

        $submission = FormSubmission::of($form, $submitter, [], [['photo', __FILE__, 'chunked']], 'https://shop.example/');

        self::assertSame('POST', $submission->method);
        self::assertSame('https://shop.example/b', $submission->url);
        self::assertSame(FormSubmission::MULTIPART, $submission->enctype);
        self::assertSame([['photo', __FILE__]], $submission->files);
    }

    public function testTheMethodIsCaseInsensitiveAndAnUnknownMethodIsGet(): void
    {
        self::assertSame('POST', FormSubmission::of(self::form('<form method="PoSt">'), null, [], [], '/')->method);
        self::assertSame('GET', FormSubmission::of(self::form('<form method="put">'), null, [], [], '/')->method);
    }

    public function testAMultipartPostSendsTheFiles(): void
    {
        $submission = FormSubmission::of(self::form('<form method="post" enctype="Multipart/Form-Data">'), null, [], [['photo', __FILE__]], '/');

        self::assertSame(FormSubmission::MULTIPART, $submission->enctype);
        self::assertSame([['photo', __FILE__]], $submission->files);
    }

    public function testAUrlencodedPostSendsNoFiles(): void
    {
        $submission = FormSubmission::of(self::form('<form method="post">'), null, [], [['photo', __FILE__]], '/');

        self::assertSame(FormSubmission::URLENCODED, $submission->enctype);
        self::assertSame([], $submission->files);
        self::assertSame(['photo' => 'FormSubmissionTest.php'], $submission->parameters, 'the name of the file goes as the value');
    }

    public function testATextPlainPostSendsEachFieldOnALine(): void
    {
        $submission = FormSubmission::of(self::form('<form method="post" enctype="TEXT/plain">'), null, [['note', "a\nb"], ['tags[]', 'x=y']], [], '/');

        self::assertSame(FormSubmission::TEXT_PLAIN, $submission->enctype);
        self::assertSame("note=a\r\nb\r\ntags[]=x=y\r\n", $submission->content);
        self::assertSame([], $submission->parameters);
    }

    public function testTheLineBreaksGoAsCrlf(): void
    {
        $submission = FormSubmission::of(self::form('<form method="post">'), null, [['note', "a\nb\rc\r\nd"]], [], '/');

        self::assertSame(['note' => "a\r\nb\r\nc\r\nd"], $submission->parameters);
        self::assertSame('/?note=a%0D%0Ab', FormSubmission::of(self::form('<form>'), null, [['note', "a\nb"]], [], '/')->url);
    }

    public function testAnUnknownEnctypeIsUrlencoded(): void
    {
        self::assertSame(FormSubmission::URLENCODED, FormSubmission::of(self::form('<form method="post" enctype="application/json">'), null, [], [], '/')->enctype);
    }

    public function testADialogMethodThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The form has the method "dialog"');

        FormSubmission::of(self::form('<form method="DIALOG">'), null, [], [], '/');
    }

    private static function form(string $html): Element
    {
        $document = HTMLDocument::createFromString('<!DOCTYPE html>'.$html, \LIBXML_NOERROR);

        return $document->querySelector('form') ?? throw new \LogicException('No form.');
    }
}
