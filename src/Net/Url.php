<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class Url
{
    private const ABSOLUTE = '~^[a-z][a-z0-9+.-]*:~i';
    private const HIERARCHICAL = '~^([a-z][a-z0-9+.-]*:)//([^/?#]*)([^?#]*)~i';

    public static function resolve(string $base, string $reference): string
    {
        $reference = trim($reference);
        if ($reference === '') {
            return $base;
        }
        if (preg_match(self::ABSOLUTE, $reference)) {
            return $reference;
        }
        $base = self::withoutFragment($base);
        if ($reference[0] === '#') {
            return $base . $reference;
        }
        if (!preg_match(self::HIERARCHICAL, $base, $match)) {
            return $reference;
        }
        [, $scheme, $authority, $basePath] = $match;
        if (str_starts_with($reference, '//')) {
            return $scheme . $reference;
        }
        if ($reference[0] === '?') {
            return "$scheme//$authority$basePath$reference";
        }
        preg_match('/^([^?#]*)(.*)$/s', $reference, $parts);
        [, $path, $suffix] = $parts;
        $directory = substr($basePath, 0, (int) strrpos($basePath, '/'));

        return "$scheme//$authority" . self::normalizePath($path[0] === '/' ? $path : "$directory/$path") . $suffix;
    }

    private static function normalizePath(string $path): string
    {
        $segments = explode('/', $path);
        $last = array_key_last($segments);
        $result = [];
        foreach ($segments as $index => $segment) {
            if ($segment !== '.' && $segment !== '..') {
                $result[] = $segment;
                continue;
            }
            if ($segment === '..' && count($result) > 1) {
                array_pop($result);
            }
            if ($index === $last) {
                $result[] = '';
            }
        }

        return '/' . ltrim(implode('/', $result), '/');
    }

    public static function withoutFragment(string $url): string
    {
        return explode('#', $url, 2)[0];
    }

    public static function fragment(string $url): string
    {
        return explode('#', $url, 2)[1] ?? '';
    }

    public static function origin(string $url): string
    {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme !== 'http' && $scheme !== 'https') {
            return 'null';
        }
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $port = $parts['port'] ?? $defaultPort;

        return "$scheme://" . strtolower($parts['host'] ?? '') . ($port === $defaultPort ? '' : ":$port");
    }

    public static function isHttp(string $url): bool
    {
        return preg_match('~^https?://~i', $url) === 1;
    }

    public static function isLocalFile(string $url): bool
    {
        return stripos($url, 'file:') === 0;
    }

    public static function fromUserInput(string $input): string
    {
        $input = trim($input);

        return match (1) {
            preg_match('~^(https?://|file://|about:|data:)~i', $input) => $input,
            preg_match('~^localhost(:\d+)?(/|$)~', $input) => "http://$input",
            preg_match('~^[^\s/]+\.[^\s]+$~', $input) => "https://$input",
            default => 'https://html.duckduckgo.com/html/?q=' . urlencode($input),
        };
    }
}
