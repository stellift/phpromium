<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Layout\BoxGeometry;

final class BoxBorders
{
    /** @param array{BorderEdge,BorderEdge,BorderEdge,BorderEdge} $edges */
    public function __construct(public readonly array $edges, public readonly ?CornerRadii $radii) {}

    /** @param array<string,mixed> $style */
    public static function fromStyle(array $style, BoxGeometry $box): ?self
    {
        $widths = ['top' => $box->borderTop, 'right' => $box->borderRight, 'bottom' => $box->borderBottom, 'left' => $box->borderLeft];
        if (array_sum($widths) <= 0) {
            return null;
        }
        $edges = [];
        foreach ($widths as $side => $width) {
            $color = StyleColor::parse($style["border-$side-color"] ?? 'currentcolor', $style['color']) ?? [0, 0, 0, 0.0];
            $edges[] = new BorderEdge($width, $color, $style["border-$side-style"] ?? 'solid');
        }

        return array_any($edges, static fn(BorderEdge $edge) => $edge->isVisible()) ? new self($edges, CornerRadii::fromStyle($style)) : null;
    }

    public static function uniform(BorderEdge $edge, ?CornerRadii $radii): self
    {
        return new self([$edge, $edge, $edge, $edge], $radii);
    }

    /** @return list<float> */
    public function widths(): array
    {
        return array_map(static fn(BorderEdge $edge) => $edge->width, $this->edges);
    }
}
