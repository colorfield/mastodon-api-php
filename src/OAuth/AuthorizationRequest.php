<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\OAuth;

use SensitiveParameter;

/**
 * A pending authorization. Keep it in the user session until the callback.
 */
final readonly class AuthorizationRequest
{
    /**
     * @param string $url Where to send the user.
     * @param string $state Returned by Mastodon in the callback, see matchesState().
     * @param string $codeVerifier PKCE secret, needed to exchange the authorization code.
     */
    public function __construct(
        public string $url,
        public string $state,
        #[SensitiveParameter]
        public string $codeVerifier,
    ) {
    }

    /**
     * Checks the 'state' received in the callback, to reject forged ones (CSRF).
     */
    public function matchesState(?string $state): bool
    {
        return $state !== null && hash_equals($this->state, $state);
    }
}
