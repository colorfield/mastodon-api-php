<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit;

use Colorfield\Mastodon\Configuration;
use Colorfield\Mastodon\OAuth\Scope;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigurationTest extends TestCase
{
    #[DataProvider('validInstances')]
    public function testInstanceIsNormalizedToABaseUrl(string $instance, string $expected): void
    {
        self::assertSame($expected, (new Configuration('MyApp', $instance))->baseUrl);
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

        new Configuration('MyApp', $instance);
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

    public function testScopesDefaultToReadAndWrite(): void
    {
        self::assertSame(['read', 'write'], (new Configuration('MyApp', 'mastodon.social'))->scopes);
    }

    public function testScopesCanBeEnumCasesOrGranularStrings(): void
    {
        $config = new Configuration(
            'MyApp',
            'mastodon.social',
            scopes: [Scope::Push, 'read:accounts', 'admin:write:email_domain_blocks'],
        );

        self::assertSame(['push', 'read:accounts', 'admin:write:email_domain_blocks'], $config->scopes);
    }

    public function testDuplicateScopesAreRemoved(): void
    {
        $config = new Configuration('MyApp', 'mastodon.social', scopes: [Scope::Read, 'write', 'read']);

        self::assertSame(['read', 'write'], $config->scopes);
    }

    #[DataProvider('invalidScopes')]
    public function testMalformedScopeIsRejected(string $scope): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Configuration('MyApp', 'mastodon.social', scopes: [$scope]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidScopes(): iterable
    {
        yield 'empty' => [''];
        yield 'several scopes in one string' => ['read write'];
        yield 'missing action' => ['read:'];
        yield 'upper case' => ['Read'];
        yield 'trailing new line' => ["read\n"];
    }

    public function testEmptyScopeListIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Configuration('MyApp', 'mastodon.social', scopes: []);
    }

    public function testEmptyClientNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Configuration(' ', 'mastodon.social');
    }
}
