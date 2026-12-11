<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit;

use Colorfield\Mastodon\Exception\ApiException;
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\Tests\Support\FakeMastodon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MastodonAPIPaginationTest extends TestCase
{
    private const FOLLOWERS = [['id' => '2', 'acct' => 'bob'], ['id' => '3', 'acct' => 'carol']];

    // Example of https://docs.joinmastodon.org/api/guidelines/#pagination
    private const LINK = '<https://mastodon.example/api/v1/endpoint?max_id=7163058>; rel="next", '
        . '<https://mastodon.example/api/v1/endpoint?min_id=7275607>; rel="prev"';

    private FakeMastodon $mastodon;

    private MastodonAPI $api;

    protected function setUp(): void
    {
        $this->mastodon = new FakeMastodon();
        $this->api = new MastodonAPI('mastodon.social', new AccessToken('s3cret'), $this->mastodon->client);
    }

    public function testPageHoldsTheItemsOfTheResponse(): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS);

        $page = $this->api->getPage('/accounts/1/followers', ['limit' => 2]);

        self::assertSame(self::FOLLOWERS, $page->items);
        self::assertSame('GET', $this->mastodon->lastRequest()->getMethod());
        self::assertSame(
            'https://mastodon.social/api/v1/accounts/1/followers?limit=2',
            (string) $this->mastodon->lastRequest()->getUri(),
        );
        self::assertSame('Bearer s3cret', $this->mastodon->lastRequest()->getHeaderLine('Authorization'));
    }

    public function testLinkHeaderGivesTheCursorsOfTheOtherPages(): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: ['Link' => self::LINK]);

        $page = $this->api->getPage('/accounts/1/followers');

        self::assertSame(['max_id' => '7163058'], $page->next);
        self::assertSame(['min_id' => '7275607'], $page->previous);
    }

    public function testCursorAsksForTheNextPageOfTheSameRequest(): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: ['Link' => self::LINK]);
        $this->mastodon->willReturnJson([]);
        $first = $this->api->getPage('/notifications', ['limit' => 2, 'types' => ['mention', 'poll'], 'max_id' => '9']);
        self::assertNotNull($first->next);

        $this->api->getPage('/notifications', $first->next);

        self::assertSame(
            'limit=2&types%5B%5D=mention&types%5B%5D=poll&max_id=7163058',
            $this->mastodon->lastRequest()->getUri()->getQuery(),
        );
    }

    public function testCursorNeverMixesBothDirections(): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: ['Link' => self::LINK]);

        $page = $this->api->getPage('/timelines/home', ['limit' => 5, 'max_id' => '9', 'since_id' => '1']);

        self::assertSame(['limit' => 5, 'max_id' => '7163058'], $page->next);
        self::assertSame(['limit' => 5, 'min_id' => '7275607'], $page->previous);
    }

    public function testCursorTakesTheParametersRepeatedByTheInstance(): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: [
            'Link' => '<https://mastodon.social/api/v1/notifications?limit=40&types[]=mention&max_id=5>; rel="next"',
        ]);

        $page = $this->api->getPage('/notifications', ['limit' => 80, 'types' => ['mention']]);

        self::assertSame(['limit' => '40', 'types' => ['mention'], 'max_id' => '5'], $page->next);
        self::assertNull($page->previous);
    }

    public function testOnlyTheQueryOfALinkIsUsed(): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: [
            'Link' => '<https://evil.example/steal?max_id=5>; rel="next"',
        ]);
        $this->mastodon->willReturnJson([]);
        $first = $this->api->getPage('/accounts/1/followers');
        self::assertSame(['max_id' => '5'], $first->next);

        $this->api->getPage('/accounts/1/followers', $first->next);

        self::assertSame(
            'https://mastodon.social/api/v1/accounts/1/followers?max_id=5',
            (string) $this->mastodon->lastRequest()->getUri(),
        );
    }

    #[DataProvider('responsesWithoutUsableLink')]
    public function testWithoutUsableLinkThereIsNoOtherPage(?string $link): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: $link === null ? [] : ['Link' => $link]);

        $page = $this->api->getPage('/accounts/1/followers', ['limit' => 2]);

        self::assertSame(self::FOLLOWERS, $page->items);
        self::assertNull($page->next);
        self::assertNull($page->previous);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function responsesWithoutUsableLink(): iterable
    {
        yield 'no header' => [null];
        yield 'empty header' => [''];
        yield 'not a link' => ['max_id=5'];
        yield 'link without parameters' => ['<https://mastodon.social/api/v1/accounts/1/followers>; rel="next"'];
        yield 'other relation' => ['<https://mastodon.social/api/v1/accounts/1/followers?max_id=5>; rel="last"'];
    }

    public function testPageTellsTheRateLimit(): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: [
            'X-RateLimit-Limit' => '300',
            'X-RateLimit-Remaining' => '299',
            'X-RateLimit-Reset' => '2026-12-11T10:55:00.123456Z',
        ]);

        $rateLimit = $this->api->getPage('/accounts/1/followers')->rateLimit;

        self::assertNotNull($rateLimit);
        self::assertSame(300, $rateLimit->limit);
        self::assertSame(299, $rateLimit->remaining);
        self::assertSame('2026-12-11T10:55:00+00:00', $rateLimit->resetAt?->format(DATE_ATOM));
    }

    #[DataProvider('resetValues')]
    public function testRateLimitResetIsReadWhenItIsClear(string $reset, ?string $expected): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: [
            'X-RateLimit-Limit' => '300',
            'X-RateLimit-Remaining' => '0',
            'X-RateLimit-Reset' => $reset,
        ]);

        $rateLimit = $this->api->getPage('/accounts/1/followers')->rateLimit;

        self::assertSame(0, $rateLimit?->remaining);
        self::assertSame($expected, $rateLimit->resetAt?->format(DATE_ATOM));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function resetValues(): iterable
    {
        yield 'iso 8601 without fraction' => ['2026-12-11T10:55:00Z', '2026-12-11T10:55:00+00:00'];
        yield 'iso 8601 with an offset' => ['2026-12-11T11:55:00+01:00', '2026-12-11T11:55:00+01:00'];
        yield 'unix timestamp' => ['1797000000', '2026-12-11T14:40:00+00:00'];
        yield 'empty' => ['', null];
        yield 'words' => ['tomorrow', null];
        yield 'seconds to wait are not a date' => ['42', null];
        yield 'fraction of seconds' => ['12.5', null];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('incompleteRateLimits')]
    public function testWithoutBothCountersThereIsNoRateLimit(array $headers): void
    {
        $this->mastodon->willReturnJson(self::FOLLOWERS, headers: $headers);

        self::assertNull($this->api->getPage('/accounts/1/followers')->rateLimit);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function incompleteRateLimits(): iterable
    {
        yield 'no header' => [[]];
        yield 'only the limit' => [['X-RateLimit-Limit' => '300']];
        yield 'not a number' => [['X-RateLimit-Limit' => 'many', 'X-RateLimit-Remaining' => '1']];
    }

    public function testRefusalForTooManyRequestsTellsWhenToRetry(): void
    {
        $this->mastodon->willReturnJson(['error' => 'Too many requests'], 429, [
            'X-RateLimit-Limit' => '300',
            'X-RateLimit-Remaining' => '0',
            'X-RateLimit-Reset' => '2026-12-11T10:55:00.000000Z',
        ]);

        try {
            $this->api->get('/timelines/home');
            self::fail('An ApiException was expected.');
        } catch (ApiException $e) {
            self::assertSame(429, $e->statusCode);
            self::assertSame(0, $e->rateLimit?->remaining);
            self::assertSame('2026-12-11T10:55:00+00:00', $e->rateLimit->resetAt?->format(DATE_ATOM));
        }
    }

    public function testRefusalWithoutRateLimitHeadersHasNone(): void
    {
        $this->mastodon->willReturnJson(['error' => 'Record not found'], 404);

        try {
            $this->api->getPage('/accounts/0/followers');
            self::fail('An ApiException was expected.');
        } catch (ApiException $e) {
            self::assertNull($e->rateLimit);
        }
    }
}
