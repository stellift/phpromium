<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Uri\InvalidUriException;
use Uri\WhatWg\Url;

final class UrlParts
{
    public const NAMES = ['href', 'protocol', 'username', 'password', 'host', 'hostname', 'port', 'pathname', 'search', 'hash'];
    private const DEFAULT_PORTS = ['http' => 80, 'https' => 443, 'ws' => 80, 'wss' => 443, 'ftp' => 21];

    public static function read(Url $url, string $part): string
    {
        $prefixed = static fn(string $prefix, ?string $value) => $value === null || $value === '' ? '' : $prefix . $value;

        return match ($part) {
            'href' => $url->toAsciiString(),
            'protocol' => $url->getScheme() . ':',
            'username' => $url->getUsername() ?? '',
            'password' => $url->getPassword() ?? '',
            'host' => ($url->getAsciiHost() ?? '') . $prefixed(':', (string) $url->getPort()),
            'hostname' => $url->getAsciiHost() ?? '',
            'port' => (string) $url->getPort(),
            'pathname' => $url->getPath(),
            'search' => $prefixed('?', $url->getQuery()),
            'hash' => $prefixed('#', $url->getFragment()),
            'origin' => self::origin($url),
        };
    }

    private static function origin(Url $url): string
    {
        if ($url->getScheme() === 'blob') {
            $inner = Url::parse($url->getPath());
            return $inner === null ? 'null' : self::origin($inner);
        }

        return isset(self::DEFAULT_PORTS[$url->getScheme()]) ? $url->getScheme() . '://' . self::read($url, 'host') : 'null';
    }

    public static function with(Url $url, string $part, string $value): ?Url
    {
        $trimmed = static fn(string $prefix) => str_starts_with($value, $prefix) ? substr($value, 1) : $value;
        try {
            return match ($part) {
                'href' => Url::parse($value),
                'protocol' => $url->withScheme(explode(':', $value)[0]),
                'username' => $url->withUsername($value),
                'password' => $url->withPassword($value),
                'host' => self::withHost($url, $value),
                'hostname' => $url->withHost($value),
                'port' => $url->withPort($value === '' || (int) $value === (self::DEFAULT_PORTS[$url->getScheme()] ?? null) ? null : (int) $value),
                'pathname' => $url->withPath($value),
                'search' => $url->withQuery($trimmed('?') === '' ? null : $trimmed('?')),
                'hash' => $url->withFragment($trimmed('#') === '' ? null : $trimmed('#')),
            };
        } catch (InvalidUriException) {
            return null;
        }
    }

    private static function withHost(Url $url, string $value): Url
    {
        [$host, $port] = explode(':', $value, 2) + [1 => ''];

        return $url->withHost($host)->withPort($port === '' ? $url->getPort() : (int) $port);
    }
}
