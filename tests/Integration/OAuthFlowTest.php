<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Integration;

use Colorfield\Mastodon\Configuration;
use Colorfield\Mastodon\Exception\ApiException;
use Colorfield\Mastodon\Exception\TransportException;
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\MastodonOAuth;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\OAuth\AuthorizationRequest;
use Colorfield\Mastodon\OAuth\ClientCredentials;
use Colorfield\Mastodon\Tests\Support\MockServer;
use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;

/**
 * Plays the whole flow over HTTP, against a server that enforces the OAuth rules.
 */
final class OAuthFlowTest extends TestCase
{
    private const CALLBACK = 'https://myapp.example/callback';

    private static MockServer $server;

    public static function setUpBeforeClass(): void
    {
        self::$server = MockServer::start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    public function testUserAuthorizesTheApplicationThenLogsOut(): void
    {
        $config = $this->config(['read:accounts', 'write']);
        $oAuth = new MastodonOAuth($config);

        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);
        $callback = $this->approve($request);
        self::assertTrue($request->matchesState($callback['state']));

        $token = $oAuth->fetchAccessToken($credentials, $callback['code'], $request->codeVerifier);
        self::assertSame(['read:accounts', 'write'], $token->scopes);

        $api = new MastodonAPI($config, $token);
        self::assertSame('alice', $api->get('/accounts/verify_credentials')['username']);

        $oAuth->revokeToken($credentials, $token);
        $this->assertApiError(401, static fn () => $api->get('/accounts/verify_credentials'));
    }

    public function testOutOfBandFlow(): void
    {
        $oAuth = new MastodonOAuth(new Configuration('MyApp', self::$server->url));
        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);

        $code = (string) (new Client())->get($request->url)->getBody();

        self::assertSame(
            ['read', 'write'],
            $oAuth->fetchAccessToken($credentials, $code, $request->codeVerifier)->scopes,
        );
    }

    public function testStolenCodeIsUselessWithoutTheVerifier(): void
    {
        $oAuth = new MastodonOAuth($this->config());
        $credentials = $oAuth->registerApplication();
        $code = $this->approve($oAuth->createAuthorizationRequest($credentials))['code'];
        $otherVerifier = $oAuth->createAuthorizationRequest($credentials)->codeVerifier;

        $this->assertApiError(400, static fn () => $oAuth->fetchAccessToken($credentials, $code, $otherVerifier));
    }

    public function testCodeCanOnlyBeUsedOnce(): void
    {
        $oAuth = new MastodonOAuth($this->config());
        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);
        $code = $this->approve($request)['code'];
        $oAuth->fetchAccessToken($credentials, $code, $request->codeVerifier);

        $this->assertApiError(
            400,
            static fn () => $oAuth->fetchAccessToken($credentials, $code, $request->codeVerifier),
        );
    }

    public function testWrongClientSecretIsRefused(): void
    {
        $oAuth = new MastodonOAuth($this->config());
        $credentials = new ClientCredentials($oAuth->registerApplication()->clientId, 'wrong');

        $this->assertApiError(401, static fn () => $oAuth->fetchAppToken($credentials));
    }

    public function testAppTokenIsNotLinkedToAUser(): void
    {
        $config = $this->config();
        $oAuth = new MastodonOAuth($config);
        $api = new MastodonAPI($config, $oAuth->fetchAppToken($oAuth->registerApplication()));

        $this->assertApiError(422, static fn () => $api->get('/accounts/verify_credentials'));
    }

    public function testGrantedScopesLimitTheApi(): void
    {
        $api = new MastodonAPI($this->config(), $this->authorize(['read']));

        $this->assertApiError(403, static fn () => $api->post('/statuses', ['status' => 'Hello']));
    }

    public function testParametersReachTheServer(): void
    {
        $api = new MastodonAPI($this->config(), $this->authorize(['read', 'write']));

        self::assertCount(1, $api->get('/trends/tags', ['limit' => 1]));
        self::assertSame(
            ['mention', 'poll'],
            array_column($api->get('/notifications', ['types' => ['mention', 'poll']]), 'type'),
        );
        self::assertSame('<p>Où ça ? 🐘</p>', $api->post('/statuses', ['status' => 'Où ça ? 🐘'])['content']);
        self::assertSame(['id' => '10'], $api->delete('/statuses/10'));
    }

    public function testUnreachableInstance(): void
    {
        $server = MockServer::start();
        $api = new MastodonAPI(new Configuration('MyApp', $server->url));
        $server->stop();

        $this->expectException(TransportException::class);

        $api->get('/trends/tags');
    }

    /**
     * @param list<string> $scopes
     */
    private function config(array $scopes = ['read']): Configuration
    {
        return new Configuration('MyApp', self::$server->url, $scopes, self::CALLBACK);
    }

    /**
     * @param list<string> $scopes
     */
    private function authorize(array $scopes): AccessToken
    {
        $oAuth = new MastodonOAuth($this->config($scopes));
        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);

        return $oAuth->fetchAccessToken($credentials, $this->approve($request)['code'], $request->codeVerifier);
    }

    /**
     * Plays the role of the browser: opens the URL and reads the redirection.
     *
     * @return array{code: string, state: string}
     */
    private function approve(AuthorizationRequest $request): array
    {
        $location = (new Client())->get($request->url, ['allow_redirects' => false])->getHeaderLine('Location');
        self::assertStringStartsWith(self::CALLBACK . '?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        self::assertIsString($query['code'] ?? null);
        self::assertIsString($query['state'] ?? null);

        return ['code' => $query['code'], 'state' => $query['state']];
    }

    private function assertApiError(int $status, callable $call): void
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
