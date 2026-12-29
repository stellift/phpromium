<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ColorMixer
{
    private const METHOD = '/^in\s+([\w-]+)(?:\s+(shorter|longer|increasing|decreasing)\s+hue)?$/';
    private const HUE_CHANNELS = ['hsl' => 0, 'hwb' => 0, 'lch' => 2, 'oklch' => 2];
    private const TRANSPARENT = [0, 0, 0, 0.0];

    /** @return ?array{int,int,int,float} */
    public static function mix(string $arguments): ?array
    {
        $parts = Splitter::split($arguments, ',');
        if (count($parts) === 2) {
            array_unshift($parts, 'in oklab');
        }
        if (count($parts) !== 3 || !preg_match(self::METHOD, $parts[0], $method)) {
            return null;
        }
        [$first, $firstShare] = self::parseStop($parts[1]);
        [$second, $secondShare] = self::parseStop($parts[2]);
        if ($first === null || $second === null) {
            return null;
        }
        $firstShare ??= $secondShare === null ? .5 : 1 - $secondShare;
        $secondShare ??= 1 - $firstShare;
        $total = $firstShare + $secondShare;
        if ($total <= 0) {
            return null;
        }

        return self::interpolate($method[1], $method[2] ?? 'shorter', $first, $second, $secondShare / $total, min(1.0, $total));
    }

    /** @return array{?array{int,int,int,float},?float} */
    private static function parseStop(string $source): array
    {
        $share = null;
        $color = null;
        foreach (Splitter::split($source, ' ') as $part) {
            if (preg_match('/^([\d.]+)%$/', $part, $match)) {
                $share = (float) $match[1] / 100;
            } else {
                $color = $part === 'transparent' ? self::TRANSPARENT : Color::parse($part);
            }
        }

        return [$color, $share];
    }

    /**
     * @param array{int,int,int,float} $first
     * @param array{int,int,int,float} $second
     * @return array{int,int,int,float}
     */
    private static function interpolate(string $space, string $hueMethod, array $first, array $second, float $progress, float $alphaScale): array
    {
        $space = $space === 'srgb' ? 'rgb' : $space;
        $from = ColorSpace::fromRgb($space, $first);
        $to = ColorSpace::fromRgb($space, $second);
        $alpha = $first[3] * (1 - $progress) + $second[3] * $progress;
        $hueChannel = self::HUE_CHANNELS[$space] ?? null;
        $channels = [];
        foreach ($from as $index => $start) {
            if ($index === $hueChannel) {
                $channels[] = self::mixHue($start, $to[$index], $first[3], $second[3], $progress, $hueMethod);
            } else {
                $channels[] = $alpha > 0 ? ($start * $first[3] * (1 - $progress) + $to[$index] * $second[3] * $progress) / $alpha : 0.0;
            }
        }

        return ColorSpace::toRgb($space, $channels, round($alpha * $alphaScale, 6));
    }

    private static function mixHue(float $from, float $to, float $fromAlpha, float $toAlpha, float $progress, string $method): float
    {
        if ($fromAlpha <= 0 || $toAlpha <= 0) {
            return $fromAlpha <= 0 ? $to : $from;
        }
        $distance = fmod($to - $from + 720, 360);
        $isReversed = match ($method) {
            'longer' => $distance > 0 && $distance < 180,
            'increasing' => false,
            'decreasing' => $distance > 0,
            default => $distance > 180,
        };

        return $from + ($isReversed ? $distance - 360 : $distance) * $progress;
    }
}
