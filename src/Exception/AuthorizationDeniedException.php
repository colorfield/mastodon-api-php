<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Exception;

use RuntimeException;

/**
 * The instance sent the user back without an authorization code, usually
 * because the user refused to authorize the application.
 */
final class AuthorizationDeniedException extends RuntimeException implements MastodonException
{
    /**
     * @param string $error Error code of OAuth, 'access_denied' when the user refused.
     * @param string|null $description Text for humans, in the language of the user: do not test it.
     */
    public function __construct(
        public readonly string $error,
        public readonly ?string $description = null,
    ) {
        parent::__construct(
            sprintf('The authorization was denied: %s', implode(' - ', array_filter([$error, $description]))),
        );
    }
}
