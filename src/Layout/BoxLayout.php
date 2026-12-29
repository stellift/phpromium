<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Flex\FlexFormatter;
use Phpromium\Layout\Grid\GridFormatter;
use Phpromium\Layout\Table\TableFormatter;

final class BoxLayout
{
    private const COLLAPSED_HEIGHT = 1;

    private readonly BoxSizer $sizer;
    private readonly BoxPainter $painter;
    private readonly ReplacedRenderer $replaced;

    public function __construct(private readonly LayoutContext $context)
    {
        $this->sizer = new BoxSizer($context->intrinsic, $context->replaced);
        $this->painter = new BoxPainter($context->display);
        $this->replaced = new ReplacedRenderer($context->display, $context->images);
    }

    public function place(Node $node, float $x, float $y, float $containerWidth, ?float $forcedWidth = null, bool $shrinks = false): PlacedBox
    {
        $this->context->recordAnchor($node, $y);
        $box = $this->sizer->resolve($node, $x, $y, $containerWidth, $forcedWidth, $shrinks);
        $start = $this->context->display->count();
        $background = $this->painter->addBackground($node, $box);
        $background->height = BoxType::isReplaced($node)
            ? $this->placeReplaced($node, $box, $containerWidth)
            : $this->placeContent($node, $box, $shrinks || $forcedWidth !== null || self::isolatesFloats($node));
        if (BoxPainter::isVisible($node)) {
            $this->painter->addBorders($node, $box, $background->height);
        }
        if (($node->style['position'] ?? '') === 'relative') {
            $this->shiftRelative($node, $start, $containerWidth);
        }

        return new PlacedBox($background->height, $box->outerWidth);
    }

    private function placeReplaced(Node $node, BoxGeometry $box, float $containerWidth): float
    {
        $height = $this->context->replaced->size($node, $containerWidth)[1];
        if (BoxPainter::isVisible($node)) {
            $this->replaced->render($node, $box, $height);
        }

        return $height;
    }

    private static function isolatesFloats(Node $node): bool
    {
        return !in_array($node->style['display'], ['block', 'list-item'], true)
            || in_array($node->style['overflow'] ?? '', ['hidden', 'auto', 'scroll'], true);
    }

    private function placeContent(Node $node, BoxGeometry $box, bool $isolatesFloats): float
    {
        $context = $this->context;
        $outerFloats = $context->floats;
        $outerContainingBlock = $context->containingBlock;
        if ($isolatesFloats) {
            $context->floats = new FloatContext();
        }
        if (in_array($node->style['position'] ?? '', ['relative', 'absolute', 'fixed', 'sticky'], true)) {
            $context->containingBlock = $box->paddingBox();
        }
        $start = $context->display->count();
        $height = $this->formatter($node, $box)->format();
        if ($isolatesFloats) {
            $height = max($height, $context->floats->lowestBottom() - $box->contentY);
        }
        $context->floats = $outerFloats;
        $context->containingBlock = $outerContainingBlock;
        $height = self::constrainHeight($node, $height + $box->verticalEdges, $box->verticalEdges);
        if ($height <= self::COLLAPSED_HEIGHT && in_array($node->style['overflow'] ?? '', ['hidden', 'clip'], true)) {
            $context->display->takeFrom($start);
        }

        return $height;
    }

    private function formatter(Node $node, BoxGeometry $box): Formatter
    {
        $formatter = match ($node->style['display']) {
            'flex', 'inline-flex' => FlexFormatter::class,
            'grid', 'inline-grid' => GridFormatter::class,
            'table', 'inline-table' => TableFormatter::class,
            default => BlockFormatter::class,
        };

        return new $formatter($this->context, $this, $node, $box->contentX, $box->contentY, $box->contentWidth);
    }

    private static function constrainHeight(Node $node, float $height, float $edges): float
    {
        $specified = BoxMetrics::borderBoxLength($node, 'height', null, $edges);
        if ($specified !== null) {
            $height = str_starts_with($node->style['display'], 'table') ? max($height, $specified) : $specified;
        }
        $height = min($height, BoxMetrics::borderBoxLength($node, 'max-height', null, $edges) ?? INF);

        return max($height, BoxMetrics::borderBoxLength($node, 'min-height', null, $edges) ?? -INF);
    }

    private function shiftRelative(Node $node, int $start, float $containerWidth): void
    {
        $dx = BoxMetrics::lengthOrZero($node, 'left', $containerWidth) ?: -BoxMetrics::lengthOrZero($node, 'right', $containerWidth);
        $dy = BoxMetrics::lengthOrZero($node, 'top') ?: -BoxMetrics::lengthOrZero($node, 'bottom');
        $this->context->display->shift($start, $dx, $dy);
    }

    public function placeAbsolute(Node $node, float $staticX, float $staticY): void
    {
        if (str_contains($node->style['clip'] ?? '', 'rect')) {
            return;
        }
        $container = $node->style['position'] === 'fixed' ? $this->context->viewport : $this->context->containingBlock;
        $left = BoxMetrics::length($node, 'left', $container->width);
        $right = BoxMetrics::length($node, 'right', $container->width);
        $top = BoxMetrics::length($node, 'top', 0);
        $isStretched = $left !== null && $right !== null && !isset($node->style['width']);
        $start = $this->context->display->count();
        $placed = $this->place($node, 0, 0, $container->width, $isStretched ? max(0, $container->width - $left - $right) : null, true);
        $x = match (true) {
            $left !== null => $container->x + $left,
            $right !== null => $container->x + $container->width - $right - $placed->outerWidth,
            default => $staticX,
        };
        $y = $top !== null ? $container->y + $top : $staticY;
        $this->context->display->shift($start, $x, $y + BoxMetrics::lengthOrZero($node, 'margin-top', $container->width));
    }

    public function placeFloating(Node $node, float $x, float $y, float $containerWidth): void
    {
        $start = $this->context->display->count();
        $marginTop = BoxMetrics::lengthOrZero($node, 'margin-top', $containerWidth);
        $placed = $this->place($node, 0, 0, $containerWidth, null, true);
        $width = $placed->outerWidth;
        $height = $placed->height + ($marginTop + BoxMetrics::lengthOrZero($node, 'margin-bottom', $containerWidth));
        $floats = $this->context->floats;
        [$left, $right] = $floats->freeRange($y, max(1, $height), $x, $containerWidth);
        while ($right - $left < $width - 0.5 && ($next = $floats->nextBottom($y)) !== null) {
            $y = $next;
            [$left, $right] = $floats->freeRange($y, max(1, $height), $x, $containerWidth);
        }
        $side = $node->style['float'];
        $left = $side === 'left' ? $left : $right - $width;
        $this->context->display->shift($start, $left, $y + $marginTop);
        $floats->add(new FloatingBox($side, $left, $left + $width, $y, $y + $height));
    }
}
