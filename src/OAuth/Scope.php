<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\OAuth;

/**
 * Top-level OAuth scopes.
 *
 * Granular scopes (read:accounts, write:statuses, ...) are passed as strings,
 * so that a scope added by Mastodon does not require a release of this library.
 *
 * @see https://docs.joinmastodon.org/api/oauth-scopes/
 */
enum Scope: string
{
    case Read = 'read';
    case Write = 'write';
    case Push = 'push';
    /** Since Mastodon 4.3. */
    case Profile = 'profile';
    /** Deprecated since Mastodon 3.5, prefer read:follows and write:follows. */
    case Follow = 'follow';
}
