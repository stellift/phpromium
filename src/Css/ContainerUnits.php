<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class ContainerUnits
{
    private const LENGTH = '/(?<![\w#.-])([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)cq(min|max|w|h|i|b)\b/i';

    public private(set) bool $areUsed = false;
    /** @var ?array{float,float} */
    private ?array $size = null;

    public function __construct(private readonly Containers $containers, private readonly ?Node $innermost) {}

    public function resolve(string $value): string
    {
        if (str_contains($value, 'url(')) {
            return $value;
        }

        return preg_replace_callback(self::LENGTH, fn(array $match) => (float) $match[1] * $this->unit(strtolower($match[2])) / 100 . 'px', $value) ?? $value;
    }

    public function key(): string
    {
        return implode('x', $this->size());
    }

    private function unit(string $name): float
    {
        $this->areUsed = true;
        [$width, $height] = $this->size();

        return match ($name) {
            'w', 'i' => $width,
            'h', 'b' => $height,
            'min' => min($width, $height),
            'max' => max($width, $height),
        };
    }

    /** @return array{float,float} */
    private function size(): array
    {
        return $this->size ??= $this->containers->unitSize($this->innermost);
    }
}
