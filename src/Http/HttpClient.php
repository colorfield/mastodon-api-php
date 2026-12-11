<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Http;

use Colorfield\Mastodon\Exception\ApiException;
use Colorfield\Mastodon\Exception\TransportException;
use Colorfield\Mastodon\Exception\UnexpectedResponseException;
use Colorfield\Mastodon\OAuth\AccessToken;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use SensitiveParameter;

/**
 * Sends requests to an instance, decodes responses and translates errors.
 *
 * @internal
 */
final readonly class HttpClient
{
    private ClientInterface $client;

    public function __construct(
        private string $baseUrl,
        ?ClientInterface $client = null,
    ) {
        $this->client = $client ?? new Client([
            RequestOptions::CONNECT_TIMEOUT => 10,
            RequestOptions::TIMEOUT => 30,
        ]);
    }

    /**
     * @param string $path Path on the instance. Example: /api/v1/apps
     * @param array<string, mixed> $params
     *
     * @return array<mixed>
     *
     * @throws ApiException|TransportException|UnexpectedResponseException
     */
    public function send(
        string $method,
        string $path,
        #[SensitiveParameter]
        array $params = [],
        ?AccessToken $token = null,
    ): array {
        $options = [
            RequestOptions::HTTP_ERRORS => false,
            RequestOptions::HEADERS => ['Accept' => 'application/json'],
        ];
        if ($token !== null) {
            $options[RequestOptions::HEADERS]['Authorization'] = 'Bearer ' . $token->value;
        }
        if ($params !== []) {
            // A body has no defined meaning on GET and DELETE, instances ignore it.
            if (in_array($method, ['GET', 'DELETE'], true)) {
                $options[RequestOptions::QUERY] = self::buildQuery($params);
            } else {
                $options[RequestOptions::JSON] = $params;
            }
        }

        try {
            $response = $this->client->request($method, $this->baseUrl . $path, $options);
        } catch (GuzzleException $e) {
            throw new TransportException(
                sprintf('%s %s%s failed: %s', $method, $this->baseUrl, $path, $e->getMessage()),
                previous: $e,
            );
        }

        $status = $response->getStatusCode();
        $body = (string) $response->getBody();
        $data = $body === '' ? [] : json_decode($body, true);

        if ($status < 200 || $status >= 300) {
            throw new ApiException($status, is_array($data) ? $data : [], $response->getReasonPhrase());
        }
        if (!is_array($data)) {
            throw new UnexpectedResponseException(
                sprintf('%s %s%s did not return a JSON object or array.', $method, $this->baseUrl, $path)
            );
        }

        return $data;
    }

    /**
     * Rails expects types[]=a&types[]=b where PHP generates types[0]=a&types[1]=b.
     *
     * @param array<string, mixed> $params
     */
    private static function buildQuery(array $params): string
    {
        array_walk_recursive($params, static function (mixed &$value): void {
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
        });

        return (string) preg_replace(
            '/%5B\d+%5D(?=[^&=]*=)/',
            '%5B%5D',
            http_build_query($params, '', '&', PHP_QUERY_RFC3986),
        );
    }
}
