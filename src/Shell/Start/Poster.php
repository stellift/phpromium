<?php

declare(strict_types=1);

namespace Phpromium\Shell\Start;

use Phpromium\Shell\Theme;

final class Poster
{
    public const COUNT = 4;

    private const LIGHT = [
        ['cobalt snow ice', 'night crimson', 'ice crimson cobalt night snow ice'],
        ['snow night crimson', 'cobalt night', 'crimson night ice cobalt ice snow'],
        ['ice night cobalt', 'night cobalt', 'cobalt ice crimson night snow ice'],
        ['night snow cobalt', 'ice crimson', 'crimson night cobalt snow ice night'],
    ];
    private const DARK = [
        ['cobalt snow ice', 'snow crimson', 'ice crimson cobalt snow night ice'],
        ['night snow cobalt', 'cobalt snow', 'crimson snow ice cobalt night crimson'],
        ['crimson snow night', 'snow cobalt', 'ice night crimson cobalt snow ice'],
        ['ice night crimson', 'snow crimson', 'cobalt ice night crimson snow cobalt'],
    ];

    /** @param list<Swatch> $tiles */
    private function __construct(
        public readonly Swatch $ground,
        public readonly Swatch $body,
        public readonly Swatch $band,
        public readonly Swatch $field,
        public readonly Swatch $button,
        public readonly array $tiles,
    ) {}

    public static function pick(Theme $theme, int $index): self
    {
        [$mark, $search, $tiles] = ($theme->isDark ? self::DARK : self::LIGHT)[$index % self::COUNT];
        $swatches = static fn(string $names) => array_map(Swatch::from(...), explode(' ', $names));

        return new self(...$swatches($mark), ...$swatches($search), tiles: $swatches($tiles));
    }
}
