<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Columns\ColumnGrid;
use Phpromium\Layout\Grid\GridIntrinsicSizer;
use Phpromium\Layout\Inline\InlineIntrinsicSizer;
use Phpromium\Layout\Inline\InlineItemCollector;
use Phpromium\Layout\Table\TableGrid;
use WeakReference;

final class IntrinsicSizer
{
    private const LAYOUT_UNIT = 1 / 64;

    /** @var ?WeakReference<BoxLayout> */
    private ?WeakReference $boxes = null;

    public function __construct(private readonly ReplacedBoxSizer $replaced, private readonly BoxTree $tree) {}

    public function attach(BoxLayout $boxes): void
    {
        $this->boxes = WeakReference::create($boxes);
    }

    /** @return array{float,float} */
    public function outerSizes(Box $box): array
    {
        return $box->outerSizes ??= $this->measureOuter($box);
    }

    /** @return array{float,float} */
    private function measureOuter(Box $box): array
    {
        $margins = $box->margin('left', 0) + $box->margin('right', 0);
        if ($box->isReplaced) {
            [$minimum, $width] = $this->contentSizes($box);
            return [$minimum + $margins, $width + $margins];
        }
        $edges = $box->edges(0)->horizontal;
        $width = $this->specifiedWidth($box, 'width', $edges);
        [$minimum, $maximum] = $width === null ? $this->contentSizes($box) : [$width, $width];
        $upperLimit = $this->specifiedWidth($box, 'max-width', $edges) ?? INF;
        $lowerLimit = $this->specifiedWidth($box, 'min-width', $edges) ?? 0.0;

        return [max(min($minimum, $upperLimit), $lowerLimit) + $margins, max(min($maximum, $upperLimit), $lowerLimit) + $margins];
    }

    private function specifiedWidth(Box $box, string $property, float $edges): ?float
    {
        return match ($box->style[$property] ?? null) {
            null, 'auto', 'none' => null,
            'min-content' => $this->contentSizes($box)[0],
            'max-content' => $this->contentSizes($box)[1],
            default => $box->borderBoxLength($property, null, $edges),
        };
    }

    /** @return array{float,float} */
    public function contentSizes(Box $box): array
    {
        return $box->contentSizes ??= $box->isReplaced ? $this->measureReplaced($box) : $this->measureBox($box);
    }

    /** @return array{float,float} */
    private function measureReplaced(Box $box): array
    {
        $relative = array_filter(['width' => true, 'max-width' => true], static fn(string $property) => str_contains($box->style[$property] ?? '', '%'), ARRAY_FILTER_USE_KEY);
        if ($relative === []) {
            $width = $this->replaced->size($box, new Constraints(0.0))[0];

            return [$width, $width];
        }
        $node = clone $box->node;
        $node->style = array_diff_key($box->style, $relative);

        return [$box->edges(0)->horizontal, $this->replaced->size(new Box($node, $node->style, $box->display), new Constraints(ReplacedSizer::DEFAULT_WIDTH))[0]];
    }

    /** @return array{float,float} */
    private function measureBox(Box $box): array
    {
        $edges = $box->edges(0)->horizontal;
        $height = isset($box->style['aspect-ratio']) ? $box->borderBoxLength('height', null, $box->edges(0)->vertical) : null;
        $ratio = $height === null ? null : $box->aspectRatio();
        if ($ratio !== null) {
            return [$height * $ratio, $height * $ratio];
        }
        [$minimum, $maximum] = array_map(static fn(float $size) => max(0.0, $size), $this->measureContent($box));

        return [self::roundUp($minimum + $edges), self::roundUp(max($minimum, $maximum) + $edges)];
    }

    private static function roundUp(float $width): float
    {
        return ceil(round($width / self::LAYOUT_UNIT, 3)) * self::LAYOUT_UNIT;
    }

