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
        public readonly bool $sendsCredentials = true,
        public ?string $referrer = null,
        public readonly ?string $scriptKind = null,
    ) {}

    public static function form(string $url, string $body): self
    {
        return new self($url, 'POST', ['Content-Type' => 'application/x-www-form-urlencoded'], $body);
    }

    /** @param list<array{string,string}> $entries */
    public static function multipart(string $url, array $entries): self
    {
        $boundary = '----FormBoundary' . bin2hex(random_bytes(12));
        $body = '';
        foreach ($entries as [$name, $value]) {
            $name = strtr($name, ['"' => '%22', "\r" => '%0D', "\n" => '%0A']);
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }

        return new self($url, 'POST', ['Content-Type' => "multipart/form-data; boundary=$boundary"], "$body--$boundary--\r\n");
    }

    public function isCrossOrigin(): bool
    {
        return $this->requiredOrigin !== null && Url::origin($this->url) !== $this->requiredOrigin;
    }

    public function referrerHeader(): string
    {
        if ($this->referrer === null || !Url::isHttp($this->referrer) || (stripos($this->referrer, 'https:') === 0 && stripos($this->url, 'https:') !== 0)) {
            return '';
        }
        $origin = Url::origin($this->referrer);

        return $origin === Url::origin($this->url) ? preg_replace('~^(\w+://)[^/@]*@~', '$1', Url::withoutFragment($this->referrer)) : "$origin/";
    }

    public function redirectedTo(string $url, int $status): void
    {
        $this->url = $url;
        if ($status < 307 && $this->method !== 'HEAD') {
            $this->method = 'GET';
            $this->body = '';
            unset($this->headers['Content-Type'], $this->headers['content-type']);
        }
    }
}
