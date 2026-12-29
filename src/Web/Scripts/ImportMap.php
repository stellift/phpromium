<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Net\Url;

final class ImportMap
{
    /** @var array<string,?string> */
    private array $imports = [];
    /** @var array<string,array<string,?string>> */
    private array $scopes = [];

    public function add(string $source, string $baseUrl): bool
    {
        $map = json_decode($source, true);
        if (!is_array($map)) {
            return false;
        }
        $this->imports += self::normalize($map['imports'] ?? [], $baseUrl);
        foreach (is_array($map['scopes'] ?? null) ? $map['scopes'] : [] as $prefix => $imports) {
            $scope = Url::resolve($baseUrl, (string) $prefix);
            $this->scopes[$scope] = ($this->scopes[$scope] ?? []) + self::normalize($imports, $baseUrl);
        }
        krsort($this->scopes, SORT_STRING);

        return true;
    }

    /** @return array<string,?string> the most specific keys first */
    private static function normalize(mixed $imports, string $baseUrl): array
    {
        $normalized = [];
        foreach (is_array($imports) ? $imports : [] as $specifier => $address) {
            $key = self::parseUrl((string) $specifier, $baseUrl) ?? (string) $specifier;
            $normalized[$key] = is_string($address) ? self::parseUrl($address, $baseUrl) : null;
        }
        krsort($normalized, SORT_STRING);

        return $normalized;
    }

    private static function parseUrl(string $specifier, string $baseUrl): ?string
    {
        if (preg_match('~^(?:/|\./|\.\./)~', $specifier) === 1) {
            return Url::resolve($baseUrl, $specifier);
        }

        return preg_match('~^[a-z][a-z\d+.-]*:~i', $specifier) === 1 ? $specifier : null;
    }

    public function resolve(string $specifier, string $baseUrl): ?string
    {
        $url = self::parseUrl($specifier, $baseUrl);
        $key = $url ?? $specifier;
        foreach ($this->scopes as $prefix => $imports) {
            $isInScope = $prefix === $baseUrl || (str_ends_with($prefix, '/') && str_starts_with($baseUrl, $prefix));
            $match = $isInScope ? self::match($key, $imports) : null;
            if ($match !== null) {
                return $match;
            }
        }

        return self::match($key, $this->imports) ?? $url;
    }

    /** @param array<string,?string> $imports */
    private static function match(string $key, array $imports): ?string
    {
        if (isset($imports[$key])) {
            return $imports[$key];
        }
        foreach ($imports as $prefix => $address) {
            if ($address !== null && str_ends_with((string) $prefix, '/') && str_starts_with($key, (string) $prefix)) {
                return Url::resolve($address, substr($key, strlen((string) $prefix)));
            }
        }

        return null;
    }
}
