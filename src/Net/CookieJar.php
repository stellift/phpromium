<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class CookieJar
{
    private const PUBLIC_SUFFIX = '/^(?:[^.]+|(?:co|com|net|org|gov|edu|ac|or|ne|go)\.[a-z]{2})$/';

    /** @var array<string,Cookie> */
    private array $cookies = [];

    public function store(string $url, string $header, bool $isFromScript = false): void
    {
        $cookie = self::parse($url, $header);
        if ($cookie === null || ($isFromScript && $cookie->isHttpOnly)) {
            return;
        }
        $identity = $cookie->identity();
        if ($isFromScript && ($this->cookies[$identity] ?? null)?->isHttpOnly) {
            return;
        }
        if ($cookie->isExpired()) {
            unset($this->cookies[$identity]);
        } else {
            $this->cookies[$identity] = $cookie;
        }
    }

    /** @return array<string,Cookie> */
    public function all(): array
    {
        return $this->cookies;
    }

    public function replaceWith(self $other): void
    {
        $this->cookies = $other->cookies;
    }

    /**
     * @param array<string,Cookie> $previous
     * @return array{array<string,Cookie>,list<string>} cookies that are new or different and the identities of those that are gone
     */
    public function changesSince(array $previous): array
    {
        return [
            array_filter($this->cookies, static fn(Cookie $cookie, string $identity) => ($previous[$identity] ?? null) !== $cookie, ARRAY_FILTER_USE_BOTH),
            array_keys(array_diff_key($previous, $this->cookies)),
        ];
    }

    /**
     * @param array<string,Cookie> $changed
     * @param list<string> $removed
     */
    public function apply(array $changed, array $removed): void
    {
        $this->cookies = array_diff_key(array_replace($this->cookies, $changed), array_flip($removed));
    }

    public function storeFromScript(string $url, string $text): void
    {
        $this->store($url, $text, true);
    }

    private static function parse(string $url, string $header): ?Cookie
    {
        [$host, $path, $isSecure] = self::describe($url);
        $parts = explode(';', $header);
        $pair = array_shift($parts);
        [$name, $value] = str_contains($pair, '=') ? array_map(trim(...), explode('=', $pair, 2)) : ['', trim($pair)];
        $attributes = [];
        foreach ($parts as $part) {
            [$key, $content] = array_map(trim(...), explode('=', $part, 2)) + [1 => ''];
            $attributes[strtolower($key)] = $content;
        }
        $domain = strtolower(ltrim($attributes['domain'] ?? '', '.'));
        $isForeign = $domain !== '' && $domain !== $host && (!str_ends_with($host, ".$domain") || preg_match(self::PUBLIC_SUFFIX, $domain));
        if (($name === '' && $value === '') || $isForeign || (isset($attributes['secure']) && !$isSecure)) {
            return null;
        }
        $declaredPath = $attributes['path'] ?? '';

        return new Cookie(
            $name,
            $value,
            $domain === '' ? $host : $domain,
            $domain === '',
            str_starts_with($declaredPath, '/') ? $declaredPath : (dirname($path) === '.' ? '/' : dirname("$path-")),
            isset($attributes['secure']),
            isset($attributes['httponly']),
            self::expiry($attributes),
        );
    }

    /** @param array<string,string> $attributes */
    private static function expiry(array $attributes): ?float
    {
        if (is_numeric($attributes['max-age'] ?? null)) {
            return microtime(true) + (float) $attributes['max-age'];
        }
        $time = isset($attributes['expires']) ? strtotime(str_replace('-', ' ', $attributes['expires'])) : false;

        return $time === false ? null : (float) $time;
    }

    /** @return array{string,string,bool} */
    private static function describe(string $url): array
    {
        $parts = parse_url($url) ?: [];

        return [strtolower($parts['host'] ?? ''), $parts['path'] ?? '/', strtolower($parts['scheme'] ?? '') === 'https'];
    }

    public function header(string $url): string
    {
        return $this->join($url, true);
    }

    public function visibleTo(string $url): string
    {
        return $this->join($url, false);
    }

    private function join(string $url, bool $includesHttpOnly): string
    {
        [$host, $path, $isSecure] = self::describe($url);
        $pairs = [];
        foreach ($this->cookies as $identity => $cookie) {
            if ($cookie->isExpired()) {
                unset($this->cookies[$identity]);
            } elseif (($includesHttpOnly || !$cookie->isHttpOnly) && $cookie->appliesTo($host, $path, $isSecure)) {
                $pairs[] = $cookie->name === '' ? $cookie->value : "{$cookie->name}={$cookie->value}";
            }
        }

        return implode('; ', $pairs);
    }
}
