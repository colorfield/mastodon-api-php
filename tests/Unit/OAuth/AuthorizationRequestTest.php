<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit\OAuth;

use Colorfield\Mastodon\OAuth\AuthorizationRequest;
use PHPUnit\Framework\TestCase;

final class AuthorizationRequestTest extends TestCase
{
    public function testItSurvivesTheSession(): void
    {
        $request = new AuthorizationRequest('https://mastodon.social/oauth/authorize', 'expected', 'verifier');

        self::assertEquals($request, unserialize(serialize($request)));
    }
}
