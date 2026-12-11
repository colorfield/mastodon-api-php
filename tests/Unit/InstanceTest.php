<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit;

use Colorfield\Mastodon\Instance;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstanceTest extends TestCase
{
    #[DataProvider('validInstances')]
    public function testDomainOrUrlIsNormalizedToAUrl(string $instance, string $expected): void
    {
        self::assertSame($expected, (new Instance($instance))->url);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validInstances(): iterable
    {
        yield 'domain' => ['mastodon.social', 'https://mastodon.social'];
        yield 'domain with port' => ['mastodon.example:8443', 'https://mastodon.example:8443'];
        yield 'url' => ['https://mastodon.social', 'https://mastodon.social'];
        yield 'url with trailing slash' => ['https://mastodon.social/', 'https://mastodon.social'];
        yield 'upper case and whitespace' => [' Mastodon.Social ', 'https://mastodon.social'];
        yield 'local development over http' => ['http://localhost:3000', 'http://localhost:3000'];
    }

    #[DataProvider('invalidInstances')]
    public function testInvalidInstanceIsRejected(string $instance): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Instance($instance);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidInstances(): iterable
    {
        yield 'empty' => [''];
        yield 'plain http would expose the credentials' => ['http://mastodon.social'];
        yield 'other protocol' => ['ftp://mastodon.social'];
        yield 'path' => ['mastodon.social/@user'];
        yield 'query' => ['mastodon.social?a=b'];
        yield 'user info hiding the real host' => ['mastodon.social@evil.example'];
        yield 'space' => ['mastodon social'];
    }
}
