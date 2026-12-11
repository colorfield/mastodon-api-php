<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Exception;

use Throwable;

/**
 * Implemented by every exception thrown while talking to Mastodon.
 */
interface MastodonException extends Throwable
{
}
