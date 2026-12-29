<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class Socket
{
    private const CHUNK = 262144;

    /** @var resource */
    public readonly mixed $stream;
    public bool $isReused = false;
    private bool $isReady = false;
    private bool $isConnected = false;

    public function __construct(private readonly string $host, int $port, private readonly bool $isSecure, float $timeout)
    {
        $context = stream_context_create(['ssl' => ['peer_name' => trim($host, '[]'), 'SNI_enabled' => true]]);
        $stream = @stream_socket_client("tcp://$host:$port", $code, $error, $timeout, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT, $context);
        if ($stream === false) {
            throw new NetworkException("Could not connect to $host" . ($error ? ": $error" : ''));
        }
        stream_set_blocking($stream, false);
        $this->stream = $stream;
    }

    public function advance(): bool
    {
        if ($this->isReady) {
            return true;
        }
        if (!$this->isConnected) {
            if (@stream_socket_get_name($this->stream, true) === false) {
                throw new NetworkException("Could not connect to {$this->host}");
            }
            $this->isConnected = true;
        }
        $result = $this->isSecure ? @stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) : true;
        if ($result === false) {
            throw new NetworkException("Could not connect to {$this->host} (network or TLS failure)");
        }

        return $this->isReady = $result === true;
    }

    public function awaitsWrite(): bool
    {
        return !$this->isConnected;
    }

    public function write(string $data): int
    {
        $written = @fwrite($this->stream, $data);

        return $written === false ? throw new NetworkException("Connection to {$this->host} lost") : $written;
    }

    public function read(): string
    {
        $data = @fread($this->stream, self::CHUNK);

        return $data === false ? '' : $data;
    }

    public function isClosed(): bool
    {
        return feof($this->stream);
    }

    public function close(): void
    {
        @fclose($this->stream);
    }
}