    /** @return array{float,float} */
    private function measureContent(Box $box): array
    {
        if ($box->hasContainedWidth) {
            return [0.0, 0.0];
        }
        $children = $this->tree->children($box);
        $sizes = match (true) {
            $box->hasInlineChildren => InlineIntrinsicSizer::measure(InlineItemCollector::collect($box, $this->tree), $this),
            $box->display === 'table', $box->display === 'inline-table' => TableGrid::of($box, $this, $this->tree)->intrinsicWidths(),
            $box->display === 'grid', $box->display === 'inline-grid' => GridIntrinsicSizer::measure($box, $children, $this, $this->tree),
            $box->display === 'flex', $box->display === 'inline-flex' => $this->measureFlex($box, $children),
            default => $this->measureBlocks($children),
        };
        $legend = $box->isFieldset ? $this->tree->legend($box) : null;
        if ($legend !== null) {
            $sizes = array_map(max(...), $sizes, $this->outerSizes($legend));
        }

        return $box->isMulticol ? ColumnGrid::intrinsicWidths($box, $sizes) : $sizes;
    }

    /**
     * @param list<Box> $children
     * @return array{float,float}
     */
    private function measureFlex(Box $container, array $children): array
    {
        $wraps = str_starts_with($container->style['flex-wrap'] ?? '', 'wrap');
        if (str_starts_with($container->style['flex-direction'] ?? '', 'column')) {
            $sizes = $this->measureBlocks($children);

            return $wraps ? [$sizes[0], $this->boxes->get()->measureColumnLines($container, $sizes[1] + $container->edges(0)->horizontal)] : $sizes;
        }
        $minimum = $maximum = 0.0;
        $count = 0;
        foreach ($children as $child) {
            if ($child->isAbsolute) {
                continue;
            }
            [$childMinimum, $childMaximum] = $this->measureFlexItem($child);
            $minimum = $wraps ? max($minimum, $this->outerSizes($child)[0]) : $minimum + $childMinimum;
            $maximum += $childMaximum;
            $count++;
        }
        $gaps = max(0, $count - 1) * ($container->length('column-gap', 0) ?? 0.0);

        return [$minimum + ($wraps ? 0 : $gaps), $maximum + $gaps];
    }

    /** @return array{float,float} */
    private function measureFlexItem(Box $item): array
    {
        [$minimum, $maximum] = $this->outerSizes($item);
        $margins = $item->margin('left', 0) + $item->margin('right', 0);
        $edges = $item->edges(0)->horizontal;
        $base = $item->borderBoxLength('flex-basis', null, $edges);
        $content = $this->contentSizes($item);
        $specified = $item->isReplaced ? $content[1] : $this->specifiedWidth($item, 'width', $edges);
        $base ??= $specified;
        $upperLimit = $this->specifiedWidth($item, 'max-width', $edges) ?? INF;
        $lowerLimit = $this->specifiedWidth($item, 'min-width', $edges)
            ?? ($item->isScrollContainer() || ($item->style['min-width'] ?? 'auto') !== 'auto' ? $edges : min($content[0], $specified ?? INF, $upperLimit));
        $grows = (float) ($item->style['flex-grow'] ?? 0) > 0;
        $shrinks = (float) ($item->style['flex-shrink'] ?? 1) > 0;

        return array_map(static function (float $size) use ($base, $grows, $shrinks, $margins, $upperLimit, $lowerLimit): float {
            $size = $grows || $base === null ? $size : min($size, $base + $margins);
            $size = $shrinks || $base === null ? $size : max($size, $base + $margins);

            return max(min($size, $upperLimit + $margins), $lowerLimit + $margins);
        }, [$minimum, $maximum]);
    }

    /**
     * @param list<Box> $children
     * @return array{float,float}
     */
    private function measureBlocks(array $children): array
    {
        $minimum = $maximum = $floats = 0.0;
        foreach ($children as $child) {
            if ($child->isAbsolute) {
                continue;
            }
            [$childMinimum, $childMaximum] = $this->outerSizes($child);
            $minimum = max($minimum, $childMinimum);
            $floats = $child->isFloating ? $floats + $childMaximum : 0.0;
            $maximum = max($maximum, $floats, $childMaximum);
        }

        return [$minimum, $maximum];
    }
}
