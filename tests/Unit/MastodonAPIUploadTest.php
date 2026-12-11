<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit;

use Colorfield\Mastodon\File;
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\Tests\Support\FakeMastodon;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MastodonAPIUploadTest extends TestCase
{
    private FakeMastodon $mastodon;

    private MastodonAPI $api;

    private string $path;

    protected function setUp(): void
    {
        $this->mastodon = (new FakeMastodon())->willReturnJson(['id' => '1']);
        $this->api = new MastodonAPI('mastodon.social', new AccessToken('s3cret'), $this->mastodon->client);
        $this->path = sys_get_temp_dir() . '/mastodon-' . bin2hex(random_bytes(8)) . '.png';
        file_put_contents($this->path, "\x89PNG\r\n\x00\xFF");
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testAFileIsSentAsMultipart(): void
    {
        self::assertSame(['id' => '1'], $this->api->post('/v2/media', ['file' => File::fromPath($this->path)]));

        $request = $this->mastodon->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://mastodon.social/api/v2/media', (string) $request->getUri());
        self::assertSame('Bearer s3cret', $request->getHeaderLine('Authorization'));
        self::assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));
        $part = $this->parts()[0];
        self::assertSame('file', $part['name']);
        self::assertSame(basename($this->path), $part['filename']);
        self::assertSame('image/png', $part['type']);
        self::assertSame("\x89PNG\r\n\x00\xFF", $part['content']);
    }

    public function testOtherParametersAreFieldsNextToTheFile(): void
    {
        $this->api->post('/v2/media', [
            'description' => 'Éléphant & co = 100%',
            'focus' => '-0.5,0.5',
            'file' => File::fromPath($this->path),
            'flag' => true,
            'list' => ['a', 'b'],
            'fields' => [['name' => 'x', 'value' => '1'], ['name' => 'y', 'value' => '2']],
        ]);

        $fields = array_filter($this->parts(), static fn (array $part): bool => $part['filename'] === null);
        self::assertSame(
            [
                ['description', 'Éléphant & co = 100%'],
                ['focus', '-0.5,0.5'],
                ['flag', 'true'],
                ['list[]', 'a'],
                ['list[]', 'b'],
                // Rails starts a new object when a key is repeated.
                ['fields[][name]', 'x'],
                ['fields[][value]', '1'],
                ['fields[][name]', 'y'],
                ['fields[][value]', '2'],
            ],
            array_values(array_map(static fn (array $part): array => [$part['name'], $part['content']], $fields)),
        );
    }

    public function testSeveralFilesCanBeSent(): void
    {
        $this->api->patch('/accounts/update_credentials', [
            'avatar' => File::fromPath($this->path),
            'header' => File::fromContents('GIF89a', 'header.gif'),
        ]);

        self::assertSame('PATCH', $this->mastodon->lastRequest()->getMethod());
        self::assertSame(['avatar', 'header'], array_column($this->parts(), 'name'));
    }

    public function testFileCanBeMadeFromContents(): void
    {
        $this->api->post('/v2/media', ['file' => File::fromContents('GIF89a', 'chart.gif')]);

        self::assertSame(
            [['name' => 'file', 'filename' => 'chart.gif', 'type' => 'image/gif', 'content' => 'GIF89a']],
            $this->parts(),
        );
    }

    public function testFileCanBeRenamed(): void
    {
        $this->api->post('/v2/media', ['file' => File::fromPath($this->path, 'elephant.jpg')]);

        self::assertSame('elephant.jpg', $this->parts()[0]['filename']);
        self::assertSame('image/jpeg', $this->parts()[0]['type']);
    }

    public function testMissingFileIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        File::fromPath('/does/not/exist.png');
    }

    public function testDirectoryIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        File::fromPath(sys_get_temp_dir());
    }

    public function testFileIsRejectedInAQueryString(): void
    {
        try {
            $this->api->get('/media', ['file' => File::fromPath($this->path)]);
            self::fail('An InvalidArgumentException was expected.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $this->mastodon->requestCount());
        }
    }

    public function testNestedFileIsRejectedInsteadOfBeingSentAsAnEmptyObject(): void
    {
        try {
            $this->api->post('/v2/media', ['files' => [File::fromPath($this->path)]]);
            self::fail('An InvalidArgumentException was expected.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $this->mastodon->requestCount());
        }
    }

    /**
     * @return list<array{name: string, filename: string|null, type: string|null, content: string}>
     */
    private function parts(): array
    {
        $request = $this->mastodon->lastRequest();
        $boundary = explode('boundary=', $request->getHeaderLine('Content-Type'))[1];
        $parts = [];
        foreach (array_slice(explode('--' . trim($boundary, '"'), (string) $request->getBody()), 1, -1) as $part) {
            [$headers, $content] = explode("\r\n\r\n", $part, 2);
            preg_match('/ name="([^"]*)"/', $headers, $name);
            preg_match('/ filename="([^"]*)"/', $headers, $filename);
            preg_match('/Content-Type: (\S+)/i', $headers, $type);
            $parts[] = [
                'name' => $name[1] ?? '',
                'filename' => $filename[1] ?? null,
                'type' => $type[1] ?? null,
                'content' => substr($content, 0, -2),
            ];
        }

        return $parts;
    }
}
