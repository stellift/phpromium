<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class ReplacedBoxSizer
{
    public function __construct(private readonly ReplacedSizer $sizer) {}

    /** @return array{float,float} */
    public function size(Box $box, Constraints $constraints): array
    {
        $containerWidth = $constraints->containerWidth;
        $containerHeight = $constraints->containerHeight;
        $edges = $box->edges($containerWidth);
        [$width, $height] = $this->sizer->size($box->node, $containerWidth);
        $width -= $edges->horizontal;
        $height -= $edges->vertical;
        $forcedWidth = $constraints->width === null ? null : max(0.0, $constraints->width - $edges->horizontal);
        $forcedHeight = $constraints->height === null ? null : max(0.0, $constraints->height - $edges->vertical);
        $ratio = $width > 0 && $height > 0 && $this->sizer->hasRatio($box->node) ? $width / $height : null;
        $hasWidth = $forcedWidth !== null || $box->length('width', $containerWidth) !== null;
        $ownHeight = $forcedHeight ?? $this->contentLength($box, 'height', $containerHeight, $edges->vertical);
        if ($forcedWidth !== null) {
            $width = $forcedWidth;
            $height = $ratio === null || $ownHeight !== null ? $height : $width / $ratio;
        }
        if ($ownHeight !== null) {
            $height = $ownHeight;
            $width = $hasWidth || $ratio === null ? $width : $height * $ratio;
        }
        $limitedHeight = $this->limit($box, 'height', $height, $containerHeight, $edges->vertical);
        if (!$hasWidth && $ratio !== null && $limitedHeight !== $height) {
            $width = $limitedHeight * $ratio;
        }
        $limitedWidth = $forcedWidth ?? $this->limit($box, 'width', $width, $containerWidth, $edges->horizontal);
        if ($ownHeight === null && $ratio !== null && $limitedWidth !== $width) {
            $limitedHeight = $this->limit($box, 'height', $limitedWidth / $ratio, $containerHeight, $edges->vertical);
        }

        return [$limitedWidth + $edges->horizontal, ($forcedHeight ?? $limitedHeight) + $edges->vertical];
    }

    private function limit(Box $box, string $dimension, float $size, ?float $percentageBase, float $edges): float
    {
        $size = min($size, $this->contentLength($box, "max-$dimension", $percentageBase, $edges) ?? INF);

        return max($size, $this->contentLength($box, "min-$dimension", $percentageBase, $edges) ?? 0.0);
    }

    private function contentLength(Box $box, string $property, ?float $percentageBase, float $edges): ?float
    {
        $length = $box->borderBoxLength($property, $percentageBase, $edges);

        return $length === null ? null : max(0.0, $length - $edges);
    }
}
