<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Http;

use Colorfield\Mastodon\Exception\TransportException;
use Colorfield\Mastodon\StreamEvent;
use Generator;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Reads server-sent events as they arrive.
 *
 * @internal
 */
final class EventReader
{
    /**
     * @return Generator<int, StreamEvent> Ends when the instance closes the connection.
     *
     * @throws TransportException If the connection is lost.
     */
    public static function read(StreamInterface $body): Generator
    {
        $name = '';
        $data = [];

        foreach (self::lines($body) as $line) {
            // An empty line ends an event.
            if ($line === '') {
                if ($name !== '') {
                    yield new StreamEvent($name, self::decode(implode("\n", $data)));
                }
                $name = '';
                $data = [];
                continue;
            }

            // Other lines are comments, sent to keep the connection open.
            if (preg_match('/^(event|data): ?(.*)$/Ds', $line, $matches) === 1) {
                if ($matches[1] === 'event') {
                    $name = $matches[2];
                } else {
                    $data[] = $matches[2];
                }
            }
        }
    }

    /**
     * @return Generator<int, string> Complete lines only.
     */
    private static function lines(StreamInterface $body): Generator
    {
        $buffer = '';
        while (!$body->eof()) {
            try {
                // PHP 8.2 waits for more data when asked for more than it has, so only ask for what was received.
                // If there is nothing, one byte is enough to wait for the next packet, and to receive it whole.
                $received = $body->getMetadata('unread_bytes');
                $chunk = $body->read(is_int($received) && $received > 0 ? $received : 1);
            } catch (RuntimeException $e) {
                throw new TransportException('The stream was interrupted: ' . $e->getMessage(), previous: $e);
            }
            if ($chunk === '' && $body->getMetadata('timed_out') === true) {
                throw new TransportException('The stream was interrupted: the instance does not send anything anymore.');
            }

            $lines = explode("\n", $buffer . $chunk);
            $buffer = array_pop($lines);
            foreach ($lines as $line) {
                yield rtrim($line, "\r");
            }
        }
    }

    /**
     * Identifiers are not decoded: they are strings, that JSON would turn into numbers.
     *
     * @return array<mixed>|string|null
     */
    private static function decode(string $data): array|string|null
    {
        // Mastodon sends 'undefined' for the events without payload.
        if ($data === '' || $data === 'undefined') {
            return null;
        }

        $payload = json_decode($data, true);

        return is_array($payload) ? $payload : $data;
    }
}
