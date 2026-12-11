<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

use Colorfield\Mastodon\OAuth\Scope;
use InvalidArgumentException;

/**
 * Describes the software that talks to Mastodon, as it presents itself to users.
 *
 * It is the same on every instance, and holds no secret: registering it on an
 * instance gives the client credentials of that instance, see MastodonOAuth.
 */
final readonly class Application
{
    /**
     * Makes Mastodon display the authorization code instead of redirecting.
     */
    public const OUT_OF_BAND_URI = 'urn:ietf:wg:oauth:2.0:oob';

    /**
     * @var non-empty-list<string>
     */
    public array $scopes;

    /**
     * @param string $name Displayed to the user when authorizing.
     * @param array<Scope|string> $scopes Scopes, including granular ones like 'read:accounts'.
     * @param string $redirectUri Where the user is sent back with the authorization code.
     * @param string|null $website Displayed next to the name.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $name,
        array $scopes = [Scope::Read, Scope::Write],
        public string $redirectUri = self::OUT_OF_BAND_URI,
        public ?string $website = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('The application name cannot be empty.');
        }

        $this->scopes = self::normalizeScopes($scopes);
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
