<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class BoxSizer
{
    public function __construct(private readonly IntrinsicSizer $intrinsic) {}

    public function width(Box $box, Constraints $constraints, BoxEdges $edges): float
    {
        if ($constraints->width !== null) {
            return max($edges->horizontal, $constraints->width);
        }
        $containerWidth = $constraints->containerWidth;
        $available = max($edges->horizontal, $containerWidth - $box->margin('left', $containerWidth) - $box->margin('right', $containerWidth));
        $width = $this->specified($box, 'width', $containerWidth, $available, $edges)
            ?? $this->widthFromRatio($box, $constraints, $edges)
            ?? ($constraints->shrinks || $box->display === 'table' ? $this->fitContent($box, $available) : $available);

        if ($box->display === 'table' || $box->display === 'inline-table') {
            $width = max($width, $this->intrinsic->contentSizes($box)[0]);
        }

        return $this->limitWidth($box, $width, $containerWidth, $edges);
    }

    public function limitWidth(Box $box, float $width, float $containerWidth, BoxEdges $edges): float
    {
        $width = min($width, $this->specified($box, 'max-width', $containerWidth, $containerWidth, $edges) ?? INF);

        return max($width, $this->specified($box, 'min-width', $containerWidth, $containerWidth, $edges) ?? $edges->horizontal);
    }

    public function fitContent(Box $box, float $available): float
    {
        [$minimum, $maximum] = $this->intrinsic->contentSizes($box);

        return min($maximum, max($minimum, $available));
    }

    private function specified(Box $box, string $property, float $containerWidth, float $available, BoxEdges $edges): ?float
    {
        $value = $box->style[$property] ?? null;
        if ($value === null || $value === 'auto' || $value === 'none') {
            return null;
        }

        return match ($value) {
            'min-content', '-webkit-min-content' => $this->intrinsic->contentSizes($box)[0],
            'max-content', '-webkit-max-content', 'intrinsic' => $this->intrinsic->contentSizes($box)[1],
            'fit-content', '-webkit-fit-content', '-moz-fit-content' => $this->fitContent($box, $available),
            'stretch', '-webkit-fill-available' => $available,
            default => $box->borderBoxLength($property, $containerWidth, $edges->horizontal),
        };
    }

    private function widthFromRatio(Box $box, Constraints $constraints, BoxEdges $edges): ?float
    {
        if (!isset($box->style['aspect-ratio']) || ($ratio = $box->aspectRatio()) === null) {
            return null;
        }
        $height = $constraints->height ?? $box->borderBoxLength('height', $constraints->containerHeight, $edges->vertical);
        if ($height === null) {
            return null;
        }

        return $box->isBorderBox() ? $height * $ratio : ($height - $edges->vertical) * $ratio + $edges->horizontal;
    }

    public function height(Box $box, Constraints $constraints, BoxEdges $edges): ?float
    {
        if ($constraints->ignoresHeight) {
            return $constraints->height;
        }

        return $constraints->height
            ?? $box->borderBoxLength('height', $constraints->containerHeight, $edges->vertical)
            ?? $this->fillHeight($box, $constraints);
    }

    private function fillHeight(Box $box, Constraints $constraints): ?float
    {
        $fills = in_array($box->style['height'] ?? '', ['stretch', '-webkit-fill-available'], true);

        return $fills ? $constraints->containerHeight : null;
    }

    public function heightFromRatio(Box $box, float $width, BoxEdges $edges): ?float
    {
        if (!isset($box->style['aspect-ratio']) || ($ratio = $box->aspectRatio()) === null) {
            return null;
        }

        return $box->isBorderBox() ? $width / $ratio : ($width - $edges->horizontal) / $ratio + $edges->vertical;
    }

    /** @return array{float,float} */
    public function heightLimits(Box $box, ?float $containerHeight, BoxEdges $edges): array
    {
        $minimum = $box->borderBoxLength('min-height', $containerHeight, $edges->vertical) ?? $edges->vertical;

        return [$minimum, max($minimum, $box->borderBoxLength('max-height', $containerHeight, $edges->vertical) ?? INF)];
    }
}
