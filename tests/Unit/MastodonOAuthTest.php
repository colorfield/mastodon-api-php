<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit;

use Colorfield\Mastodon\Application;
use Colorfield\Mastodon\Exception\ApiException;
use Colorfield\Mastodon\Exception\AuthorizationDeniedException;
use Colorfield\Mastodon\Exception\InvalidCallbackException;
use Colorfield\Mastodon\Exception\MastodonException;
use Colorfield\Mastodon\Instance;
use Colorfield\Mastodon\Exception\UnexpectedResponseException;
use Colorfield\Mastodon\MastodonOAuth;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\OAuth\AuthorizationRequest;
use Colorfield\Mastodon\OAuth\ClientCredentials;
use Colorfield\Mastodon\Tests\Support\FakeMastodon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MastodonOAuthTest extends TestCase
{
    private const TOKEN_RESPONSE = [
        'access_token' => 'user-token',
        'token_type' => 'Bearer',
        'scope' => 'read:accounts push',
        'created_at' => 1573979017,
    ];

    private FakeMastodon $mastodon;

    private ClientCredentials $credentials;

    protected function setUp(): void
    {
        $this->mastodon = new FakeMastodon();
        $this->credentials = new ClientCredentials('client-id', 'client-secret');
    }

    public function testRegisterApplicationReturnsTheCredentials(): void
    {
        $this->mastodon->willReturnJson([
            'id' => '563419',
            'name' => 'MyApp',
            'website' => 'https://myapp.example',
            'scopes' => ['read:accounts', 'push'],
            'redirect_uris' => ['https://myapp.example/callback'],
            'client_id' => 'new-id',
            'client_secret' => 'new-secret',
            'client_secret_expires_at' => 0,
        ]);

        $credentials = $this->oAuth()->registerApplication();

        self::assertSame('new-id', $credentials->clientId);
        self::assertSame('new-secret', $credentials->clientSecret);
        self::assertSame('POST', $this->mastodon->lastRequest()->getMethod());
        self::assertSame('https://mastodon.social/api/v1/apps', (string) $this->mastodon->lastRequest()->getUri());
        self::assertSame(
            [
                'client_name' => 'MyApp',
                'redirect_uris' => 'https://myapp.example/callback',
                'scopes' => 'read:accounts push',
                'website' => 'https://myapp.example',
            ],
            $this->mastodon->lastJsonBody(),
        );
    }

    public function testRegisterApplicationOmitsAMissingWebsite(): void
    {
        $this->mastodon->willReturnJson(['client_id' => 'new-id', 'client_secret' => 'new-secret']);

        (new MastodonOAuth('mastodon.social', new Application('MyApp'), $this->mastodon->client))
            ->registerApplication();

        self::assertArrayNotHasKey('website', $this->mastodon->lastJsonBody());
    }

    public function testRegisterApplicationReportsMissingCredentials(): void
    {
        $this->mastodon->willReturnJson(['client_id' => 'new-id']);

        $this->expectException(UnexpectedResponseException::class);

        $this->oAuth()->registerApplication();
    }

    public function testAuthorizationRequestTargetsTheInstance(): void
    {
        $request = $this->oAuth()->createAuthorizationRequest($this->credentials);

        self::assertStringStartsWith('https://mastodon.social/oauth/authorize?', $request->url);
        $query = self::queryOf($request->url);
        self::assertSame('code', $query['response_type']);
        self::assertSame('client-id', $query['client_id']);
        self::assertSame('https://myapp.example/callback', $query['redirect_uri']);
        self::assertSame('read:accounts push', $query['scope']);
        self::assertSame($request->state, $query['state']);
        self::assertStringNotContainsString('client-secret', $request->url);
        self::assertSame(0, $this->mastodon->requestCount());
    }

    public function testInstanceCanBeAnObject(): void
    {
        $oAuth = new MastodonOAuth(
            new Instance('Mastodon.Example'),
            new Application('MyApp'),
            $this->mastodon->client,
        );

        $request = $oAuth->createAuthorizationRequest($this->credentials);

        self::assertStringStartsWith('https://mastodon.example/oauth/authorize?', $request->url);
    }

    public function testAuthorizationRequestUsesPkce(): void
    {
        $request = $this->oAuth()->createAuthorizationRequest($this->credentials);

        // RFC 7636: 43 to 128 unreserved characters, challenge = base64url(sha256(verifier)).
        self::assertMatchesRegularExpression('/^[A-Za-z0-9._~-]{43,128}$/', $request->codeVerifier);
        $query = self::queryOf($request->url);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame(
            rtrim(strtr(base64_encode(hash('sha256', $request->codeVerifier, true)), '+/', '-_'), '='),
            $query['code_challenge'],
        );
        self::assertStringNotContainsString($request->codeVerifier, $request->url);
    }

    public function testEachAuthorizationRequestIsUnique(): void
    {
        $first = $this->oAuth()->createAuthorizationRequest($this->credentials);
        $second = $this->oAuth()->createAuthorizationRequest($this->credentials);

        self::assertNotSame($first->state, $second->state);
        self::assertNotSame($first->codeVerifier, $second->codeVerifier);
    }

    public function testAuthorizationRequestAcceptsMastodonOptions(): void
    {
        $request = $this->oAuth()->createAuthorizationRequest(
            $this->credentials,
            ['force_login' => 'true', 'lang' => 'fr', 'state' => 'predictable'],
        );

        $query = self::queryOf($request->url);
        self::assertSame('true', $query['force_login']);
        self::assertSame('fr', $query['lang']);
        self::assertSame($request->state, $query['state']);
        self::assertNotSame('predictable', $request->state);
    }

    public function testCompleteAuthorizationExchangesTheCode(): void
    {
        $this->mastodon->willReturnJson(self::TOKEN_RESPONSE);

        $token = $this->oAuth()->completeAuthorization(
            $this->credentials,
            $this->pendingRequest(),
            ['code' => 'the-code', 'state' => 'the-state'],
        );

        self::assertSame('user-token', $token->value);
        self::assertSame(['read:accounts', 'push'], $token->scopes);
        self::assertSame('https://mastodon.social/oauth/token', (string) $this->mastodon->lastRequest()->getUri());
        self::assertSame(
            [
                'grant_type' => 'authorization_code',
                'client_id' => 'client-id',
                'client_secret' => 'client-secret',
                'redirect_uri' => 'https://myapp.example/callback',
                'code' => 'the-code',
                'code_verifier' => 'the-verifier',
            ],
            $this->mastodon->lastJsonBody(),
        );
    }

    /**
     * @param array<mixed> $callbackParams
     */
    #[DataProvider('callbacksWithoutTheExpectedState')]
    public function testCompleteAuthorizationRejectsAnUnexpectedState(array $callbackParams): void
    {
        try {
            $this->oAuth()->completeAuthorization($this->credentials, $this->pendingRequest(), $callbackParams);
            self::fail('An InvalidCallbackException was expected.');
        } catch (InvalidCallbackException $e) {
            self::assertInstanceOf(MastodonException::class, $e);
            self::assertSame(0, $this->mastodon->requestCount());
        }
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function callbacksWithoutTheExpectedState(): iterable
    {
        yield 'another state' => [['code' => 'the-code', 'state' => 'forged']];
        yield 'no state' => [['code' => 'the-code']];
        yield 'empty state' => [['code' => 'the-code', 'state' => '']];
        yield 'state as a list' => [['code' => 'the-code', 'state' => ['the-state']]];
        yield 'refusal with another state' => [['error' => 'access_denied', 'state' => 'forged']];
        yield 'refusal without state' => [['error' => 'access_denied']];
    }

    public function testCompleteAuthorizationReportsARefusalByTheUser(): void
    {
        try {
            $this->oAuth()->completeAuthorization($this->credentials, $this->pendingRequest(), [
                'error' => 'access_denied',
                'error_description' => 'The resource owner or authorization server denied the request.',
                'state' => 'the-state',
            ]);
            self::fail('An AuthorizationDeniedException was expected.');
        } catch (AuthorizationDeniedException $e) {
            self::assertInstanceOf(MastodonException::class, $e);
            self::assertSame('access_denied', $e->error);
            self::assertSame('The resource owner or authorization server denied the request.', $e->description);
            self::assertSame(0, $this->mastodon->requestCount());
        }
    }

    /**
     * @param array<mixed> $callbackParams
     */
    #[DataProvider('callbacksWithoutAUsableCode')]
    public function testCompleteAuthorizationRejectsAnUnusableCallback(array $callbackParams): void
    {
        try {
            $this->oAuth()->completeAuthorization($this->credentials, $this->pendingRequest(), $callbackParams);
            self::fail('An InvalidCallbackException was expected.');
        } catch (InvalidCallbackException) {
            self::assertSame(0, $this->mastodon->requestCount());
        }
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function callbacksWithoutAUsableCode(): iterable
    {
        yield 'no code' => [['state' => 'the-state']];
        yield 'empty code' => [['code' => '', 'state' => 'the-state']];
        yield 'code as a list' => [['code' => ['the-code'], 'state' => 'the-state']];
        yield 'error as a list' => [['error' => ['access_denied'], 'code' => 'the-code', 'state' => 'the-state']];
    }

    /**
     * @param array<mixed> $callbackParams
     */
    #[DataProvider('codesCopiedByTheUser')]
    public function testCompleteAuthorizationOutOfBandNeedsOnlyTheCode(array $callbackParams): void
    {
        $this->mastodon->willReturnJson(self::TOKEN_RESPONSE);
        $oAuth = new MastodonOAuth('mastodon.social', new Application('MyApp'), $this->mastodon->client);

        $token = $oAuth->completeAuthorization($this->credentials, $this->pendingRequest(), $callbackParams);

        self::assertSame('user-token', $token->value);
        self::assertSame(
            [
                'grant_type' => 'authorization_code',
                'client_id' => 'client-id',
                'client_secret' => 'client-secret',
                'redirect_uri' => 'urn:ietf:wg:oauth:2.0:oob',
                'code' => 'the-code',
                'code_verifier' => 'the-verifier',
            ],
            $this->mastodon->lastJsonBody(),
        );
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function codesCopiedByTheUser(): iterable
    {
        yield 'only the code' => [['code' => 'the-code']];
        yield 'other parameters are ignored' => [['code' => 'the-code', 'state' => 'other', 'error' => 'ignored']];
    }

    public function testCompleteAuthorizationOutOfBandStillNeedsACode(): void
    {
        $oAuth = new MastodonOAuth('mastodon.social', new Application('MyApp'), $this->mastodon->client);

        $this->expectException(InvalidCallbackException::class);

        $oAuth->completeAuthorization($this->credentials, $this->pendingRequest(), ['code' => ' ']);
    }

    public function testCompleteAuthorizationExposesARefusalOfTheCode(): void
    {
        $this->mastodon->willReturnJson(
            ['error' => 'invalid_grant', 'error_description' => 'The provided authorization grant is invalid'],
            400,
        );

        try {
            $this->oAuth()->completeAuthorization(
                $this->credentials,
                $this->pendingRequest(),
                ['code' => 'expired', 'state' => 'the-state'],
            );
            self::fail('An ApiException was expected.');
        } catch (ApiException $e) {
            self::assertSame(400, $e->statusCode);
            self::assertSame('invalid_grant', $e->payload['error']);
            self::assertStringContainsString('The provided authorization grant is invalid', $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('responsesWithoutToken')]
    public function testCompleteAuthorizationReportsAMissingToken(array $response): void
    {
        $this->mastodon->willReturnJson($response);

        $this->expectException(UnexpectedResponseException::class);

        $this->oAuth()->completeAuthorization(
            $this->credentials,
            $this->pendingRequest(),
            ['code' => 'the-code', 'state' => 'the-state'],
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function responsesWithoutToken(): iterable
    {
        yield 'missing' => [['token_type' => 'Bearer']];
        yield 'empty' => [['access_token' => '']];
        yield 'not a string' => [['access_token' => ['nested']]];
    }

    public function testFetchAppTokenUsesTheClientCredentialsGrant(): void
    {
        $this->mastodon->willReturnJson(['access_token' => 'app-token'] + self::TOKEN_RESPONSE);

        $token = $this->oAuth()->fetchAppToken($this->credentials);

        self::assertSame('app-token', $token->value);
        self::assertSame(
            [
                'grant_type' => 'client_credentials',
                'client_id' => 'client-id',
                'client_secret' => 'client-secret',
                'redirect_uri' => 'https://myapp.example/callback',
                'scope' => 'read:accounts push',
            ],
            $this->mastodon->lastJsonBody(),
        );
    }

    public function testRevokeTokenSendsTheTokenToTheInstance(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->oAuth()->revokeToken($this->credentials, new AccessToken('user-token'));

        self::assertSame('https://mastodon.social/oauth/revoke', (string) $this->mastodon->lastRequest()->getUri());
        self::assertSame(
            ['client_id' => 'client-id', 'client_secret' => 'client-secret', 'token' => 'user-token'],
            $this->mastodon->lastJsonBody(),
        );
    }

    private function oAuth(): MastodonOAuth
    {
        return new MastodonOAuth(
            'mastodon.social',
            new Application(
                'MyApp',
                scopes: ['read:accounts', 'push'],
                redirectUri: 'https://myapp.example/callback',
                website: 'https://myapp.example',
            ),
            $this->mastodon->client,
        );
    }

    private function pendingRequest(): AuthorizationRequest
    {
        return new AuthorizationRequest('https://mastodon.social/oauth/authorize', 'the-state', 'the-verifier');
    }

    /**
     * @return array<mixed>
     */
    private static function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }
}
