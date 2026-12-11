<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Live;

use Colorfield\Mastodon\Configuration;
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\OAuth\AccessToken;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;

/**
 * Read-only checks against a real instance, see "Tests" in README.md.
 */
final class LiveInstanceTest extends TestCase
{
    private Configuration $config;

    protected function setUp(): void
    {
        Dotenv::createImmutable(dirname(__DIR__, 2))->safeLoad();
        $this->config = new Configuration('MyMastodonApp', self::env('MASTODON_INSTANCE') ?: 'mastodon.social');
    }

    public function testPublicEndpoints(): void
    {
        $api = new MastodonAPI($this->config);

        self::assertArrayHasKey('version', $api->get('/v2/instance'));
        self::assertLessThanOrEqual(1, count($api->get('/trends/tags', ['limit' => 1])));
    }

    public function testVerifyCredentials(): void
    {
        $bearer = self::env('BEARER');
        if ($bearer === '') {
            self::markTestSkipped('BEARER is not defined.');
        }

        $account = (new MastodonAPI($this->config, new AccessToken($bearer)))->get('/accounts/verify_credentials');

        self::assertNotEmpty($account['username']);
    }

    private static function env(string $name): string
    {
        $value = $_ENV[$name] ?? getenv($name);

        return is_string($value) ? $value : '';
    }
}
