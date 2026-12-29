<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

use Phpromium\Graphics\LayerPixels;

final class ColorSurface
{
    public const SOURCE_IN = 5;
    public const SOFT_LIGHT = 20;

    /** @var array<int,array{float,float,float,float}> premultiplied colors by pixel index */
    public array $pixels = [];

    public function __construct(public readonly int $width, public readonly int $height) {}

    /** @param array{float,float,float,float} $color with straight alpha */
    public function add(int $index, array $color, float $coverage): void
    {
        [$red, $green, $blue, $alpha] = $color;
        $alpha *= $coverage;
        $this->addPremultiplied($index, [$red * $alpha, $green * $alpha, $blue * $alpha, $alpha]);
    }

    /** @param array{float,float,float,float} $color */
    private function addPremultiplied(int $index, array $color): void
    {
        $below = $this->pixels[$index] ?? null;
        if ($below !== null && $color[3] < 1) {
            $remaining = 1 - $color[3];
            $color = [$color[0] + $below[0] * $remaining, $color[1] + $below[1] * $remaining, $color[2] + $below[2] * $remaining, $color[3] + $below[3] * $remaining];
        }
        $this->pixels[$index] = $color;
    }

    /** @param array<int,float> $mask coverage by pixel index */
    public function draw(self $surface, array $mask): void
    {
        foreach ($surface->pixels as $index => $color) {
            $coverage = $mask[$index] ?? 0.0;
            if ($coverage > 0) {
                $this->addPremultiplied($index, array_map(static fn(float $component) => $component * $coverage, $color));
            }
        }
    }

    public function composite(self $source, int $mode): void
    {
        if ($mode === self::SOURCE_IN) {
            $kept = [];
            foreach (array_intersect_key($source->pixels, $this->pixels) as $index => $color) {
                $alpha = $this->pixels[$index][3];
                $kept[$index] = array_map(static fn(float $component) => $component * $alpha, $color);
            }
            $this->pixels = $kept;
            return;
        }
        foreach ($source->pixels as $index => $color) {
            $below = $this->pixels[$index] ?? null;
            if ($mode === self::SOFT_LIGHT && $below !== null && $below[3] > 0 && $color[3] > 0) {
                $color = self::softLight($below, $color);
            }
            $this->addPremultiplied($index, $color);
        }
    }

    /**
     * @param array{float,float,float,float} $below
     * @param array{float,float,float,float} $color
     * @return array{float,float,float,float}
     */
    private static function softLight(array $below, array $color): array
    {
        $lit = [];
        for ($channel = 0; $channel < 3; $channel++) {
            $backdrop = $below[$channel] / $below[3];
            $source = $color[$channel] / $color[3];
            $curve = $backdrop <= 0.25 ? ((16 * $backdrop - 12) * $backdrop + 4) * $backdrop : sqrt($backdrop);
            $blended = $source <= 0.5
                ? $backdrop - (1 - 2 * $source) * $backdrop * (1 - $backdrop)
                : $backdrop + (2 * $source - 1) * ($curve - $backdrop);
            $lit[] = $color[3] * ((1 - $below[3]) * $source + $below[3] * $blended);
        }

        return [...$lit, $color[3]];
    }

    public function toPixels(float $opacity): LayerPixels
    {
        $packed = array_fill(0, $this->width * $this->height, 0);
        foreach ($this->pixels as $index => $color) {
            [$red, $green, $blue, $alpha] = array_map(static fn(float $component) => (int) round(min(1.0, $component * $opacity) * 255), $color);
            $packed[$index] = $alpha << 24 | $red << 16 | $green << 8 | $blue;
        }

        return new LayerPixels($this->width, $this->height, str_split(pack('V*', ...$packed), 4 * $this->width));
    }
}
