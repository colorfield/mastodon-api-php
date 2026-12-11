<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Integration;

use Colorfield\Mastodon\Application;
use Colorfield\Mastodon\Exception\ApiException;
use Colorfield\Mastodon\MastodonOAuth;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\OAuth\AuthorizationRequest;
use Colorfield\Mastodon\Tests\Support\MockServer;
use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;

/**
 * Runs the tests of a class against one mock server, and signs users in.
 */
abstract class MockServerTestCase extends TestCase
{
    private const CALLBACK = 'https://myapp.example/callback';

    protected static MockServer $server;

    public static function setUpBeforeClass(): void
    {
        self::$server = MockServer::start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    /**
     * @param list<string> $scopes
     */
    protected function oAuth(array $scopes = ['read']): MastodonOAuth
    {
        return new MastodonOAuth(self::$server->url, new Application('MyApp', $scopes, self::CALLBACK));
    }

    /**
     * @param list<string> $scopes
     */
    protected function authorize(array $scopes): AccessToken
    {
        $oAuth = $this->oAuth($scopes);
        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);

        return $oAuth->completeAuthorization($credentials, $request, $this->approve($request));
    }

    /**
     * Plays the role of the browser: opens the URL and follows the redirection to the callback.
     *
     * @return array<mixed> Query string of the callback.
     */
    protected function approve(AuthorizationRequest $request): array
    {
        $location = (new Client())->get($request->url, ['allow_redirects' => false])->getHeaderLine('Location');
        self::assertStringStartsWith(self::CALLBACK . '?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }

    protected function assertApiError(int $status, callable $call): void
    {
        try {
            $call();
        } catch (ApiException $e) {
            self::assertSame($status, $e->statusCode, $e->getMessage());

            return;
        }
        self::fail('An ApiException was expected.');
    }
}
