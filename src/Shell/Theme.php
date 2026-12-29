<?php

declare(strict_types=1);

namespace Phpromium\Shell;

final class Theme
{
    /**
     * @param array{int,int,int,float} $ground
     * @param array{int,int,int,float} $haze
     * @param array{int,int,int,float} $spark
     * @param array{int,int,int,float} $paper
     * @param array{int,int,int,float} $field
     * @param array{int,int,int,float} $line
     * @param array{int,int,int,float} $ink
     * @param array{int,int,int,float} $muted
     * @param array{int,int,int,float} $accent
     * @param array{int,int,int,float} $hover
     * @param array{int,int,int,float} $shadow the edge around the page: a shadow in the light, a glow in the dark
     * @param array{int,int,int,float} $veil what the page fades to behind the palette
     * @param array{int,int,int,float} $band the coloured part of the mark
     */
    private function __construct(
        public readonly string $name,
        public readonly array $ground,
        public readonly array $haze,
        public readonly array $spark,
        public readonly array $paper,
        public readonly array $field,
        public readonly array $line,
        public readonly array $ink,
        public readonly array $muted,
        public readonly array $accent,
        public readonly array $hover,
        public readonly array $shadow,
        public readonly array $veil,
        public readonly array $band,
        public readonly int $irisDensity,
    ) {}

    public const IRIS = [69, 189, 245, 1.0];
    public const BLUE = [36, 98, 255, 1.0];
    public const CRIMSON = [227, 40, 74, 1.0];
    public const VIOLET = [138, 75, 255, 1.0];

    public bool $isDark {
        get => $this->name === 'dark';
    }

    public static function named(string $name): self
    {
        return $name === 'dark' ? self::dark() : self::light();
    }

    public static function light(): self
    {
        return new self(
            'light',
            ground: [221, 231, 242, 1.0],
            haze: [193, 213, 235, 1.0],
            spark: self::IRIS,
            paper: [255, 255, 255, 1.0],
            field: [242, 247, 252, 1.0],
            line: [158, 181, 208, 1.0],
            ink: [13, 21, 38, 1.0],
            muted: [66, 82, 107, 1.0],
            accent: [8, 80, 168, 1.0],
            hover: [30, 91, 255, 0.08],
            shadow: [139, 165, 197, 1.0],
            veil: [160, 187, 219, 0.56],
            band: self::CRIMSON,
            irisDensity: 24,
        );
    }

    public static function dark(): self
    {
        return new self(
            'dark',
            ground: [19, 28, 54, 1.0],
            haze: [31, 49, 98, 1.0],
            spark: [56, 108, 196, 1.0],
            paper: [43, 60, 106, 1.0],
            field: [31, 43, 78, 1.0],
            line: [74, 97, 152, 1.0],
            ink: [238, 244, 252, 1.0],
            muted: [178, 193, 221, 1.0],
            accent: [124, 214, 255, 1.0],
            hover: [150, 190, 255, 0.1],
            shadow: [62, 86, 150, 1.0],
            veil: [14, 30, 82, 0.72],
            band: self::BLUE,
            irisDensity: 22,
        );
    }

    public function opposite(): self
    {
        return $this->isDark ? self::light() : self::dark();
    }

    /** @param array{int,int,int,float} $color */
    public static function hex(array $color): string
    {
        return sprintf('#%02x%02x%02x', $color[0], $color[1], $color[2]);
    }

    /**
     * @param array{int,int,int,float} $color
     * @return array{int,int,int,float}
     */
    public static function faded(array $color, float $opacity): array
    {
        return [$color[0], $color[1], $color[2], $color[3] * $opacity];
    }

    /** @param array{int,int,int,float} $color */
    public static function pixels(array $color, int $count): string
    {
        return str_repeat(chr($color[2]) . chr($color[1]) . chr($color[0]) . "\0", max(0, $count));
    }
}
