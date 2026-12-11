<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Exception;

use RuntimeException;

/**
 * No response was received: DNS, TLS, timeout, ...
 */
final class TransportException extends RuntimeException implements MastodonException
{
}
