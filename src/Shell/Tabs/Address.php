<?php

declare(strict_types=1);

namespace Phpromium\Shell\Tabs;

use Phpromium\Browser\PageLoader;
use Phpromium\Shell\InternalPages;

final class Address
{
    public static function wanted(string $url): string
    {
        return str_starts_with($url, InternalPages::CRASH_URL . '?') ? rawurldecode(substr($url, strlen(InternalPages::CRASH_URL) + 1)) : $url;
    }

    public static function describe(string $url): string
    {
        $url = self::wanted($url);
        if ($url === '' || str_starts_with($url, PageLoader::HOME_URL)) {
            return 'Start page';
        }
        $host = self::host($url);
        if ($host !== '') {
            return $host;
        }

        return str_starts_with($url, 'file:') ? rawurldecode(basename((string) preg_replace('/[?#].*/', '', $url))) : substr($url, 0, 80);
    }

    public static function host(string $url): string
    {
        return preg_match('~^https?://(?:[^/@]*@)?(?:www\.)?([^/?#]+)~i', $url, $match) ? strtolower($match[1]) : '';
    }

    public static function compact(string $url): string
    {
        return rtrim((string) preg_replace('~^(https?|file)://(www\.)?~i', '', $url), '/');
    }

    /** @return array{string,string} the host and what follows it, as a person reads them */
    public static function parts(string $url): array
    {
        if (preg_match('~^https?://(?:[^/@]*@)?(?:www\.)?([^/?#]+)(.*)$~is', $url, $match) !== 1) {
            return ['', self::readable($url)];
        }

        return [strtolower($match[1]), $match[2] === '/' ? '' : self::readable($match[2])];
    }

    private static function readable(string $text): string
    {
        $decoded = rawurldecode($text);

        return preg_match('/^[^\p{C}\p{Z}]*$/u', $decoded) === 1 ? $decoded : $text;
    }

    public static function editable(string $url): string
    {
        return str_starts_with($url, PageLoader::HOME_URL) ? '' : self::wanted($url);
    }
}
