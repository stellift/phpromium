<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Css\Color;
use Phpromium\Css\PseudoClass;
use Phpromium\Dom\Node;
use Phpromium\Layout\Drawing;

final readonly class ControlColors
{
    private const MIN_CONTRAST_WITH_WHITE = 3.0;
    private const LUMINANCE_OFFSET = .05;

    private function __construct(
        public string $accent,
        public string $field,
        public string $border,
        public string $track,
        public string $trackBorder,
        public string $button,
        public string $buttonBorder,
        public string $buttonText,
        public string $meterBorder,
        public string $optimal,
        public string $suboptimal,
        public string $poor,
    ) {}

    public static function of(Node $control): self
    {
        $isDisabled = PseudoClass::isDisabled($control);
        $accent = Color::parse($control->style['accent-color'] ?? 'auto');
        $isDark = $accent === null ? isset($control->style['used-color-scheme']) : self::contrastWithWhite($accent) < self::MIN_CONTRAST_WITH_WHITE;
        $colors = $isDark ? self::dark($isDisabled) : self::light($isDisabled);

        return $accent === null || $isDisabled ? $colors : clone($colors, ['accent' => Drawing::color($accent)]);
    }

    private static function light(bool $isDisabled): self
    {
        return new self(
            accent: $isDisabled ? '#cbcbcb' : '#0075ff',
            field: $isDisabled ? '#f8f8f8' : '#fff',
            border: $isDisabled ? 'rgba(118,118,118,.3)' : '#767676',
            track: $isDisabled ? '#fafafa' : '#efefef',
            trackBorder: $isDisabled ? 'rgba(118,118,118,.3)' : 'rgba(118,118,118,.5)',
            button: $isDisabled ? '#eee' : '#efefef',
            buttonBorder: $isDisabled ? '#d0d0d0' : '#767676',
            buttonText: $isDisabled ? 'rgba(16,16,16,.3)' : '#000',
            meterBorder: '#cbcbcb',
            optimal: '#107c10',
            suboptimal: '#ffb900',
            poor: '#d83b01',
        );
    }

    private static function dark(bool $isDisabled): self
    {
        return new self(
            accent: $isDisabled ? '#757575' : '#99c8ff',
            field: '#3b3b3b',
            border: $isDisabled ? '#626262' : '#858585',
            track: $isDisabled ? '#363636' : '#3b3b3b',
            trackBorder: $isDisabled ? '#626262' : '#858585',
            button: $isDisabled ? '#363636' : '#6b6b6b',
            buttonBorder: $isDisabled ? '#363636' : '#6b6b6b',
            buttonText: $isDisabled ? 'rgba(255,255,255,.3)' : '#fff',
            meterBorder: '#858585',
            optimal: '#74b374',
            suboptimal: '#f2c812',
            poor: '#e98f6d',
        );
    }

    /** @param array{int,int,int,float} $color */
    private static function contrastWithWhite(array $color): float
    {
        [$red, $green, $blue] = array_map(static function (int $channel): float {
            $value = $channel / 255;

            return $value <= .04045 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
        }, array_slice($color, 0, 3));

        return (1 + self::LUMINANCE_OFFSET) / (.2126 * $red + .7152 * $green + .0722 * $blue + self::LUMINANCE_OFFSET);
    }
}
