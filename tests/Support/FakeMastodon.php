<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use LogicException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * Replaces the network: a real Guzzle client, with queued responses and recorded requests.
 *
 * Use it to specify what the library sends and what it decides on its own, and to get responses
 * that a server does not give on demand. Keep these tests even when MockServer plays the same
 * flow: they are the ones that notice a parameter that is not sent anymore.
 */
final class FakeMastodon
{
    public readonly Client $client;

    private readonly MockHandler $handler;

    /** @var list<RequestInterface> */
    private array $requests = [];

    public function __construct()
    {
        $this->handler = new MockHandler();
        $stack = HandlerStack::create($this->handler);
        $stack->push(Middleware::tap(function (RequestInterface $request): void {
            $this->requests[] = $request;
        }));
        $this->client = new Client(['handler' => $stack]);
    }

    /**
     * @param array<mixed> $data
     * @param array<string, string> $headers
     */
    public function willReturnJson(array $data, int $status = 200, array $headers = []): self
    {
        return $this->willReturn(json_encode($data, JSON_THROW_ON_ERROR), $status, $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    public function willReturn(string $body, int $status = 200, array $headers = []): self
    {
        $this->handler->append(
            new Response($status, ['Content-Type' => 'application/json; charset=utf-8'] + $headers, $body)
        );

        return $this;
    }

    public function willReturnEvents(string|StreamInterface $body): self
    {
        $this->handler->append(new Response(200, ['Content-Type' => 'text/event-stream'], $body));

        return $this;
    }

    public function willThrow(Throwable $exception): self
    {
        $this->handler->append($exception);

        return $this;
    }

    public function requestCount(): int
    {
        return count($this->requests);
    }

    /**
     * @return list<string>
     */
    public function requestedUrls(): array
    {
        return array_map(static fn (RequestInterface $request): string => (string) $request->getUri(), $this->requests);
    }

    public function lastRequest(): RequestInterface
    {
        return $this->requests[array_key_last($this->requests) ?? throw new LogicException('No request was sent.')];
    }

    /**
     * @return array<mixed>
     */
    public function lastJsonBody(): array
    {
        $body = json_decode((string) $this->lastRequest()->getBody(), true, flags: JSON_THROW_ON_ERROR);

        return is_array($body) ? $body : throw new LogicException('The request body is not a JSON object.');
    }
}
