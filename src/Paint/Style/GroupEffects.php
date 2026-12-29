<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Graphics\ClipShape;
use Phpromium\Layout\BoxGeometry;
use Phpromium\Paint\Filter\FilterParser;
use Phpromium\Paint\Filter\LayerFilter;

final class GroupEffects
{
    /**
     * @param list<LayerFilter> $filters
     * @param list<LayerFilter> $backdropFilters
     */
    private function __construct(
        public readonly ?ClipShape $clip,
        public readonly ?BoxDecoration $mask,
        public readonly array $filters,
        public readonly array $backdropFilters,
        public readonly ?CornerRadii $radii,
    ) {}

    /** @param array<string,mixed> $style */
    public static function fromStyle(array $style, BoxGeometry $box, float $height): ?self
    {
        if (!isset($style['clip-path']) && !isset($style['mask-image']) && !isset($style['filter']) && !isset($style['backdrop-filter'])) {
            return null;
        }
        $clip = ClipPath::fromStyle($style, $box, $height);
        $mask = BoxDecoration::ofMask($style, $box);
        $filters = FilterParser::parse($style['filter'] ?? 'none', $style['font-size'], $style['color']);
        $backdropFilters = FilterParser::parse($style['backdrop-filter'] ?? 'none', $style['font-size'], $style['color']);

        return $clip === null && $mask === null && $filters === [] && $backdropFilters === []
            ? null
            : new self($clip, $mask, $filters, $backdropFilters, CornerRadii::fromStyle($style));
    }

    public float $reach {
        get => self::reachOf($this->filters);
    }

    /** @param list<LayerFilter> $filters */
    public static function reachOf(array $filters): float
    {
        return array_sum(array_map(static fn(LayerFilter $filter) => $filter->reach(), $filters));
    }
}
