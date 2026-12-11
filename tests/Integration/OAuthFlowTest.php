<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Integration;

use Colorfield\Mastodon\Application;
use Colorfield\Mastodon\Exception\TransportException;
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\MastodonOAuth;
use Colorfield\Mastodon\OAuth\AuthorizationRequest;
use Colorfield\Mastodon\OAuth\ClientCredentials;
use Colorfield\Mastodon\Tests\Support\MockServer;
use GuzzleHttp\Client;

/**
 * Plays the whole flow over HTTP, against a server that enforces the OAuth rules.
 */
final class OAuthFlowTest extends MockServerTestCase
{
    public function testUserAuthorizesTheApplicationThenLogsOut(): void
    {
        $oAuth = $this->oAuth(['read:accounts', 'write']);

        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);
        $token = $oAuth->completeAuthorization($credentials, $request, $this->approve($request));
        self::assertSame(['read:accounts', 'write'], $token->scopes);

        $api = new MastodonAPI(self::$server->url, $token);
        self::assertSame('alice', $api->get('/accounts/verify_credentials')['username']);

        $oAuth->revokeToken($credentials, $token);
        $this->assertApiError(401, static fn () => $api->get('/accounts/verify_credentials'));
    }

    public function testOutOfBandFlow(): void
    {
        $oAuth = new MastodonOAuth(self::$server->url, new Application('MyApp'));
        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);

        $code = (string) (new Client())->get($request->url)->getBody();

        self::assertSame(
            ['read', 'write'],
            $oAuth->completeAuthorization($credentials, $request, ['code' => $code])->scopes,
        );
    }

    public function testStolenCodeIsUselessWithoutTheVerifier(): void
    {
        $oAuth = $this->oAuth();
        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);
        $callback = $this->approve($request);
        $withAnotherVerifier = new AuthorizationRequest($request->url, $request->state, 'another-verifier');

        $this->assertApiError(
            400,
            static fn () => $oAuth->completeAuthorization($credentials, $withAnotherVerifier, $callback),
        );
    }

    public function testCodeCanOnlyBeUsedOnce(): void
    {
        $oAuth = $this->oAuth();
        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);
        $callback = $this->approve($request);
        $oAuth->completeAuthorization($credentials, $request, $callback);

        $this->assertApiError(
            400,
            static fn () => $oAuth->completeAuthorization($credentials, $request, $callback),
        );
    }

    public function testWrongClientSecretIsRefused(): void
    {
        $oAuth = $this->oAuth();
        $credentials = new ClientCredentials($oAuth->registerApplication()->clientId, 'wrong');

        $this->assertApiError(401, static fn () => $oAuth->fetchAppToken($credentials));
    }

    public function testAppTokenIsNotLinkedToAUser(): void
    {
        $oAuth = $this->oAuth();
        $api = new MastodonAPI(self::$server->url, $oAuth->fetchAppToken($oAuth->registerApplication()));

        $this->assertApiError(422, static fn () => $api->get('/accounts/verify_credentials'));
    }

    public function testGrantedScopesLimitTheApi(): void
    {
        $api = new MastodonAPI(self::$server->url, $this->authorize(['read']));

        $this->assertApiError(403, static fn () => $api->post('/statuses', ['status' => 'Hello']));
    }

    public function testParametersReachTheServer(): void
    {
        $api = new MastodonAPI(self::$server->url, $this->authorize(['read', 'write']));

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
        $api = new MastodonAPI($server->url);
        $server->stop();

        $this->expectException(TransportException::class);

        $api->get('/trends/tags');
    }
}
