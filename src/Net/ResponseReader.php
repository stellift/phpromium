<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class ResponseReader
{
    private const MAX_RESPONSE = 50 << 20;
    private const MAX_DECOMPRESSED = 100 << 20;

    public int $status = 0;
    public string $statusText = '';
    /** @var array<string,string> */
    public array $headers = [];
    /** @var list<string> */
    public array $cookies = [];
    private string $buffer = '';
    private bool $hasHead = false;
    private ?int $length = null;
    private ?ChunkedDecoder $chunks = null;

    public function __construct(private readonly string $method) {}

    public function add(string $data): void
    {
        if ($this->chunks !== null) {
            $this->chunks->add($data);
        } else {
            $this->buffer .= $data;
        }
        while (!$this->hasHead && ($end = strpos($this->buffer, "\r\n\r\n")) !== false) {
            $head = substr($this->buffer, 0, $end);
            $this->buffer = substr($this->buffer, $end + 4);
            $this->parseHead(explode("\r\n", $head));
        }
        if (strlen($this->chunks->body ?? $this->buffer) > self::MAX_RESPONSE) {
            throw new NetworkException('Response too large');
        }
    }

    /** @param list<string> $lines */
    private function parseHead(array $lines): void
    {
        [, $status, $this->statusText] = explode(' ', array_shift($lines), 3) + [1 => '0', 2 => ''];
        $this->status = (int) $status;
        if ($this->status >= 100 && $this->status < 200) {
            return;
        }
        $this->hasHead = true;
        foreach ($lines as $line) {
            [$name, $value] = array_map(trim(...), explode(':', $line, 2)) + [1 => ''];
            $name = strtolower($name);
            if ($name === 'set-cookie') {
                $this->cookies[] = $value;
            } else {
                $this->headers[$name] = isset($this->headers[$name]) ? "{$this->headers[$name]}, $value" : $value;
            }
        }
        $this->length = match (true) {
            $this->method === 'HEAD', $this->status === 204, $this->status === 304 => 0,
            is_numeric($this->headers['content-length'] ?? null) => (int) $this->headers['content-length'],
            default => null,
        };
        if ($this->length !== 0 && stripos($this->headers['transfer-encoding'] ?? '', 'chunked') !== false) {
            $this->chunks = new ChunkedDecoder();
            $this->chunks->add($this->buffer);
            $this->buffer = '';
        }
    }

    public function isEmpty(): bool
    {
        return !$this->hasHead && $this->buffer === '';
    }

    public function isComplete(bool $isClosed): bool
    {
        return $this->hasHead && match (true) {
            $this->chunks !== null => $this->chunks->isFinished || $isClosed,
            $this->length !== null => strlen($this->buffer) >= $this->length || $isClosed,
            default => $isClosed,
        };
    }

    public function allowsReuse(): bool
    {
        return ($this->length !== null || $this->chunks?->isFinished) && stripos($this->headers['connection'] ?? '', 'close') === false;
    }

    public function body(): string
    {
        $body = $this->chunks?->body ?? $this->buffer;
        $encoding = strtolower($this->headers['content-encoding'] ?? '');
        if ($body === '' || ($encoding !== 'gzip' && $encoding !== 'deflate')) {
            return $body;
        }
        $decoded = $encoding === 'gzip' ? @gzdecode($body, self::MAX_DECOMPRESSED) : (@gzuncompress($body, self::MAX_DECOMPRESSED) ?: @gzinflate($body, self::MAX_DECOMPRESSED));

        return $decoded === false ? throw new NetworkException("Corrupt $encoding response") : $decoded;
    }
}
