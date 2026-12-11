<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit;

use Colorfield\Mastodon\Application;
use Colorfield\Mastodon\OAuth\Scope;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testItDescribesTheApplication(): void
    {
        $application = new Application(
            'MyApp',
            redirectUri: 'https://myapp.example/callback',
            website: 'https://myapp.example',
        );

        self::assertSame('MyApp', $application->name);
        self::assertSame('https://myapp.example/callback', $application->redirectUri);
        self::assertSame('https://myapp.example', $application->website);
    }

    public function testItIsOutOfBandWithoutWebsiteByDefault(): void
    {
        $application = new Application('MyApp');

        self::assertSame('urn:ietf:wg:oauth:2.0:oob', $application->redirectUri);
        self::assertSame(Application::OUT_OF_BAND_URI, $application->redirectUri);
        self::assertNull($application->website);
    }

    public function testScopesDefaultToReadAndWrite(): void
    {
        self::assertSame(['read', 'write'], (new Application('MyApp'))->scopes);
    }

    public function testScopesCanBeEnumCasesOrGranularStrings(): void
    {
        $application = new Application(
            'MyApp',
            scopes: [Scope::Push, 'read:accounts', 'admin:write:email_domain_blocks'],
        );

        self::assertSame(['push', 'read:accounts', 'admin:write:email_domain_blocks'], $application->scopes);
    }

    public function testDuplicateScopesAreRemoved(): void
    {
        $application = new Application('MyApp', scopes: [Scope::Read, 'write', 'read']);

        self::assertSame(['read', 'write'], $application->scopes);
    }

    #[DataProvider('invalidScopes')]
    public function testMalformedScopeIsRejected(string $scope): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Application('MyApp', scopes: [$scope]);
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

        new Application('MyApp', scopes: []);
    }

    public function testEmptyNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Application(' ');
    }
}
