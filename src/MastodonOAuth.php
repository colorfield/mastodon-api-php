<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

use Colorfield\Mastodon\Exception\MastodonException;
use Colorfield\Mastodon\Exception\UnexpectedResponseException;
use Colorfield\Mastodon\Http\HttpClient;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\OAuth\AuthorizationRequest;
use Colorfield\Mastodon\OAuth\ClientCredentials;
use GuzzleHttp\ClientInterface;

/**
 * OAuth 2 authorization code flow, with PKCE.
 *
 * Usage: see README.md
 *
 * @see https://docs.joinmastodon.org/methods/oauth/
 */
final readonly class MastodonOAuth
{
    private HttpClient $http;

    /**
     * @param ClientInterface|null $client Guzzle client, to customize timeouts, proxy, middlewares, ...
     */
    public function __construct(
        private Configuration $config,
        ?ClientInterface $client = null,
    ) {
        $this->http = new HttpClient($config->baseUrl, $client);
    }

    /**
     * Registers the application on the instance.
     *
     * Each call creates a new application: store the credentials and reuse them.
     *
     * @throws MastodonException
     */
    public function registerApplication(): ClientCredentials
    {
        $params = [
            'client_name' => $this->config->clientName,
            'redirect_uris' => $this->config->redirectUri,
            'scopes' => $this->scope(),
        ];
        if ($this->config->website !== null) {
            $params['website'] = $this->config->website;
        }

        $data = $this->http->send('POST', '/api/v1/apps', $params);

        return new ClientCredentials(
            self::requireString($data, 'client_id'),
            self::requireString($data, 'client_secret'),
        );
    }

    /**
     * Prepares the authorization by the user. Does not send any request.
     *
     * @param array<string, string> $options Other parameters, like 'force_login' or 'lang'.
     */
    public function createAuthorizationRequest(
        ClientCredentials $credentials,
        array $options = [],
    ): AuthorizationRequest {
        $state = self::randomString();
        $codeVerifier = self::randomString();

        $query = [
            'response_type' => 'code',
            'client_id' => $credentials->clientId,
            'redirect_uri' => $this->config->redirectUri,
            'scope' => $this->scope(),
            'state' => $state,
            'code_challenge' => self::base64Url(hash('sha256', $codeVerifier, true)),
            'code_challenge_method' => 'S256',
        ] + $options;

        return new AuthorizationRequest(
            $this->config->baseUrl . '/oauth/authorize?' . http_build_query($query),
            $state,
            $codeVerifier,
        );
    }

    /**
     * Exchanges the authorization code for the token of the user.
     *
     * @param string $code The 'code' received in the callback, or copied by the user.
     * @param string $codeVerifier The one of the AuthorizationRequest.
     *
     * @throws MastodonException
     */
    public function fetchAccessToken(
        ClientCredentials $credentials,
        #[\SensitiveParameter]
        string $code,
        #[\SensitiveParameter]
        string $codeVerifier,
    ): AccessToken {
        return $this->requestToken('authorization_code', $credentials, [
            'code' => $code,
            'code_verifier' => $codeVerifier,
        ]);
    }

    /**
     * Gets a token for the application itself, not linked to a user.
     *
     * @throws MastodonException
     */
    public function fetchAppToken(ClientCredentials $credentials): AccessToken
    {
        return $this->requestToken('client_credentials', $credentials, ['scope' => $this->scope()]);
    }

    /**
     * Makes a token unusable, typically on logout.
     *
     * @throws MastodonException
     */
    public function revokeToken(ClientCredentials $credentials, AccessToken $token): void
    {
        $this->http->send('POST', '/oauth/revoke', [
            'client_id' => $credentials->clientId,
            'client_secret' => $credentials->clientSecret,
            'token' => $token->value,
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    private function requestToken(
        string $grantType,
        ClientCredentials $credentials,
        #[\SensitiveParameter]
        array $params,
    ): AccessToken {
        $data = $this->http->send('POST', '/oauth/token', [
            'grant_type' => $grantType,
            'client_id' => $credentials->clientId,
            'client_secret' => $credentials->clientSecret,
            'redirect_uri' => $this->config->redirectUri,
        ] + $params);

        $scope = $data['scope'] ?? null;

        return new AccessToken(
            self::requireString($data, 'access_token'),
            is_string($scope) && $scope !== '' ? explode(' ', $scope) : [],
        );
    }

    private function scope(): string
    {
        return implode(' ', $this->config->scopes);
    }

    /**
     * @param array<mixed> $data
     */
    private static function requireString(#[\SensitiveParameter] array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new UnexpectedResponseException(sprintf('The response does not contain a valid "%s".', $key));
        }

        return $value;
    }

    private static function randomString(): string
    {
        return self::base64Url(random_bytes(32));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
