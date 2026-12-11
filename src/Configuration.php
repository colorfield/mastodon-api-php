<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

use Colorfield\Mastodon\OAuth\Scope;
use InvalidArgumentException;

/**
 * Describes the client application and the Mastodon instance it talks to.
 *
 * Holds no secret: the client credentials and the access token are separate
 * objects, see MastodonOAuth.
 */
final readonly class Configuration
{
    /**
     * Makes Mastodon display the authorization code instead of redirecting.
     */
    public const OUT_OF_BAND_URI = 'urn:ietf:wg:oauth:2.0:oob';

    private const LOCAL_HOSTS = ['localhost', '127.0.0.1'];

    /**
     * Instance URL without trailing slash. Example: https://mastodon.social
     */
    public string $baseUrl;

    /**
     * @var non-empty-list<string>
     */
    public array $scopes;

    /**
     * @param string $clientName Application name, displayed to the user when authorizing.
     * @param string $instance Instance domain or URL. Example: mastodon.social
     * @param array<Scope|string> $scopes Scopes, including granular ones like 'read:accounts'.
     * @param string $redirectUri Where the user is sent back with the authorization code.
     * @param string|null $website Application website, displayed next to its name.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $clientName,
        string $instance,
        array $scopes = [Scope::Read, Scope::Write],
        public string $redirectUri = self::OUT_OF_BAND_URI,
        public ?string $website = null,
    ) {
        if (trim($clientName) === '') {
            throw new InvalidArgumentException('The client name cannot be empty.');
        }

        $this->baseUrl = self::normalizeInstance($instance);
        $this->scopes = self::normalizeScopes($scopes);
    }

    private static function normalizeInstance(string $instance): string
    {
        $url = strtolower(trim($instance));
        if (!str_contains($url, '://')) {
            $url = 'https://' . $url;
        }

        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        if (
            $parts === false
            || preg_match('/^[^\s\/]+$/D', $host) !== 1
            || trim($parts['path'] ?? '', '/') !== ''
            || array_intersect_key($parts, ['user' => 1, 'pass' => 1, 'query' => 1, 'fragment' => 1]) !== []
        ) {
            throw new InvalidArgumentException(
                sprintf('"%s" is not a valid instance, expected a domain like mastodon.social.', $instance)
            );
        }

        $scheme = $parts['scheme'] ?? '';
        if ($scheme !== 'https' && !($scheme === 'http' && in_array($host, self::LOCAL_HOSTS, true))) {
            throw new InvalidArgumentException(sprintf('The instance "%s" must use https.', $instance));
        }

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * @param array<Scope|string> $scopes
     *
     * @return non-empty-list<string>
     */
    private static function normalizeScopes(array $scopes): array
    {
        $values = [];
        foreach ($scopes as $scope) {
            $value = $scope instanceof Scope ? $scope->value : $scope;
            if (preg_match('/^[a-z_]+(:[a-z_]+)*$/D', $value) !== 1) {
                throw new InvalidArgumentException(
                    sprintf('"%s" is not a valid scope, expected a value like read or read:accounts.', $value)
                );
            }
            if (!in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        if ($values === []) {
            throw new InvalidArgumentException('At least one scope is required.');
        }

        return $values;
    }
}
