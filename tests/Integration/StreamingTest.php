<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Integration;

use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\Tests\Support\MockServer;

/**
 * Streams from another host than the instance, like mastodon.social.
 */
final class StreamingTest extends MockServerTestCase
{
    private static MockServer $streaming;

    public static function setUpBeforeClass(): void
    {
        self::$streaming = MockServer::start();
        self::$server = MockServer::start(self::$streaming);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        self::$streaming->stop();
    }

    public function testEventsAreReceivedWhileTheConnectionIsOpen(): void
    {
        $api = new MastodonAPI(self::$server->url, $this->authorize(['read', 'write']));

        $received = [];
        foreach ($api->stream('/streaming/user') as $event) {
            $received[] = $event->name;
            if ($event->name === 'filters_changed') {
                // The server waits for this status: it would never come if events were read at the end.
                $api->post('/statuses', ['status' => 'Posted while listening']);
            }
            if ($event->name === 'update') {
                self::assertIsArray($event->payload);
                self::assertSame('<p>Posted while listening</p>', $event->payload['content']);
            }
        }

        self::assertSame(['filters_changed', 'update'], $received);
    }

    public function testStreamingRequiresAToken(): void
    {
        $api = new MastodonAPI(self::$server->url);

        $this->assertApiError(401, static fn () => $api->stream('/streaming/user'));
    }
}
