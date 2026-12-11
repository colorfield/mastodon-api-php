<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

use DateTimeImmutable;

/**
 * How many requests an instance still accepts, as it said in its last response.
 */
final readonly class RateLimit
{
    /**
     * @param int $limit Requests permitted per time period.
     * @param int $remaining Requests that can still be made in the current period.
     * @param DateTimeImmutable|null $resetAt When the period ends. Null if the instance did not say it clearly.
     */
    public function __construct(
        public int $limit,
        public int $remaining,
        public ?DateTimeImmutable $resetAt = null,
    ) {
    }
}
