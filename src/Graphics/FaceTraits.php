<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class FaceTraits
{
    private const KEYWORD_WEIGHTS = ['normal' => 400, 'bold' => 700];
    private const WRONG_STYLE = 1000;
    private const WRONG_STRETCH = 10000;
    private const NORMAL_STRETCH = 100.0;

    private function __construct(
        public readonly int $minimumWeight,
        public readonly int $maximumWeight,
        public readonly bool $isItalic,
        public readonly float $minimumStretch,
        public readonly float $maximumStretch,
    ) {}

    public static function fromDescriptors(string $weight, string $style, string $stretch = 'normal'): self
    {
        $weights = array_map(
            static fn(string $part) => self::KEYWORD_WEIGHTS[$part] ?? ((int) $part ?: self::KEYWORD_WEIGHTS['normal']),
            preg_split('/\s+/', strtolower(trim($weight))),
        );
        $stretches = array_map(FontRequest::parseStretch(...), preg_split('/\s+/', trim($stretch)));

        return new self(min($weights), max($weights), (bool) preg_match('/italic|oblique/i', $style), min($stretches), max($stretches));
    }

    public static function exactly(int $weight, bool $isItalic): self
    {
        return new self($weight, $weight, $isItalic, self::NORMAL_STRETCH, self::NORMAL_STRETCH);
    }

    public function hasWeightRange(): bool
    {
        return $this->minimumWeight < $this->maximumWeight;
    }

    public function hasStretchRange(): bool
    {
        return $this->minimumStretch < $this->maximumStretch;
    }

    public function distance(int $weight, bool $isItalic, float $stretch = self::NORMAL_STRETCH): int
    {
        $distance = max(0, $this->minimumWeight - $weight, $weight - $this->maximumWeight);
        $isWrongDirection = $weight >= Font::BOLD_WEIGHT ? $this->maximumWeight < $weight : $this->minimumWeight > $weight;

        return $distance + ($distance > 0 && $isWrongDirection ? 1 : 0) + ($isItalic === $this->isItalic ? 0 : self::WRONG_STYLE)
            + $this->stretchDistance($stretch) * self::WRONG_STRETCH;
    }

    private function stretchDistance(float $stretch): int
    {
        $distance = max(0.0, $this->minimumStretch - $stretch, $stretch - $this->maximumStretch);
        $isWrongDirection = $stretch <= self::NORMAL_STRETCH ? $this->minimumStretch > $stretch : $this->maximumStretch < $stretch;

        return (int) round($distance * 10) + ($distance > 0 && $isWrongDirection ? 10 * (int) self::NORMAL_STRETCH : 0);
    }
}
