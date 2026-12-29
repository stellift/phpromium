<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class CookieJar
{
    /** @var array<string,array<string,string>> */
    private array $cookies = [];

    public function store(string $origin, string $header): void
    {
        [$name, $value] = explode('=', explode(';', $header)[0], 2) + [1 => ''];
        $this->cookies[$origin][trim($name)] = $value;
    }

    public function header(string $origin): string
    {
        $pairs = [];
        foreach ($this->cookies[$origin] ?? [] as $name => $value) {
            $pairs[] = "$name=$value";
        }

        return implode('; ', $pairs);
    }
}
