<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit\OAuth;

use Colorfield\Mastodon\OAuth\AuthorizationRequest;
use PHPUnit\Framework\TestCase;

final class AuthorizationRequestTest extends TestCase
{
    public function testOnlyTheSameStateMatches(): void
    {
        $request = new AuthorizationRequest('https://mastodon.social/oauth/authorize', 'expected', 'verifier');

        self::assertTrue($request->matchesState('expected'));
        self::assertFalse($request->matchesState('other'));
        self::assertFalse($request->matchesState(''));
        self::assertFalse($request->matchesState(null));
    }

    public function testItSurvivesTheSession(): void
    {
        $request = new AuthorizationRequest('https://mastodon.social/oauth/authorize', 'expected', 'verifier');

        self::assertEquals($request, unserialize(serialize($request)));
    }
}
