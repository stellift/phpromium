<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class Response
{
    /** @param array<string,string> $headers */
    public function __construct(
        public readonly string $url,
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
        public readonly string $statusText = '',
    ) {}

    public function type(): string
    {
        return $this->headers['content-type'] ?? '';
    }

    public function isRedirect(): bool
    {
        return in_array($this->status, [301, 302, 303, 307, 308], true) && isset($this->headers['location']);
    }
}
