<?php

declare(strict_types=1);

namespace Colorfield\Mastodon\Tests\Support;

use RuntimeException;

/**
 * Runs tests/MockServer/router.php with the PHP built-in server, on a free port.
 *
 * Use it for what only real HTTP proves: requests that depend on each other (PKCE, revocation),
 * encoding, an unreachable instance. It does not replace the tests with FakeMastodon: a server
 * that tolerates a missing parameter does not report it.
 */
final class MockServer
{
    private const STARTUP_TIMEOUT = 10.0;

    /**
     * @param resource $process
     */
    private function __construct(
        public readonly string $url,
        private $process,
        private readonly string $directory,
    ) {
    }

    /**
     * @param self|null $streaming Host that streams the events of this instance. Both share the same state.
     */
    public static function start(?self $streaming = null): self
    {
        $directory = sys_get_temp_dir() . '/mastodon-mock-' . bin2hex(random_bytes(8));
        mkdir($directory, 0700);

        $address = self::freeAddress();
        $log = ['file', $directory . '/server.log', 'a'];
        $process = proc_open(
            [PHP_BINARY, '-S', $address, dirname(__DIR__) . '/MockServer/router.php'],
            [['file', '/dev/null', 'r'], $log, $log],
            $pipes,
            null,
            [
                'MOCK_SERVER_STATE' => ($streaming->directory ?? $directory) . '/state.json',
                'MOCK_SERVER_STREAMING' => $streaming->url ?? '',
            ] + getenv(),
        );
        if ($process === false) {
            throw new RuntimeException('The mock server could not be started.');
        }

        $server = new self('http://' . $address, $process, $directory);
        $deadline = microtime(true) + self::STARTUP_TIMEOUT;
        while (@file_get_contents($server->url . '/health') === false) {
            if (microtime(true) > $deadline || !proc_get_status($process)['running']) {
                $output = (string) file_get_contents($directory . '/server.log');
                $server->stop();
                throw new RuntimeException("The mock server did not start:\n" . $output);
            }
            usleep(20_000);
        }

        return $server;
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    private static function freeAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = $socket === false ? false : stream_socket_get_name($socket, false);
        if ($socket === false || $address === false) {
            throw new RuntimeException('No free port for the mock server.');
        }
        fclose($socket);

        return $address;
    }
}
