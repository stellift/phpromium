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
     * @param array{int,int,int,float} $shadow
     * @param array{int,int,int,float} $veil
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
            ground: [223, 232, 241, 1.0],
            haze: [194, 214, 234, 1.0],
            spark: self::IRIS,
            paper: [255, 255, 255, 1.0],
            field: [241, 246, 251, 1.0],
            line: [179, 197, 217, 1.0],
            ink: [13, 21, 38, 1.0],
            muted: [70, 86, 111, 1.0],
            accent: [8, 86, 160, 1.0],
            hover: [16, 84, 170, 0.1],
            shadow: [146, 170, 198, 1.0],
            veil: [13, 21, 38, 1.0],
            irisDensity: 24,
        );
    }

    public static function dark(): self
    {
        return new self(
            'dark',
            ground: [10, 15, 28, 1.0],
            haze: [21, 35, 63, 1.0],
            spark: [40, 88, 138, 1.0],
            paper: [27, 40, 68, 1.0],
            field: [20, 30, 52, 1.0],
            line: [38, 54, 87, 1.0],
            ink: [233, 241, 251, 1.0],
            muted: [154, 172, 203, 1.0],
            accent: [116, 212, 255, 1.0],
            hover: [150, 200, 255, 0.1],
            shadow: [2, 4, 10, 1.0],
            veil: [5, 8, 17, 1.0],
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
