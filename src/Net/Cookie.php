<?php

declare(strict_types=1);

namespace Phpromium\Net;

final readonly class Cookie
{
    public function __construct(
        public string $name,
        public string $value,
        public string $domain,
        public bool $isHostOnly,
        public string $path,
        public bool $isSecure,
        public bool $isHttpOnly,
        public ?float $expires,
    ) {}

    public function identity(): string
    {
        return "{$this->domain}\0{$this->path}\0{$this->name}";
    }

    public function isExpired(): bool
    {
        return $this->expires !== null && $this->expires <= microtime(true);
    }

    public function appliesTo(string $host, string $path, bool $isSecure): bool
    {
        $matchesDomain = $host === $this->domain || (!$this->isHostOnly && str_ends_with($host, ".{$this->domain}"));
        $matchesPath = $path === $this->path || (str_starts_with($path, $this->path) && (str_ends_with($this->path, '/') || ($path[strlen($this->path)] ?? '') === '/'));

        return $matchesDomain && $matchesPath && ($isSecure || !$this->isSecure);
    }
}
