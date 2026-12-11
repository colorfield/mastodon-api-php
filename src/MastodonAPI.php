<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

use Colorfield\Mastodon\Exception\MastodonException;
use Colorfield\Mastodon\Http\HttpClient;
use Colorfield\Mastodon\OAuth\AccessToken;
use GuzzleHttp\ClientInterface;
use InvalidArgumentException;

/**
 * Mastodon REST API client.
 *
 * Endpoints are those of the Mastodon documentation, without the /api prefix.
 * The version defaults to v1: '/statuses' and '/v1/statuses' are the same, use
 * '/v2/search' for other versions.
 *
 * @see https://docs.joinmastodon.org/methods/
 */
final readonly class MastodonAPI
{
    private HttpClient $http;

    /**
     * @param Instance|string $instance Domain or URL of the instance. Example: mastodon.social
     * @param AccessToken|null $token Without it, only public endpoints are available.
     * @param ClientInterface|null $client Guzzle client, to customize timeouts, proxy, middlewares, ...
     *
     * @throws InvalidArgumentException If the instance is not valid.
     */
    public function __construct(
        Instance|string $instance,
        private ?AccessToken $token = null,
        ?ClientInterface $client = null,
    ) {
        $this->http = new HttpClient(Instance::from($instance)->url, $client);
    }

    /**
     * @param array<string, mixed> $params Sent in the query string.
     *
     * @return array<mixed>
     *
     * @throws MastodonException
     */
    public function get(string $endpoint, array $params = []): array
    {
        return $this->request('GET', $endpoint, $params);
    }

    /**
     * @param array<string, mixed> $params Sent as JSON.
     *
     * @return array<mixed>
     *
     * @throws MastodonException
     */
    public function post(string $endpoint, array $params = []): array
    {
        return $this->request('POST', $endpoint, $params);
    }

    /**
     * @param array<string, mixed> $params Sent as JSON.
     *
     * @return array<mixed>
     *
     * @throws MastodonException
     */
    public function put(string $endpoint, array $params = []): array
    {
        return $this->request('PUT', $endpoint, $params);
    }

    /**
     * @param array<string, mixed> $params Sent as JSON.
     *
     * @return array<mixed>
     *
     * @throws MastodonException
     */
    public function patch(string $endpoint, array $params = []): array
    {
        return $this->request('PATCH', $endpoint, $params);
    }

    /**
     * @param array<string, mixed> $params Sent in the query string.
     *
     * @return array<mixed>
     *
     * @throws MastodonException
     */
    public function delete(string $endpoint, array $params = []): array
    {
        return $this->request('DELETE', $endpoint, $params);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<mixed>
     */
    private function request(string $method, string $endpoint, array $params): array
    {
        $path = '/' . ltrim($endpoint, '/');
        if (preg_match('#^/v\d+(_[a-z]+)?/#', $path) !== 1) {
            $path = '/v1' . $path;
        }

        return $this->http->send($method, '/api' . $path, $params, $this->token);
    }
}
