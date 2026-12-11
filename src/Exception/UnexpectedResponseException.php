<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Exception;

use RuntimeException;

/**
 * Mastodon answered with a success status, but the content cannot be used.
 */
final class UnexpectedResponseException extends RuntimeException implements MastodonException
{
}
