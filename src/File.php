<?php

declare(strict_types=1);

namespace Colorfield\Mastodon;

use Closure;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use Psr\Http\Message\StreamInterface;

/**
 * A file to send to an instance, as the parameter of an endpoint that expects one.
 */
final readonly class File
{
    /**
     * @param string $name Its extension gives the type of the file.
     * @param Closure(): StreamInterface $open
     */
    private function __construct(
        public string $name,
        private Closure $open,
    ) {
    }

    /**
     * @param string $path Path of a local file. It is read when the request is sent.
     * @param string|null $name Defaults to the one of the path. Define it if the path has no extension,
     *                          like the temporary file of a form.
     *
     * @throws InvalidArgumentException If the file cannot be read.
     */
    public static function fromPath(string $path, ?string $name = null): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException(sprintf('The file "%s" cannot be read.', $path));
        }

        return new self(
            $name ?? basename($path),
            static fn (): StreamInterface => Utils::streamFor(Utils::tryFopen($path, 'rb')),
        );
    }

    /**
     * @param string $contents For a file that is not on the disk, like a generated image.
     */
    public static function fromContents(string $contents, string $name): self
    {
        return new self($name, static fn (): StreamInterface => Utils::streamFor($contents));
    }

    /**
     * @internal
     */
    public function open(): StreamInterface
    {
        return ($this->open)();
    }
}
