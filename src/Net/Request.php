<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class Request
{
    /** @param array<string,string> $headers */
    public function __construct(
        public string $url,
        public string $method = 'GET',
        public array $headers = [],
        public string $body = '',
        public readonly float $timeout = 10,
        public readonly ?string $requiredOrigin = null,
    ) {}

    public static function form(string $url, string $body): self
    {
        return new self($url, 'POST', ['Content-Type' => 'application/x-www-form-urlencoded'], $body);
    }

    public function redirectedTo(string $url, int $status): void
    {
        $this->url = $url;
        if ($status < 307 && $this->method !== 'HEAD') {
            $this->method = 'GET';
            $this->body = '';
            unset($this->headers['Content-Type']);
        }
    }
}
