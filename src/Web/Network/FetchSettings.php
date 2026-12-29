<?php

declare(strict_types=1);

namespace Phpromium\Web\Network;

final class FetchSettings
{
    private const FORBIDDEN_HEADERS = '/^(?:host|cookie2?|origin|referer|connection|content-length|transfer-encoding|te|trailer|upgrade|via|date|expect|keep-alive|accept-encoding|user-agent|proxy-.*|sec-.*)$/i';
    private const SIMPLE_METHODS = ['GET', 'HEAD', 'POST'];
    private const SIMPLE_HEADERS = ['accept', 'accept-language', 'content-language'];
    private const SIMPLE_CONTENT_TYPES = '~^(?:application/x-www-form-urlencoded|multipart/form-data|text/plain)\b~i';

    /** @var array<string,string> */
    public readonly array $headers;

    /** @param array<string,string> $headers */
    public function __construct(
        public readonly string $url,
        public readonly string $method,
        array $headers,
        public readonly string $body,
        public readonly string $credentials,
        public readonly string $mode,
        public readonly string $initiator,
    ) {
        $this->headers = array_filter($headers, static fn(string|int $name) => !preg_match(self::FORBIDDEN_HEADERS, (string) $name), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<string> */
    public function unsafeHeaders(): array
    {
        $names = [];
        foreach ($this->headers as $name => $value) {
            $isSimpleType = strtolower((string) $name) === 'content-type' && preg_match(self::SIMPLE_CONTENT_TYPES, $value);
            if (!$isSimpleType && !in_array(strtolower((string) $name), self::SIMPLE_HEADERS, true)) {
                $names[] = strtolower((string) $name);
            }
        }
        sort($names);

        return $names;
    }

    public function needsPreflight(): bool
    {
        return !in_array($this->method, self::SIMPLE_METHODS, true) || $this->unsafeHeaders() !== [];
    }
}
