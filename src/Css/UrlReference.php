<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Net\Url;

final class UrlReference
{
    private const FUNCTION = '/(?<![\w-])url\(\s*("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|(?:[^)\\\\"\']|\\\\.)*)\s*\)/is';

    public static function resolve(string $reference, string $baseUrl): string
    {
        $reference = trim($reference);
        $isIndependent = $baseUrl === '' || $reference === '' || $reference[0] === '#' || str_starts_with(strtolower(substr($reference, 0, 5)), 'data:');

        return $isIndependent ? $reference : Url::resolve($baseUrl, $reference);
    }

    public static function absolutize(string $value, string $baseUrl): string
    {
        if ($baseUrl === '' || stripos($value, 'url(') === false) {
            return $value;
        }

        return preg_replace_callback(
            self::FUNCTION,
            static fn(array $match) => 'url("' . addcslashes(self::resolve(CssString::unquote($match[1]), $baseUrl), "\"\\\n") . '")',
            $value,
        ) ?? $value;
    }
}
