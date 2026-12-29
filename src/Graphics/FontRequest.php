<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class FontRequest
{
    private const SETTING = '/(["\'])([ -~]{4})\1\s+(-?[\d.]+)/';
    private const STRETCHES = [
        'ultra-condensed' => 50.0,
        'extra-condensed' => 62.5,
        'condensed' => 75.0,
        'semi-condensed' => 87.5,
        'normal' => 100.0,
        'semi-expanded' => 112.5,
        'expanded' => 125.0,
        'extra-expanded' => 150.0,
        'ultra-expanded' => 200.0,
    ];
    private const NORMAL_STRETCH = 100.0;

    /** @param array<string,float> $settings axis values by tag */
    private function __construct(
        public readonly string $families,
        public readonly int $weight,
        public readonly bool $isItalic,
        public readonly float $stretch,
        public readonly float $size,
        public readonly bool $isOpticallySized,
        public readonly bool $isKerned,
        public readonly array $settings,
    ) {}

    /** @param array<string,mixed> $style */
    public static function fromStyle(array $style): self
    {
        $families = $style['font-families'] ?? '';

        return new self(
            $families === '' ? $style['font-family'] : $families,
            Font::numericWeight($style['font-weight']),
            $style['font-style'] !== 'normal',
            self::parseStretch($style['font-stretch'] ?? 'normal'),
            (float) ($style['font-size'] ?? 0),
            ($style['font-optical-sizing'] ?? 'auto') !== 'none',
            ($style['font-kerning'] ?? 'auto') !== 'none',
            self::parseSettings($style['font-variation-settings'] ?? 'normal'),
        );
    }

    /** @return array<string,float> */
    private static function parseSettings(string $value): array
    {
        preg_match_all(self::SETTING, $value, $matches);

        return array_combine($matches[2], array_map(floatval(...), $matches[3]));
    }

    public static function parseStretch(string $value): float
    {
        $value = strtolower(trim($value));

        return self::STRETCHES[$value] ?? (str_ends_with($value, '%') ? (float) $value : self::NORMAL_STRETCH);
    }

    /** @return array<string,float> axis values for a face with the given traits */
    public function axisValues(FaceTraits $traits): array
    {
        $values = [
            'wght' => $this->isBolderThan($traits) ? (float) $this->weight : (float) max($traits->minimumWeight, min($traits->maximumWeight, $this->weight)),
            'wdth' => max($traits->minimumStretch, min($traits->maximumStretch, $this->stretch)),
        ];
        if ($this->isOpticallySized && $this->size > 0) {
            $values['opsz'] = $this->size;
        }

        return [...$values, ...$this->settings];
    }

    public function distanceTo(OpenTypeFile $file): float
    {
        $wanted = [...['wght' => (float) $this->weight, 'wdth' => $this->stretch, 'opsz' => $this->size], ...$this->settings];
        $distance = 0.0;
        foreach (array_intersect_key($file->designPosition(), $wanted) as $tag => $value) {
            $distance += abs($value - $wanted[$tag]);
        }

        return $distance;
    }

    public function isBolderThan(FaceTraits $traits): bool
    {
        return $this->weight >= Font::BOLD_WEIGHT && $traits->maximumWeight < Font::BOLD_WEIGHT;
    }
}
