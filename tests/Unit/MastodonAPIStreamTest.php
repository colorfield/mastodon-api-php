<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit;

use Colorfield\Mastodon\Exception\ApiException;
use Colorfield\Mastodon\Exception\TransportException;
use Colorfield\Mastodon\Exception\UnexpectedResponseException;
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\StreamEvent;
use Colorfield\Mastodon\Tests\Support\FakeMastodon;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MastodonAPIStreamTest extends TestCase
{
    private FakeMastodon $mastodon;

    private MastodonAPI $api;

    protected function setUp(): void
    {
        $this->mastodon = new FakeMastodon();
        $this->api = new MastodonAPI('mastodon.social', new AccessToken('s3cret'), $this->mastodon->client);
    }

    public function testStreamIsReadFromTheHostGivenByTheInstance(): void
    {
        $this->instanceStreamsFrom('wss://streaming.mastodon.social');
        $this->mastodon->willReturnEvents('');

        iterator_to_array($this->api->stream('/streaming/hashtag', ['tag' => 'php']));

        self::assertSame(
            [
                'https://mastodon.social/api/v2/instance',
                'https://streaming.mastodon.social/api/v1/streaming/hashtag?tag=php',
            ],
            $this->mastodon->requestedUrls(),
        );
        self::assertSame('Bearer s3cret', $this->mastodon->lastRequest()->getHeaderLine('Authorization'));
        self::assertSame('text/event-stream', $this->mastodon->lastRequest()->getHeaderLine('Accept'));
    }

    public function testStreamIsReadFromTheInstanceWhenItGivesNoHost(): void
    {
        $this->mastodon->willReturnJson(['domain' => 'mastodon.social'])->willReturnEvents('');

        $this->api->stream('/streaming/user');

        self::assertSame(
            'https://mastodon.social/api/v1/streaming/user',
            (string) $this->mastodon->lastRequest()->getUri(),
        );
    }

    #[DataProvider('unsafeHosts')]
    public function testTokenIsNotSentToAnUnsafeHost(string $url): void
    {
        $this->instanceStreamsFrom($url);

        try {
            $this->api->stream('/streaming/user');
            self::fail('An UnexpectedResponseException was expected.');
        } catch (UnexpectedResponseException) {
            self::assertSame(1, $this->mastodon->requestCount());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeHosts(): iterable
    {
        yield 'not encrypted' => ['ws://streaming.mastodon.social'];
        yield 'not a url' => ['wss://'];
        yield 'user info' => ['wss://mastodon.social@evil.example'];
    }

    /**
     * @param list<StreamEvent> $expected
     */
    #[DataProvider('bodies')]
    public function testEventsAreDecoded(string $body, array $expected): void
    {
        $this->instanceStreamsFrom('wss://streaming.mastodon.social');
        $this->mastodon->willReturnEvents($body);

        self::assertEquals($expected, iterator_to_array($this->api->stream('/streaming/user'), false));
    }

    /**
     * @return iterable<string, array{string, list<StreamEvent>}>
     */
    public static function bodies(): iterable
    {
        yield 'json payload' => [
            "event: update\ndata: {\"id\":\"1\",\"content\":\"<p>Où ? 🐘</p>\"}\n\n",
            [new StreamEvent('update', ['id' => '1', 'content' => '<p>Où ? 🐘</p>'])],
        ];
        yield 'an id stays a string' => [
            "event: delete\ndata: 107214471804101576\n\n",
            [new StreamEvent('delete', '107214471804101576')],
        ];
        yield 'undefined payload' => [
            "event: filters_changed\ndata: undefined\n\n",
            [new StreamEvent('filters_changed', null)],
        ];
        yield 'no payload' => [
            "event: notifications_merged\n\n",
            [new StreamEvent('notifications_merged', null)],
        ];
        yield 'heartbeats are ignored' => [
            ":)\n:thump\n\n:thump\nevent: delete\n:thump\ndata: 1\n\n:thump\n",
            [new StreamEvent('delete', '1')],
        ];
        yield 'several events' => [
            "event: delete\ndata: 1\n\nevent: delete\ndata: 2\n\n",
            [new StreamEvent('delete', '1'), new StreamEvent('delete', '2')],
        ];
        yield 'payload on several lines' => [
            "event: update\ndata: {\"id\":\ndata: \"1\"}\n\n",
            [new StreamEvent('update', ['id' => '1'])],
        ];
        yield 'windows line endings and no space' => [
            "event:delete\r\ndata:1\r\n\r\n",
            [new StreamEvent('delete', '1')],
        ];
        yield 'an event cut by the end of the connection is dropped' => [
            "event: delete\ndata: 1\n\nevent: delete\ndata: 10721447",
            [new StreamEvent('delete', '1')],
        ];
        $content = str_repeat('é', 20_000);
        yield 'payload larger than a read' => [
            "event: update\ndata: {\"content\":\"$content\"}\n\n",
            [new StreamEvent('update', ['content' => $content])],
        ];
    }

    public function testErrorIsReportedBeforeReadingTheEvents(): void
    {
        $this->instanceStreamsFrom('wss://streaming.mastodon.social');
        $this->mastodon->willReturnJson(['error' => 'Missing access token'], 401);

        try {
            $this->api->stream('/streaming/public');
            self::fail('An ApiException was expected.');
        } catch (ApiException $e) {
            self::assertSame(401, $e->statusCode);
            self::assertSame(['error' => 'Missing access token'], $e->payload);
        }
    }

    public function testResponseThatIsNotAStreamIsReported(): void
    {
        $this->instanceStreamsFrom('wss://streaming.mastodon.social');
        $this->mastodon->willReturn('<html></html>');

        $this->expectException(UnexpectedResponseException::class);

        $this->api->stream('/streaming/user');
    }

    public function testSilentConnectionIsReported(): void
    {
        $this->instanceStreamsFrom('wss://streaming.mastodon.social');
        $this->mastodon->willReturnEvents(FnStream::decorate(Utils::streamFor(''), [
            'read' => static fn (): string => '',
            'eof' => static fn (): bool => false,
            'getMetadata' => static fn (?string $key = null): mixed => $key === 'timed_out' ? true : null,
        ]));

        $events = $this->api->stream('/streaming/user');
        $this->expectException(TransportException::class);

        iterator_to_array($events);
    }

    /**
     * With PHP 8.2, a read that asks for more than what was received waits for the next packet, even if an
     * event is already there.
     */
    public function testAReceivedEventDoesNotWaitForTheNextOne(): void
    {
        $this->instanceStreamsFrom('wss://streaming.mastodon.social');
        $received = "event: delete\ndata: 1\n\n";
        $this->mastodon->willReturnEvents(FnStream::decorate(Utils::streamFor(''), [
            'eof' => static fn (): bool => false,
            'getMetadata' => static function (?string $key = null) use (&$received): mixed {
                return $key === 'unread_bytes' ? strlen($received) : null;
            },
            'read' => static function (int $length) use (&$received): string {
                if ($length > strlen($received)) {
                    throw new LogicException('This read would wait for the next packet.');
                }
                $chunk = substr($received, 0, $length);
                $received = substr($received, $length);

                return $chunk;
            },
        ]));

        self::assertEquals(new StreamEvent('delete', '1'), $this->api->stream('/streaming/user')->current());
    }

    private function instanceStreamsFrom(string $url): void
    {
        $this->mastodon->willReturnJson([
            'domain' => 'mastodon.social',
            'configuration' => ['urls' => ['streaming' => $url, 'status' => 'https://status.mastodon.social']],
        ]);
    }
}
