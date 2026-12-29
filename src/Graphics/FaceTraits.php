<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class FaceTraits
{
    private const KEYWORD_WEIGHTS = ['normal' => 400, 'bold' => 700];
    private const WRONG_STYLE = 1000;

    private function __construct(public readonly int $minimumWeight, public readonly int $maximumWeight, public readonly bool $isItalic) {}

    public static function fromDescriptors(string $weight, string $style): self
    {
        $weights = array_map(
            static fn(string $part) => self::KEYWORD_WEIGHTS[$part] ?? ((int) $part ?: self::KEYWORD_WEIGHTS['normal']),
            preg_split('/\s+/', strtolower(trim($weight))),
        );

        return new self(min($weights), max($weights), (bool) preg_match('/italic|oblique/i', $style));
    }

    public function distance(int $weight, bool $isItalic): int
    {
        $distance = max(0, $this->minimumWeight - $weight, $weight - $this->maximumWeight);
        $isWrongDirection = $weight >= Font::BOLD_WEIGHT ? $this->maximumWeight < $weight : $this->minimumWeight > $weight;

        return $distance + ($distance > 0 && $isWrongDirection ? 1 : 0) + ($isItalic === $this->isItalic ? 0 : self::WRONG_STYLE);
    }
}
