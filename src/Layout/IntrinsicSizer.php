<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Layout\Table\TableGrid;

final class IntrinsicSizer
{
    private const ROUNDING_SLACK = 0.01;

    public function __construct(private readonly ReplacedSizer $replaced) {}

    /** @return array{float,float} */
    public function measure(Node $node): array
    {
        if ($node->intrinsic !== null) {
            return $node->intrinsic;
        }
        if (BoxType::isHidden($node)) {
            return [0.0, 0.0];
        }

        return $node->intrinsic = match (true) {
            $node->tag === Node::TEXT => self::measureText($node),
            BoxType::isReplaced($node) => $this->measureReplaced($node),
            default => $this->measureBox($node),
        };
    }

    /** @return array{float,float} */
    private static function measureText(Node $node): array
    {
        $style = $node->style;
        $font = Font::pick($style);
        $size = $style['font-size'];
        $text = TextStyle::transform($node->text, $style);
        if (str_starts_with($style['white-space'], 'pre')) {
            $widest = self::widest(explode("\n", $text), $font, $size);
            return [$widest, $widest];
        }
        $text = preg_replace('/[ \t\r\n\f]+/', ' ', $text);
        $width = $font->width($text, $size);

        return [$style['white-space'] === 'nowrap' ? $width : self::widest(explode(' ', $text), $font, $size), $width];
    }

    /** @param list<string> $fragments */
    private static function widest(array $fragments, Font $font, float $size): float
    {
        $widest = 0.0;
        foreach ($fragments as $fragment) {
            $widest = max($widest, $font->width($fragment, $size));
        }

        return $widest;
    }

    /** @return array{float,float} */
    private function measureReplaced(Node $node): array
    {
        $width = $this->replaced->size($node, null)[0] + BoxMetrics::horizontalMargins($node);

        return [$width, $width];
    }

    /** @return array{float,float} */
    private function measureBox(Node $node): array
    {
        $margins = BoxMetrics::horizontalMargins($node);
        $edges = BoxMetrics::horizontalEdges($node);
        $width = $node->style['display'] === 'inline' ? null : self::specifiedWidth($node, 'width', $edges);
        if ($width !== null) {
            return [$width + $margins, $width + $margins];
        }
        [$minimum, $maximum] = $this->measureContent($node);
        $minimum += $edges;
        $maximum += $edges;
        $upperLimit = self::specifiedWidth($node, 'max-width', $edges) ?? INF;
        $lowerLimit = self::specifiedWidth($node, 'min-width', $edges) ?? -INF;
        $minimum = max(min($minimum, $upperLimit), $lowerLimit);
        $maximum = max(min($maximum, $upperLimit), $lowerLimit);

        return [$minimum + $margins, $maximum + $margins + self::ROUNDING_SLACK];
    }

    private static function specifiedWidth(Node $node, string $property, float $edges): ?float
    {
        $width = BoxMetrics::length($node, $property, null);
        if ($width === null) {
            return null;
        }

        return BoxMetrics::isBorderBox($node) ? max($width, $edges) : $width + $edges;
    }

    /** @return array{float,float} */
    private function measureContent(Node $node): array
    {
        return match (true) {
            BoxType::isTable($node) => $this->measureTable($node),
            BoxType::isFlexRow($node) => $this->measureFlexRow($node),
            default => $this->measureFlow($node),
        };
    }

    /** @return array{float,float} */
    private function measureTable(Node $table): array
    {
        $grid = new TableGrid($this, $table, 0);
        $spacing = $grid->spacing * ($grid->columnCount() + 1);

        return [array_sum($grid->minimums) + $spacing, array_sum($grid->maximums) + $spacing];
    }

    /** @return array{float,float} */
    private function measureFlexRow(Node $container): array
    {
        $gap = BoxMetrics::lengthOrZero($container, 'column-gap');
        $minimum = $maximum = 0.0;
        foreach (self::inFlowChildren($container) as $child) {
            if ($child->tag === 'br') {
                $maximum = max($maximum, 0.0);
                continue;
            }
            [$childMinimum, $childMaximum] = $this->measure($child);
            $minimum = max($minimum, $childMinimum);
            if ($childMaximum) {
                $maximum += $childMaximum + ($maximum ? $gap : 0);
            }
        }

        return [$minimum, max($maximum, $minimum)];
    }

    /** @return array{float,float} */
    private function measureFlow(Node $container): array
    {
        $minimum = $maximum = $inlineRun = 0.0;
        foreach (self::inFlowChildren($container) as $child) {
            if ($child->tag === 'br') {
                $maximum = max($maximum, $inlineRun);
                $inlineRun = 0.0;
                continue;
            }
            [$childMinimum, $childMaximum] = $this->measure($child);
            $minimum = max($minimum, $childMinimum);
            if (BoxType::isInlineLevel($child) || BoxType::isFloating($child)) {
                $inlineRun += $childMaximum;
            } else {
                $maximum = max($maximum, $inlineRun, $childMaximum);
                $inlineRun = 0.0;
            }
        }

        return [$minimum, max($maximum, $inlineRun, $minimum)];
    }

    /** @return array<int,Node> */
    private static function inFlowChildren(Node $container): array
    {
        return array_filter($container->children, static fn(Node $child) => !BoxType::isHidden($child) && !BoxType::isAbsolute($child));
    }
}
