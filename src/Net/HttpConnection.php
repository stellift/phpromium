<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class HttpConnection
{
    private const MAX_RESPONSE = 50 << 20;
    private const MAX_DECOMPRESSED = 100 << 20;
    private const CHUNK = 65536;

    private readonly string $origin;
    private readonly string $host;
    private readonly string $authority;
    private readonly string $target;
    private readonly float $deadline;
    private readonly bool $sendsCookies;
    /** @var resource */
    private $socket;

    public function __construct(private readonly Request $request, private readonly CookieJar $cookies, private readonly bool $isCooperative = false)
    {
        $parts = parse_url($request->url);
        if (!Url::isHttp($request->url) || $parts === false || empty($parts['host'])) {
            throw new NetworkException("Invalid URL: {$request->url}");
        }
        $isSecure = strtolower($parts['scheme']) === 'https';
        $this->origin = Url::origin($request->url);
        $this->sendsCookies = $request->requiredOrigin === null || $request->requiredOrigin === $this->origin;
        $this->host = strtolower($parts['host']);
        $this->authority = $this->host . (isset($parts['port']) ? ":{$parts['port']}" : '');
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? "?{$parts['query']}" : '');
        $this->target = preg_replace_callback('/[^\x21-\x7e]/', static fn(array $match) => rawurlencode($match[0]), $path);
        $this->deadline = microtime(true) + $request->timeout;
        $this->connect($isSecure, $parts['port'] ?? ($isSecure ? 443 : 80));
    }

    private function connect(bool $isSecure, int $port): void
    {
        if ($this->isCooperative && ($socket = CooperativeSocket::connect($this->host, $port, $isSecure, $this->deadline)) !== null) {
            $this->socket = $socket;

            return;
        }
        $context = stream_context_create(['ssl' => ['peer_name' => trim($this->host, '[]'), 'SNI_enabled' => true]]);
        $address = ($isSecure ? 'ssl' : 'tcp') . "://{$this->host}:$port";
        $socket = @stream_socket_client($address, $code, $error, $this->request->timeout, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new NetworkException("Could not connect to {$this->host}" . ($error ? ": $error" : ' (network or TLS failure)'));
        }
        stream_set_blocking($socket, !$this->isCooperative);
        $this->socket = $socket;
    }

    public function exchange(): Response
    {
        $this->send($this->requestHead() . $this->request->body);
        [$head, $body] = $this->receive();
        fclose($this->socket);
        $lines = explode("\r\n", $head);
        [, $status, $statusText] = explode(' ', array_shift($lines), 3) + [1 => '0', 2 => ''];
        $headers = $this->parseHeaders($lines);

        return new Response($this->request->url, (int) $status, $headers, self::decodeBody($headers, $body), $statusText);
    }

    private function requestHead(): string
    {
        $cookie = $this->sendsCookies ? $this->cookies->header($this->origin) : '';
        $headers = [
            'Host' => $this->authority,
            'User-Agent' => 'Mozilla/5.0 (X11; Linux) phpromium/0.2',
            'Accept' => 'text/html,text/css,image/webp,image/png,image/*,*/*;q=0.5',
            'Accept-Language' => 'pt-BR,pt;q=0.9,en;q=0.8',
            'Accept-Encoding' => 'gzip',
            'Connection' => 'close',
            ...($cookie === '' ? [] : ['Cookie' => $cookie]),
            ...($this->request->body === '' && $this->request->method === 'GET' ? [] : ['Content-Length' => (string) strlen($this->request->body)]),
            ...$this->request->headers,
        ];
        $head = "{$this->request->method} {$this->target} HTTP/1.1\r\n";
        foreach ($headers as $name => $value) {
            $head .= preg_replace('/[\r\n]/', '', "$name: $value") . "\r\n";
        }

        return "$head\r\n";
    }

    private function send(string $data): void
    {
        for ($sent = 0; $sent < strlen($data); $sent += $written) {
            if ($this->isCooperative) {
                CooperativeSocket::waitWritable($this->socket, $this->deadline);
            }
            $written = @fwrite($this->socket, substr($data, $sent));
            if (!$written) {
                throw new NetworkException('Connection lost');
            }
        }
    }

    /** @return array{string,string} */
    private function receive(): array
    {
        $data = '';
        $headEnd = false;
        $expected = PHP_INT_MAX;
        while (strlen($data) < $expected && !feof($this->socket)) {
            $chunk = $this->readChunk();
            if ($chunk === false) {
                break;
            }
            $data .= $chunk;
            if (strlen($data) > self::MAX_RESPONSE) {
                throw new NetworkException('Response too large');
            }
            if ($headEnd === false) {
                $headEnd = strpos($data, "\r\n\r\n");
                $expected = $headEnd === false ? PHP_INT_MAX : $this->expectedLength(substr($data, 0, $headEnd));
            }
        }
        if ($headEnd === false) {
            throw new NetworkException("Invalid response from {$this->host}");
        }

        return [substr($data, 0, $headEnd), substr($data, $headEnd + 4)];
    }

    private function readChunk(): string|false
    {
        $remaining = $this->deadline - microtime(true);
        if ($remaining <= 0) {
            throw new NetworkException("Timed out waiting for {$this->host}");
        }
        if ($this->isCooperative) {
            return CooperativeSocket::read($this->socket, self::CHUNK, $this->deadline);
        }
        stream_set_timeout($this->socket, (int) $remaining, (int) (fmod($remaining, 1) * 1e6));

        return @fread($this->socket, self::CHUNK);
    }

    private function expectedLength(string $head): int
    {
        $hasNoBody = $this->request->method === 'HEAD' || preg_match('~^\S+ (?:204|304)\b~', $head);
        if ($hasNoBody) {
            return 0;
        }

        return preg_match('/\r\ncontent-length:\s*(\d+)/i', $head, $match) ? strlen($head) + 4 + (int) $match[1] : PHP_INT_MAX;
    }

    /** @param list<string> $lines @return array<string,string> */
    private function parseHeaders(array $lines): array
    {
        $headers = [];
        foreach ($lines as $line) {
            [$name, $value] = array_map(trim(...), explode(':', $line, 2)) + [1 => ''];
            $name = strtolower($name);
            if ($name !== 'set-cookie') {
                $headers[$name] = $value;
            } elseif ($this->sendsCookies) {
                $this->cookies->store($this->origin, $value);
            }
        }

        return $headers;
    }

    /** @param array<string,string> $headers */
    private static function decodeBody(array $headers, string $body): string
    {
        if (stripos($headers['transfer-encoding'] ?? '', 'chunked') !== false) {
            $body = self::joinChunks($body);
        }
        if ($body === '' || stripos($headers['content-encoding'] ?? '', 'gzip') === false) {
            return $body;
        }
        $decoded = @gzdecode($body, self::MAX_DECOMPRESSED);

        return $decoded === false ? throw new NetworkException('Corrupt gzip response') : $decoded;
    }

    private static function joinChunks(string $body): string
    {
        $result = '';
        $offset = 0;
        while (($lineEnd = strpos($body, "\r\n", $offset)) !== false) {
            $size = (int) @hexdec(trim(explode(';', substr($body, $offset, $lineEnd - $offset))[0]));
            if ($size <= 0) {
                break;
            }
            $result .= substr($body, $lineEnd + 2, $size);
            $offset = $lineEnd + 4 + $size;
        }

        return $result;
    }
}
