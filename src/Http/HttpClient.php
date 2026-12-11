<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Http;

use Colorfield\Mastodon\Exception\ApiException;
use Colorfield\Mastodon\Exception\TransportException;
use Colorfield\Mastodon\Exception\UnexpectedResponseException;
use Colorfield\Mastodon\File;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\RateLimit;
use Colorfield\Mastodon\StreamEvent;
use DateTimeImmutable;
use Generator;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use SensitiveParameter;

/**
 * Sends requests to an instance, decodes responses and translates errors.
 *
 * @internal
 */
final readonly class HttpClient
{
    /**
     * Seconds. Instances send a heartbeat more often than that.
     */
    private const STREAM_TIMEOUT = 60;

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
     * @return array<mixed> The decoded body.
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
        return $this->request($method, $path, $params, $token)->data;
    }

    /**
     * Like send(), with what the instance says in the headers.
     *
     * @param array<string, mixed> $params
     *
     * @throws ApiException|TransportException|UnexpectedResponseException
     */
    public function request(
        string $method,
        string $path,
        #[SensitiveParameter]
        array $params = [],
        ?AccessToken $token = null,
    ): Response {
        $options = [];
        if ($params !== []) {
            $files = array_filter($params, static fn (mixed $value): bool => $value instanceof File);
            $fields = array_diff_key($params, $files);
            self::rejectFiles($fields, 'A file must be a parameter itself, not a part of one.');

            // A body has no defined meaning on GET and DELETE, instances ignore it.
            if (in_array($method, ['GET', 'DELETE'], true)) {
                self::rejectFiles($files, sprintf('A %s request cannot send a file.', $method));
                $options[RequestOptions::QUERY] = self::buildQuery($params);
            } elseif ($files !== []) {
                $options[RequestOptions::MULTIPART] = self::buildParts($fields, $files);
            } else {
                $options[RequestOptions::JSON] = $params;
            }
        }

        $response = $this->respond($method, $path, $token, $options);

        $body = (string) $response->getBody();
        $data = $body === '' ? [] : json_decode($body, true);
        if (!is_array($data)) {
            throw new UnexpectedResponseException(
                sprintf('%s %s%s did not return a JSON object or array.', $method, $this->baseUrl, $path)
            );
        }

        return new Response($data, $response->getHeaderLine('Link'), self::rateLimit($response));
    }

    /**
     * Opens a connection that stays open, to receive events.
     *
     * @param array<string, mixed> $params
     *
     * @return Generator<int, StreamEvent>
     *
     * @throws ApiException|TransportException|UnexpectedResponseException
     */
    public function stream(string $path, array $params, ?AccessToken $token): Generator
    {
        self::rejectFiles($params, 'A GET request cannot send a file.');

        $response = $this->respond('GET', $path, $token, [
            RequestOptions::HEADERS => ['Accept' => 'text/event-stream'],
            RequestOptions::QUERY => self::buildQuery($params),
            RequestOptions::STREAM => true,
            // Time without receiving anything, not the duration of the stream.
            RequestOptions::TIMEOUT => self::STREAM_TIMEOUT,
            RequestOptions::READ_TIMEOUT => self::STREAM_TIMEOUT,
        ]);
        if (!str_starts_with($response->getHeaderLine('Content-Type'), 'text/event-stream')) {
            throw new UnexpectedResponseException(sprintf('GET %s%s did not return a stream.', $this->baseUrl, $path));
        }

        return EventReader::read($response->getBody());
    }

    /**
     * The same HTTP client, for another host.
     */
    public function withBaseUrl(string $baseUrl): self
    {
        return new self($baseUrl, $this->client);
    }

    /**
     * Sends a request, and translates everything that is not a success.
     *
     * @param array<string, mixed> $options Options of Guzzle.
     *
     * @throws ApiException|TransportException
     */
    private function respond(
        string $method,
        string $path,
        ?AccessToken $token,
        #[SensitiveParameter]
        array $options,
    ): ResponseInterface {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token->value;
        }
        $options = array_replace_recursive(
            [RequestOptions::HTTP_ERRORS => false, RequestOptions::HEADERS => $headers],
            $options,
        );

        try {
            $response = $this->client->request($method, $this->baseUrl . $path, $options);
        } catch (GuzzleException $e) {
            throw new TransportException(
                sprintf('%s %s%s failed: %s', $method, $this->baseUrl, $path, $e->getMessage()),
                previous: $e,
            );
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $payload = json_decode((string) $response->getBody(), true);

            throw new ApiException(
                $status,
                is_array($payload) ? $payload : [],
                $response->getReasonPhrase(),
                self::rateLimit($response),
            );
        }

        return $response;
    }

    private static function rateLimit(ResponseInterface $response): ?RateLimit
    {
        $limit = $response->getHeaderLine('X-RateLimit-Limit');
        $remaining = $response->getHeaderLine('X-RateLimit-Remaining');
        if (!ctype_digit($limit) || !ctype_digit($remaining)) {
            return null;
        }

        return new RateLimit((int) $limit, (int) $remaining, self::date($response->getHeaderLine('X-RateLimit-Reset')));
    }

    /**
     * The format of the reset is not documented: an ISO 8601 date or a Unix timestamp are read, anything else
     * is ignored. A small number would be a delay, not a date.
     */
    private static function date(string $value): ?DateTimeImmutable
    {
        $formats = ['Y-m-d\TH:i:s.uP', 'Y-m-d\TH:i:sP'];
        if (ctype_digit($value) && strlen($value) >= 10) {
            $formats = ['U'];
        }

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function rejectFiles(array $params, string $message): void
    {
        array_walk_recursive($params, static function (mixed $value) use ($message): void {
            if ($value instanceof File) {
                throw new InvalidArgumentException($message);
            }
        });
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, File> $files
     *
     * @return list<array{name: string, contents: string|StreamInterface, filename?: string}>
     */
    private static function buildParts(array $fields, array $files): array
    {
        $parts = [];
        // Names and values follow the rules of the query string.
        foreach (array_filter(explode('&', self::buildQuery($fields))) as $pair) {
            [$name, $value] = explode('=', $pair, 2) + ['', ''];
            $parts[] = ['name' => rawurldecode($name), 'contents' => rawurldecode($value)];
        }
        foreach ($files as $name => $file) {
            $parts[] = ['name' => $name, 'contents' => $file->open(), 'filename' => $file->name];
        }

        return $parts;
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
