<?php

declare(strict_types=1);

namespace Phpromium\Net;

use Fiber;

final class CooperativeSocket
{
    /** @return ?resource */
    public static function connect(string $host, int $port, bool $isSecure, float $deadline)
    {
        $context = stream_context_create(['ssl' => ['peer_name' => trim($host, '[]'), 'SNI_enabled' => true]]);
        $flags = STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT;
        $socket = @stream_socket_client("tcp://$host:$port", $code, $error, $deadline - microtime(true), $flags, $context);
        if ($socket === false) {
            return null;
        }
        stream_set_blocking($socket, false);
        self::waitWritable($socket, $deadline);
        if (stream_socket_get_name($socket, true) === false || ($isSecure && !self::secure($socket, $deadline))) {
            fclose($socket);

            return null;
        }

        return $socket;
    }

    /** @param resource $socket */
    private static function secure($socket, float $deadline): bool
    {
        while (($isSecured = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) === 0) {
            self::waitReadable($socket, $deadline);
        }

        return $isSecured;
    }

    /** @param resource $socket */
    public static function read($socket, int $size, float $deadline): string|false
    {
        while (($chunk = @fread($socket, $size)) === '' && !feof($socket)) {
            self::waitReadable($socket, $deadline);
        }

        return $chunk;
    }

    /** @param resource $socket */
    public static function waitWritable($socket, float $deadline): void
    {
        self::wait($socket, true, $deadline);
    }

    /** @param resource $socket */
    private static function waitReadable($socket, float $deadline): void
    {
        self::wait($socket, false, $deadline);
    }

    /** @param resource $socket */
    private static function wait($socket, bool $isWriting, float $deadline): void
    {
        if (microtime(true) >= $deadline) {
            throw new NetworkException('Timed out');
        }
        Fiber::suspend(new SocketWait($socket, $isWriting, $deadline));
    }
}
