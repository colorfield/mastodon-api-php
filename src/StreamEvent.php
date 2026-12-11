<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

/**
 * Something that happened on an instance, see MastodonAPI::stream().
 *
 * @see https://docs.joinmastodon.org/methods/streaming/#events
 */
final readonly class StreamEvent
{
    /**
     * @param string $name Like 'update', 'delete' or 'notification'.
     * @param array<mixed>|string|null $payload Array for an entity, like the status of an 'update'. String for
     *                                          an identifier, like the one of a 'delete'. Null if there is none.
     */
    public function __construct(
        public string $name,
        public array|string|null $payload = null,
    ) {
    }
}
