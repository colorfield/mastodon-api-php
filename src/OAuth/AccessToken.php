<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\OAuth;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Token sent as bearer to the API. Mastodon tokens do not expire: store the
 * value as a secret, and revoke it when it is not needed anymore.
 */
final readonly class AccessToken
{
    /**
     * @param string $value The bearer.
     * @param list<string> $scopes Scopes granted by the user. Empty if unknown.
     */
    public function __construct(
        #[SensitiveParameter]
        public string $value,
        public array $scopes = [],
    ) {
        if (trim($value) === '') {
            throw new InvalidArgumentException('The access token cannot be empty.');
        }
    }
}
