<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Integration;

use Colorfield\Mastodon\File;
use Colorfield\Mastodon\MastodonAPI;

/**
 * Uploads files to a server that decodes the multipart body on its own.
 */
final class MediaUploadTest extends MockServerTestCase
{
    private MastodonAPI $api;

    protected function setUp(): void
    {
        $this->api = new MastodonAPI(self::$server->url, $this->authorize(['write']));
    }

    public function testImageIsAttachedToAStatus(): void
    {
        $path = dirname(__DIR__, 2) . '/documentation/images/mastodon-authorize.png';

        $media = $this->api->post('/v2/media', [
            'file' => File::fromPath($path),
            'description' => 'Autoriser l’application 🐘',
        ]);
        self::assertSame(hash_file('sha256', $path), $media['mock_sha256']);
        self::assertSame('Autoriser l’application 🐘', $media['description']);
        self::assertNotNull($media['url']);

        $status = $this->api->post('/statuses', ['status' => 'Hello', 'media_ids' => [$media['id']]]);
        self::assertIsArray($status['media_attachments']);
        self::assertSame([$media['id']], array_column($status['media_attachments'], 'id'));
    }

    public function testUrlIsNullUntilTheFileIsProcessed(): void
    {
        // Shortest content recognized as audio.
        $wav = 'RIFF' . pack('V', 36) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8) . 'data' . pack('V', 0);

        $media = $this->api->post('/v2/media', ['file' => File::fromContents($wav, 'sound.wav')]);
        self::assertNull($media['url']);
        self::assertIsString($media['id']);

        self::assertNull($this->api->get('/media/' . $media['id'])['url']);
        self::assertNotNull($this->api->get('/media/' . $media['id'])['url']);
    }

    public function testEmptyFileIsRefusedByTheInstance(): void
    {
        $this->assertApiError(
            422,
            fn () => $this->api->post('/v2/media', ['file' => File::fromContents('', 'empty.png')]),
        );
    }
}
