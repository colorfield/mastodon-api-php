<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Exception;

use RuntimeException;

/**
 * What came back from the authorization cannot be trusted or used: the state
 * is not the expected one, or there is no authorization code.
 *
 * Typically an expired session or a forged request: start a new authorization.
 */
final class InvalidCallbackException extends RuntimeException implements MastodonException
{
}
