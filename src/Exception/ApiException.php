<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Exception;

use RuntimeException;

/**
 * Mastodon answered with an error status.
 */
final class ApiException extends RuntimeException implements MastodonException
{
    /**
     * @param int $statusCode HTTP status code.
     * @param array<mixed> $payload Decoded error, usually with an 'error' key. Empty if it was not JSON.
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly array $payload,
        string $reasonPhrase = '',
    ) {
        $details = array_filter(
            [$payload['error'] ?? null, $payload['error_description'] ?? null],
            static fn (mixed $detail): bool => is_string($detail) && $detail !== '',
        );

        parent::__construct(
            sprintf('Mastodon error %d: %s', $statusCode, implode(' - ', $details ?: [$reasonPhrase])),
            $statusCode,
        );
    }
}
