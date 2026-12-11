<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\OAuth;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Identifies the application registered on an instance.
 *
 * Register once per instance, then store and reuse these values.
 */
final readonly class ClientCredentials
{
    public function __construct(
        public string $clientId,
        #[SensitiveParameter]
        public string $clientSecret,
    ) {
        if (trim($clientId) === '' || trim($clientSecret) === '') {
            throw new InvalidArgumentException('The client id and the client secret cannot be empty.');
        }
    }
}
