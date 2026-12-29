<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Dom\Node;
use Phpromium\Layout\Box;
use Phpromium\Layout\BoxMetrics;

final class CollapsedBorder
{
    private const STYLE_PRIORITY = ['none' => 0, 'inset' => 1, 'groove' => 2, 'outset' => 3, 'ridge' => 4, 'dotted' => 5, 'dashed' => 6, 'solid' => 7, 'double' => 8, 'hidden' => 9];

    private function __construct(public readonly float $width, public readonly string $style, private readonly ?Node $source = null, private readonly string $side = '') {}

    public static function none(): self
    {
        static $none = new self(0.0, 'none');

        return $none;
    }

    public function against(?Box $box, string $side): self
    {
        $style = $box?->style["border-$side-style"] ?? 'none';
        if ($style === 'none' || $this->style === 'hidden') {
            return $this;
        }
        $width = BoxMetrics::borderWidth($box->node, $side);
        $isStronger = $style === 'hidden' || $width > $this->width
            || ($width === $this->width && (self::STYLE_PRIORITY[$style] ?? 0) > self::STYLE_PRIORITY[$this->style]);

        return $isStronger ? new self($width, $style, $box->node, $side) : $this;
    }

    public function color(): string
    {
        $color = $this->source?->style["border-$this->side-color"] ?? 'currentcolor';

        return strtolower($color) === 'currentcolor' ? $this->source?->style['color'] ?? 'transparent' : $color;
    }
}
