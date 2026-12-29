<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class Exchange
{
    private const LONGEST_WAIT = 0.25;

    public readonly string $origin;
    public readonly ResponseReader $reader;
    private readonly string $host;
    private readonly int $port;
    private readonly bool $isSecure;
    private readonly string $message;
    private readonly bool $usesCookies;
    private ?Socket $socket = null;
    private int $sent = 0;
    private float $lastAttempt;
    private float $waited = 0;

    public function __construct(public readonly Request $request, private readonly CookieJar $cookies)
    {
        $parts = parse_url($request->url);
        if (!Url::isHttp($request->url) || $parts === false || empty($parts['host'])) {
            throw new NetworkException("Invalid URL: {$request->url}");
        }
        $this->isSecure = strtolower($parts['scheme']) === 'https';
        $this->host = strtolower($parts['host']);
        $this->port = $parts['port'] ?? ($this->isSecure ? 443 : 80);
        $this->origin = Url::origin($request->url);
        $this->usesCookies = $request->sendsCredentials;
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? "?{$parts['query']}" : '');
        $target = preg_replace_callback('/[^\x21-\x7e]/', static fn(array $match) => rawurlencode($match[0]), $path);
        $this->message = $this->head($target, $this->host . (isset($parts['port']) ? ":{$parts['port']}" : '')) . $request->body;
        $this->lastAttempt = microtime(true);
        $this->reader = new ResponseReader($request->method);
    }

    private function head(string $target, string $authority): string
    {
        $referrer = $this->request->referrerHeader();
        $cookie = $this->usesCookies ? $this->cookies->header($this->request->url) : '';
        $hasBody = $this->request->body !== '' || !in_array($this->request->method, ['GET', 'HEAD', 'OPTIONS'], true);
        $headers = [
            'host' => $authority,
            'user-agent' => 'Mozilla/5.0 (X11; Linux) phpromium/0.2',
            'accept' => 'text/html,text/css,image/png,*/*;q=0.5',
            'accept-language' => 'pt-BR,pt;q=0.9,en;q=0.8',
            'accept-encoding' => 'gzip',
            'connection' => 'keep-alive',
            ...($referrer === '' ? [] : ['referer' => $referrer]),
            ...($cookie === '' ? [] : ['cookie' => $cookie]),
            ...($hasBody ? ['content-length' => (string) strlen($this->request->body)] : []),
            ...array_change_key_case($this->request->headers),
        ];
        $head = "{$this->request->method} $target HTTP/1.1\r\n";
        foreach ($headers as $name => $value) {
            $name = ucwords((string) $name, '-');
            $head .= preg_replace('/[\r\n]/', '', "$name: $value") . "\r\n";
        }

        return "$head\r\n";
    }

    public function open(?Socket $idle): void
    {
        $this->socket = $idle ?? new Socket($this->host, $this->port, $this->isSecure, $this->request->timeout);
    }

    /** @return ?resource */
    public function stream(): mixed
    {
        return $this->socket?->stream;
    }

    public function awaitsWrite(): bool
    {
        return $this->socket->awaitsWrite() || $this->sent < strlen($this->message);
    }

    public function hasStarted(): bool
    {
        return $this->socket !== null;
    }

    public function advance(): bool
    {
        if (!$this->socket->advance()) {
            return false;
        }
        if ($this->sent < strlen($this->message)) {
            $this->sent += $this->socket->write($this->sent === 0 ? $this->message : substr($this->message, $this->sent));
        }
        while (($data = $this->socket->read()) !== '') {
            $this->reader->add($data);
        }
        $isClosed = $this->socket->isClosed();
        if ($isClosed && $this->reader->isEmpty() && $this->socket->isReused) {
            $this->restart();
            return false;
        }
        if ($isClosed && !$this->reader->isComplete(true)) {
            throw new NetworkException("Invalid response from {$this->host}");
        }

        return $this->reader->isComplete($isClosed);
    }

    public function measureWait(): void
    {
        $now = microtime(true);
        $this->waited += min($now - $this->lastAttempt, self::LONGEST_WAIT);
        $this->lastAttempt = $now;
        if ($this->waited > $this->request->timeout) {
            throw new NetworkException("Timed out waiting for {$this->host}");
        }
    }

    private function restart(): void
    {
        $this->socket->close();
        $this->sent = 0;
        $this->open(null);
    }

    public function finish(): Response
    {
        foreach ($this->usesCookies ? $this->reader->cookies : [] as $cookie) {
            $this->cookies->store($this->request->url, $cookie);
        }

        return new Response($this->request->url, $this->reader->status, $this->reader->headers, $this->reader->body(), $this->reader->statusText);
    }

    public function release(): ?Socket
    {
        if ($this->socket === null) {
            return null;
        }
        if (!$this->reader->isComplete(false) || !$this->reader->allowsReuse() || $this->socket->isClosed()) {
            $this->socket->close();
            return null;
        }
        $this->socket->isReused = true;

        return $this->socket;
    }
}
