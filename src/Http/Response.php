<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Http;

use Colorfield\Mastodon\RateLimit;

/**
 * A successful response of an instance.
 *
 * @internal
 */
final readonly class Response
{
    /**
     * @param array<mixed> $data The decoded body.
     * @param string $link The Link header, empty without pagination.
     */
    public function __construct(
        public array $data,
        public string $link = '',
        public ?RateLimit $rateLimit = null,
    ) {
    }
}
