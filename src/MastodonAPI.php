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
    /**
     * Parameters that set the position of a page.
     */
    private const POSITIONS = ['max_id', 'min_id', 'since_id'];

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
     * Gets one page of an endpoint that returns a list.
     *
     * @param array<string, mixed> $params Sent in the query string.
     *
     * @throws MastodonException
     */
    public function getPage(string $endpoint, array $params = []): Page
    {
        $response = $this->http->request('GET', self::path($endpoint), $params, $this->token);
        $cursors = self::cursors($response->link, $params);

        return new Page(
            $response->data,
            $cursors['next'] ?? null,
            $cursors['prev'] ?? null,
            $response->rateLimit,
        );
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
        return $this->http->send($method, self::path($endpoint), $params, $this->token);
    }

    private static function path(string $endpoint): string
    {
        $path = '/' . ltrim($endpoint, '/');
        if (preg_match('#^/v\d+(_[a-z]+)?/#', $path) !== 1) {
            $path = '/v1' . $path;
        }

        return '/api' . $path;
    }

    /**
     * Reads the Link header: <https://mastodon.example/api/v1/endpoint?max_id=7163058>; rel="next", <...>; rel="prev"
     *
     * Only the query of a link is used, never its host. As an instance may not repeat the parameters of the
     * request, a cursor is made of these, without the ones that set a position, then of the ones of the link.
     *
     * @param array<string, mixed> $params Parameters of the request.
     *
     * @return array<string, array<string, mixed>> Parameters of the other pages, by relation.
     */
    private static function cursors(string $link, array $params): array
    {
        $base = array_diff_key($params, array_flip(self::POSITIONS));
        $cursors = [];

        preg_match_all('/<([^>]*)>\s*;\s*rel="?([a-z]+)"?/i', $link, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $url, $relation]) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            if ($query !== []) {
                /** @var array<string, mixed> $query */
                $cursors[strtolower($relation)] = array_merge($base, $query);
            }
        }

        return $cursors;
    }
}
