<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class MediaQuery
{
    private const FONT_SIZE = 16.0;
    private const UNSUPPORTED_MEDIA = '/\b(print|speech|tty)\b/';
    private const SUPPORTED_PREFERENCE = '/prefers-color-scheme\s*:\s*light|hover\s*:\s*hover|pointer\s*:\s*fine|no-preference/';

    public static function matches(string $query): bool
    {
        return trim($query) === ''
            || array_any(explode(',', strtolower($query)), static fn(string $alternative) => self::matchesAlternative(trim($alternative)));
    }

    private static function matchesAlternative(string $alternative): bool
    {
        $isNegated = str_starts_with($alternative, 'not ');
        preg_match_all('/\(([^()]*)\)/', $alternative, $features);
        $isSatisfied = !preg_match(self::UNSUPPORTED_MEDIA, $alternative)
            && array_all($features[1], self::matchesFeature(...));

        return $isSatisfied !== $isNegated;
    }

    private static function matchesFeature(string $feature): bool
    {
        if (preg_match('/^\s*(min|max)-(width|height)\s*:\s*(.+)$/', $feature, $match)) {
            $available = $match[2] === 'width' ? Viewport::$width : Viewport::$height;
            return self::isWithinLimit($available, $match[1] === 'min', $match[3]);
        }
        if (preg_match('/^\s*width\s*([<>]=?)\s*(.+)$/', $feature, $match)) {
            return self::isWithinLimit(Viewport::$width, $match[1][0] === '>', $match[2]);
        }

        return (bool) preg_match(self::SUPPORTED_PREFERENCE, $feature);
    }

    private static function isWithinLimit(float $available, bool $isMinimum, string $limit): bool
    {
        $pixels = Length::resolve($limit, self::FONT_SIZE, 0) ?? 0.0;

        return $isMinimum ? $available >= $pixels : $available <= $pixels;
    }
}
