<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

/**
 * One page of the results of an endpoint, see MastodonAPI::getPage().
 */
final readonly class Page
{
    /**
     * @param array<mixed> $items The decoded response.
     * @param array<string, mixed>|null $next Parameters of the next page, null if there is none.
     * @param array<string, mixed>|null $previous Parameters of the previous page, null if there is none.
     * @param RateLimit|null $rateLimit Null if the instance did not say it.
     */
    public function __construct(
        public array $items,
        public ?array $next = null,
        public ?array $previous = null,
        public ?RateLimit $rateLimit = null,
    ) {
    }
}
