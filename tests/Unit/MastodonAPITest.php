<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Unit;

use Colorfield\Mastodon\Exception\ApiException;
use Colorfield\Mastodon\Exception\MastodonException;
use Colorfield\Mastodon\Exception\TransportException;
use Colorfield\Mastodon\Exception\UnexpectedResponseException;
use Colorfield\Mastodon\Instance;
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\OAuth\AccessToken;
use Colorfield\Mastodon\Tests\Support\FakeMastodon;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MastodonAPITest extends TestCase
{
    private FakeMastodon $mastodon;

    private MastodonAPI $api;

    protected function setUp(): void
    {
        $this->mastodon = new FakeMastodon();
        $this->api = new MastodonAPI('mastodon.social', new AccessToken('s3cret'), $this->mastodon->client);
    }

    public function testGetReturnsTheDecodedResponse(): void
    {
        $this->mastodon->willReturnJson(['id' => '42', 'username' => 'alice']);

        self::assertSame(
            ['id' => '42', 'username' => 'alice'],
            $this->api->get('/accounts/verify_credentials'),
        );
        self::assertSame('GET', $this->mastodon->lastRequest()->getMethod());
    }

    #[DataProvider('endpoints')]
    public function testEndpointIsResolvedToAUrl(string $endpoint, string $expected): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->get($endpoint);

        self::assertSame($expected, (string) $this->mastodon->lastRequest()->getUri());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function endpoints(): iterable
    {
        yield 'v1 by default' => ['/timelines/home', 'https://mastodon.social/api/v1/timelines/home'];
        yield 'without leading slash' => ['timelines/home', 'https://mastodon.social/api/v1/timelines/home'];
        yield 'explicit version' => ['/v2/search', 'https://mastodon.social/api/v2/search'];
        yield 'alpha version' => ['/v1_alpha/x', 'https://mastodon.social/api/v1_alpha/x'];
        yield 'not a version' => ['/videos/1', 'https://mastodon.social/api/v1/videos/1'];
    }

    public function testInstanceCanBeAnObject(): void
    {
        $this->mastodon->willReturnJson([]);
        $api = new MastodonAPI(new Instance('Mastodon.Example'), client: $this->mastodon->client);

        $api->get('/trends/tags');

        self::assertSame(
            'https://mastodon.example/api/v1/trends/tags',
            (string) $this->mastodon->lastRequest()->getUri(),
        );
    }

    public function testGetSendsParametersInTheQueryString(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->get('/accounts/search', ['q' => 'color field', 'limit' => 10]);

        self::assertSame('q=color%20field&limit=10', $this->mastodon->lastRequest()->getUri()->getQuery());
        self::assertSame('', (string) $this->mastodon->lastRequest()->getBody());
    }

    public function testQueryListsUseTheRailsArraySyntax(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->get('/notifications', ['types' => ['mention', 'poll'], 'q' => 'a[0]=b']);

        self::assertSame(
            'types%5B%5D=mention&types%5B%5D=poll&q=a%5B0%5D%3Db',
            $this->mastodon->lastRequest()->getUri()->getQuery(),
        );
    }

    public function testQueryBooleansAreSentAsWords(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->get('/timelines/public', ['local' => true, 'remote' => false]);

        self::assertSame('local=true&remote=false', $this->mastodon->lastRequest()->getUri()->getQuery());
    }

    public function testDeleteSendsParametersInTheQueryString(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->delete('/lists/1/accounts', ['account_ids' => ['7']]);

        self::assertSame('DELETE', $this->mastodon->lastRequest()->getMethod());
        self::assertSame('account_ids%5B%5D=7', $this->mastodon->lastRequest()->getUri()->getQuery());
    }

    public function testPostSendsParametersAsJson(): void
    {
        $this->mastodon->willReturnJson(['id' => '1']);

        self::assertSame(['id' => '1'], $this->api->post('/statuses', ['status' => 'Hello', 'sensitive' => false]));
        self::assertSame('POST', $this->mastodon->lastRequest()->getMethod());
        self::assertSame(['status' => 'Hello', 'sensitive' => false], $this->mastodon->lastJsonBody());
    }

    public function testPutSendsParametersAsJson(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->put('/statuses/1', ['status' => 'Edited']);

        self::assertSame('PUT', $this->mastodon->lastRequest()->getMethod());
        self::assertSame(['status' => 'Edited'], $this->mastodon->lastJsonBody());
    }

    public function testPatchSendsParametersAsJson(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->patch('/accounts/update_credentials', ['display_name' => 'Alice']);

        self::assertSame('PATCH', $this->mastodon->lastRequest()->getMethod());
        self::assertSame(['display_name' => 'Alice'], $this->mastodon->lastJsonBody());
    }

    public function testPostWithoutParametersHasNoBody(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->post('/notifications/clear');

        self::assertSame('', (string) $this->mastodon->lastRequest()->getBody());
    }

    public function testTokenIsSentAsBearer(): void
    {
        $this->mastodon->willReturnJson([]);

        $this->api->get('/timelines/home');

        self::assertSame('Bearer s3cret', $this->mastodon->lastRequest()->getHeaderLine('Authorization'));
    }

    public function testWithoutTokenRequestsAreAnonymous(): void
    {
        $this->mastodon->willReturnJson([]);
        $api = new MastodonAPI('mastodon.social', client: $this->mastodon->client);

        $api->get('/trends/tags');

        self::assertFalse($this->mastodon->lastRequest()->hasHeader('Authorization'));
    }

    public function testAnySuccessStatusIsAccepted(): void
    {
        $this->mastodon->willReturnJson(['id' => '9', 'url' => null], 202);

        self::assertSame(['id' => '9', 'url' => null], $this->api->get('/media/9'));
    }

    public function testEmptySuccessBodyIsAnEmptyArray(): void
    {
        $this->mastodon->willReturn('', 204);

        self::assertSame([], $this->api->delete('/statuses/1'));
    }

    public function testErrorResponseIsExposed(): void
    {
        $this->mastodon->willReturnJson(['error' => 'This method requires an authenticated user'], 422);

        try {
            $this->api->get('/timelines/public');
            self::fail('An ApiException was expected.');
        } catch (ApiException $e) {
            self::assertSame(422, $e->statusCode);
            self::assertSame(['error' => 'This method requires an authenticated user'], $e->payload);
            self::assertStringContainsString('422', $e->getMessage());
            self::assertStringContainsString('This method requires an authenticated user', $e->getMessage());
        }
    }

    public function testErrorResponseThatIsNotJsonKeepsItsStatus(): void
    {
        $this->mastodon->willReturn('<html>Bad gateway</html>', 502);

        try {
            $this->api->get('/timelines/home');
            self::fail('An ApiException was expected.');
        } catch (ApiException $e) {
            self::assertSame(502, $e->statusCode);
            self::assertSame([], $e->payload);
        }
    }

    #[DataProvider('unusableBodies')]
    public function testUnusableSuccessBodyIsReported(string $body): void
    {
        $this->mastodon->willReturn($body);

        $this->expectException(UnexpectedResponseException::class);

        $this->api->get('/timelines/home');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableBodies(): iterable
    {
        yield 'html' => ['<html>Maintenance</html>'];
        yield 'json scalar' => ['"OK"'];
    }

    public function testNetworkFailureIsWrapped(): void
    {
        $cause = new ConnectException('Connection refused', new Request('GET', 'https://mastodon.social'));
        $this->mastodon->willThrow($cause);

        try {
            $this->api->get('/timelines/home');
            self::fail('A TransportException was expected.');
        } catch (MastodonException $e) {
            self::assertInstanceOf(TransportException::class, $e);
            self::assertSame($cause, $e->getPrevious());
        }
    }
}
