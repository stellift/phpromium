<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Fragment\BoxFragment;

final class HeightRange
{
    private function __construct(
        private readonly ?float $definite,
        private readonly bool $isFromRatio,
        private readonly float $minimum,
        private readonly float $maximum,
    ) {}

    public static function resolve(Box $box, Constraints $constraints, BoxSizer $sizer, float $width, BoxEdges $edges): self
    {
        [$minimum, $maximum] = $constraints->height === null && !$constraints->ignoresHeight ? $sizer->heightLimits($box, $constraints->containerHeight, $edges) : [0.0, INF];
        $specified = $sizer->height($box, $constraints, $edges);
        $fromRatio = $specified === null ? $sizer->heightFromRatio($box, $width, $edges) : null;
        $definite = $specified ?? $fromRatio;

        return new self($definite === null ? null : max($minimum, min($maximum, $definite)), $fromRatio !== null, $minimum, $maximum);
    }

    public function contentSpace(BoxFragment $fragment, Constraints $constraints, bool $passesHeightThrough): ContentSpace
    {
        $edges = $fragment->edges;
        $height = $this->definite === null ? null : max(0.0, $this->definite - $edges->vertical);

        return new ContentSpace(
            max(0.0, $fragment->width - $edges->horizontal),
            $height,
            max(0.0, $this->minimum - $edges->vertical),
            $this->maximum - $edges->vertical,
            match (true) {
                $fragment->box->isAnonymous => $constraints->containerHeight,
                $passesHeightThrough => self::heightInside($fragment, $constraints),
                $constraints->hasIndefiniteHeight => null,
                default => $height,
            },
            $constraints->subgrid,
        );
    }

    private static function heightInside(BoxFragment $fragment, Constraints $constraints): ?float
    {
        $box = $fragment->box;
        if ($constraints->containerHeight === null || ($box->node->tag !== 'body' && $box->node->tag !== 'html')) {
            return $constraints->containerHeight;
        }
        $margins = $box->margin('top', $constraints->containerWidth) + $box->margin('bottom', $constraints->containerWidth);

        return max(0.0, $constraints->containerHeight - $margins - $fragment->edges->vertical);
    }

    public function apply(Box $box, float $natural): float
    {
        if ($this->definite === null) {
            return max($this->minimum, min($this->maximum, $natural));
        }
        $growsWithContent = ($this->isFromRatio && !$box->clips()) || str_ends_with($box->display, 'table') || $box->display === 'table-cell';

        return $growsWithContent ? max($natural, $this->definite) : $this->definite;
    }
}
