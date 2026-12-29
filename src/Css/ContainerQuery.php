<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class ContainerQuery
{
    private const NAME = '/^\s*(?!(?:not|and|or)\b)([a-z_-][\w-]*)\s+(?=\(|not\b|style\()/i';

    private function __construct(public string $name, public string $condition, public bool $needsHeight) {}

    public static function parse(string $source): ?self
    {
        $isNamed = preg_match(self::NAME, $source, $match) === 1;
        $condition = trim($isNamed ? substr($source, strlen($match[0])) : $source);
        $needsHeight = preg_match('/height|block-size|aspect-ratio|orientation/i', $condition) === 1;
        $query = new self($isNamed ? $match[1] : '', $condition, $needsHeight);

        return $query->evaluate(1, 1) === null ? null : $query;
    }

    public function matches(float $width, float $height): bool
    {
        return $this->evaluate($width, $height) === true;
    }

    private function evaluate(float $width, float $height): ?bool
    {
        $range = new FeatureRange([
            'width' => $width,
            'inline-size' => $width,
            'height' => $height,
            'block-size' => $height,
            'aspect-ratio' => $width / max(1, $height),
        ]);

        return Condition::evaluate($this->condition, static fn(string $feature, string $function): ?bool => match (true) {
            $function !== '' => null,
            preg_match('/^orientation\s*:\s*(\w+)$/i', $feature, $match) === 1 => strtolower($match[1]) === ($width > $height ? 'landscape' : 'portrait'),
            default => $range->test($feature),
        });
    }
}
