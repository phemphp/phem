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

namespace Phem\Tests\Runtime;

use Phem\Stream\HubPublisher;
use Phem\Stream\MemoryPublisher;
use Phem\Stream\SapiPublisher;
use Phem\Stream\StreamUpdate;
use Phem\Tests\Fixtures\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HubPublisherTest extends TestCase
{
    public function testItPostsTheUpdateWithAPublisherToken(): void
    {
        $response = new MockResponse('urn:uuid:1');
        $client = new MockHttpClient($response);

        new HubPublisher($client, 'http://hub/.well-known/mercure', 'key')->publish([[new StreamUpdate(['phem:a', 'phem:*'], '<turbo-stream>', true)]]);

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('http://hub/.well-known/mercure', $response->getRequestUrl());
        self::assertSame('topic=phem%3Aa&topic=phem%3A%2A&data=%3Cturbo-stream%3E&private=on', $response->getRequestOptions()['body']);
        self::assertSame(2.0, $response->getRequestOptions()['timeout'], 'a hub that does not answer does not keep the request');
        self::assertSame(2.0, $response->getRequestOptions()['max_duration']);

        $authorization = array_values(preg_grep('/^Authorization: Bearer /', $response->getRequestOptions()['headers']) ?: [''])[0];
        [$header, $payload, $signature] = explode('.', substr($authorization, \strlen('Authorization: Bearer '))) + ['', '', ''];
        self::assertSame(['alg' => 'HS256', 'typ' => 'at+jwt'], json_decode(base64_decode(strtr($header, '-_', '+/')), true));

        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        self::assertSame('phem', $claims['iss']);
        self::assertSame('http://hub/.well-known/mercure', $claims['aud']);
        self::assertSame([['type' => 'https://mercure.rocks/authorization-detail', 'actions' => ['publish'], 'topics' => [['match' => '*']]]], $claims['authorization_details']);
        self::assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', $header.'.'.$payload, 'key', true)), '+/', '-_'), '='), $signature);
    }

    public function testAnErrorOfTheHubDoesNotFailTheWork(): void
    {
        $logger = new RecordingLogger();
        $client = new MockHttpClient([new MockResponse('', ['http_code' => 401]), new MockResponse('urn:uuid:1')]);

        new HubPublisher($client, 'http://hub/.well-known/mercure', 'key', logger: $logger)->publish([[new StreamUpdate(['phem:a'], 'data'), new StreamUpdate(['phem:b'], 'data')]]);

        self::assertCount(1, $logger->logs);
        self::assertStringStartsWith('error: Phem could not publish the streams to phem:a with the hub at http://hub/.well-known/mercure: ', $logger->logs[0]);
        self::assertSame(2, $client->getRequestsCount());
    }

    public function testTheUpdatesOfAGroupGoAtTheSameTimeAndTheNextGroupAfterThem(): void
    {
        /** @var \ArrayObject<int, string> $steps */
        $steps = new \ArrayObject();
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use ($steps): MockResponse {
            $topic = substr($options['body'], \strlen('topic=phem%3A'), 1);
            $steps[] = 'request '.$topic;

            return new MockResponse((static function () use ($steps, $topic): \Generator {
                $steps[] = 'answer '.$topic;

                yield 'urn:uuid:1';
            })());
        });

        new HubPublisher($client, 'http://hub/.well-known/mercure', 'key')->publish([
            [new StreamUpdate(['phem:a'], 'refresh'), new StreamUpdate(['phem:b'], 'refresh')],
            [new StreamUpdate(['phem:c'], 'toast')],
        ]);

        self::assertSame(['request a', 'request b', 'answer a', 'answer b', 'request c', 'answer c'], $steps->getArrayCopy());
    }

    /**
     * The time of the first requests ends at once.
     */
    public function testAHubThatDoesNotAnswerGetsNoMoreRequests(): void
    {
        $logger = new RecordingLogger();
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('urn:uuid:1'));

        new HubPublisher($client, 'http://hub/.well-known/mercure', 'key', logger: $logger, timeout: 0.0)->publish([
            [new StreamUpdate(['phem:a'], 'refresh')],
            [new StreamUpdate(['phem:b'], 'toast')],
        ]);

        self::assertSame(1, $client->getRequestsCount());
        self::assertSame('error: Phem could not publish the streams to phem:b with the hub at http://hub/.well-known/mercure: The server did not answer in time.', $logger->logs[1]);
    }

    public function testTheCliPublishesWithTheHub(): void
    {
        $request = new MemoryPublisher();
        $cli = new MemoryPublisher();

        new SapiPublisher($request, $cli, 'cli')->publish([[new StreamUpdate(['phem:a'], 'worker')]]);
        new SapiPublisher($request, $cli, 'frankenphp')->publish([[new StreamUpdate(['phem:a'], 'request')]]);

        self::assertSame('worker', $cli->updates()[0]['data']);
        self::assertSame('request', $request->updates()[0]['data']);
    }
}
