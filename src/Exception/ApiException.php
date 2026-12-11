<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Exception;

use Colorfield\Mastodon\RateLimit;
use RuntimeException;

/**
 * Mastodon answered with an error status.
 */
final class ApiException extends RuntimeException implements MastodonException
{
    /**
     * @param int $statusCode HTTP status code.
     * @param array<mixed> $payload Decoded error, usually with an 'error' key. Empty if it was not JSON.
     * @param RateLimit|null $rateLimit On a 429 status, tells when to retry. Null if the instance did not say it.
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly array $payload,
        string $reasonPhrase = '',
        public readonly ?RateLimit $rateLimit = null,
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
