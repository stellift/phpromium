<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\CssString;
use Phpromium\Css\Splitter;

final class BackgroundLayer
{
    private const MAX_CACHED = 2000;
    private const DEFAULTS = [
        'size' => 'auto',
        'position' => '0% 0%',
        'repeat' => 'repeat',
        'origin' => 'padding-box',
        'clip' => 'border-box',
    ];

    /** @var array<string,list<BackgroundLayer>> */
    private static array $parsed = [];

    private function __construct(
        public readonly string $image,
        public readonly ?Gradient $gradient,
        public readonly ?string $url,
        public readonly string $size,
        public readonly Position $position,
        public readonly string $repeatX,
        public readonly string $repeatY,
        public readonly string $origin,
        public readonly string $clip,
    ) {}

    /**
     * @param array<string,mixed> $style
     * @return list<BackgroundLayer>
     */
    public static function fromStyle(array $style, string $prefix = 'background'): array
    {
        $images = $style["$prefix-image"] ?? 'none';
        if ($images === 'none' || $images === '') {
            return [];
        }
        $properties = [];
        foreach (self::DEFAULTS as $property => $default) {
            $properties[] = $style["$prefix-$property"] ?? ($prefix === 'mask' && $property === 'origin' ? 'border-box' : $default);
        }
        if (isset($style["$prefix-position-x"]) || isset($style["$prefix-position-y"])) {
            $properties[1] = self::joinAxes($style["$prefix-position-x"] ?? '0%', $style["$prefix-position-y"] ?? '0%');
        }
        if (count(self::$parsed) >= self::MAX_CACHED) {
            self::$parsed = [];
        }

        return self::$parsed["$images|{$style['color']}|" . implode('|', $properties)] ??= self::parse($images, $style['color'], $properties);
    }

    private static function joinAxes(string $horizontal, string $vertical): string
    {
        $rows = Splitter::split($vertical, ',');
        $joined = [];
        foreach (Splitter::split($horizontal, ',') as $index => $column) {
            $joined[] = $column . ' ' . $rows[$index % count($rows)];
        }

        return implode(',', $joined);
    }

    /**
     * @param list<string> $properties
     * @return list<BackgroundLayer>
     */
    private static function parse(string $images, string $currentColor, array $properties): array
    {
        $lists = array_map(static fn(string $value) => Splitter::split($value, ','), $properties);
        $layers = [];
        foreach (Splitter::split($images, ',') as $index => $image) {
            $gradient = Gradient::parse($image, $currentColor);
            $url = self::parseUrl($image);
            if ($gradient === null && $url === null) {
                continue;
            }
            [$size, $position, $repeat, $origin, $clip] = array_map(static fn(array $list) => $list[$index % count($list)], $lists);
            [$repeatX, $repeatY] = self::parseRepeat($repeat);
            $layers[] = new self("$image|$currentColor", $gradient, $url, $size, Position::parse($position), $repeatX, $repeatY, $origin, $clip);
        }

        return $layers;
    }

    private static function parseUrl(string $image): ?string
    {
        return preg_match('/^url\(\s*(["\']?)(.*?)\1\s*\)$/is', $image, $match) && $match[2] !== '' ? CssString::unescape($match[2]) : null;
    }

    /** @return array{string,string} */
    private static function parseRepeat(string $value): array
    {
        $parts = Splitter::split($value, ' ');

        return match ($parts[0]) {
            'repeat-x' => ['repeat', 'no-repeat'],
            'repeat-y' => ['no-repeat', 'repeat'],
            default => [$parts[0], $parts[1] ?? $parts[0]],
        };
    }
}
