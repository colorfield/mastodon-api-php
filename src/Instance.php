<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

use InvalidArgumentException;

/**
 * A Mastodon server, identified by its domain.
 *
 * The url is the same however the domain was written: use it as a key to store
 * what belongs to an instance, like the client credentials.
 */
final readonly class Instance
{
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1'];

    /**
     * URL without trailing slash. Example: https://mastodon.social
     */
    public string $url;

    /**
     * @param string $instance Domain or URL. Example: mastodon.social
     *
     * @throws InvalidArgumentException
     */
    public function __construct(string $instance)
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

        $this->url = $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * @internal Lets the library accept a domain wherever it expects an instance.
     */
    public static function from(self|string $instance): self
    {
        return $instance instanceof self ? $instance : new self($instance);
    }
}
