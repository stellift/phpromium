<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Columns\ColumnGrid;
use Phpromium\Layout\Columns\MulticolFormatter;
use Phpromium\Layout\Flex\FlexFormatter;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Grid\GridFormatter;
use Phpromium\Layout\Grid\TrackContribution;
use Phpromium\Layout\Inline\InlineFormatter;
use Phpromium\Layout\Inline\InlineMetrics;
use Phpromium\Layout\Inline\LineClamp;
use Phpromium\Layout\Table\TableFormatter;

final class BoxLayout
{
    private const HEIGHT_SENSITIVE = ['flex' => true, 'inline-flex' => true, 'grid' => true, 'inline-grid' => true, 'table' => true, 'inline-table' => true];

    public function __construct(private readonly LayoutContext $context)
    {
        $context->intrinsic->attach($this);
    }

    public function layout(Box $box, Constraints $constraints): BoxFragment
    {
        $context = $this->context;
        $isCacheable = ($box->isIsolated || $context->floats->isEmpty()) && $context->lineClamp === null;
        $cached = $isCacheable ? $box->cache->find($constraints) : null;
        $fragment = $cached ?? ($box->isReplaced ? $this->layoutReplaced($box, $constraints) : $this->layoutBox($box, $constraints));
        if ($cached === null && $isCacheable && ($box->isIsolated || $context->floats->isEmpty())) {
            $box->cache->remember($constraints, $fragment);
        }
        $context->isHeightQueried = $context->isHeightQueried || $fragment->usesContainerHeight;

        return $fragment;
    }

    private function layoutReplaced(Box $box, Constraints $constraints): BoxFragment
    {
        [$width, $height] = $this->context->replaced->size($box, $constraints);
        $fragment = new BoxFragment($box, $width, $height, $box->edges($constraints->containerWidth));
        $fragment->naturalHeight = $height;
        $fragment->usesContainerHeight = $box->usesContainerHeight;
        $fragment->usesOwnHeight = true;
        $fragment->marginAfter = new CollapsedMargin($box->margin('bottom', $constraints->containerWidth));

        return $fragment;
    }

    private function layoutBox(Box $box, Constraints $constraints): BoxFragment
    {
        $edges = $box->edges($constraints->containerWidth);
        $fragment = $this->createFragment($box, $constraints);
        $size = HeightRange::resolve($box, $constraints, $this->context->sizer, $fragment->width, $edges);
        $space = $size->contentSpace($fragment, $constraints, $this->context->passesHeightThrough($box));
        $fragment->hasDefiniteHeight = $space->percentageHeight !== null;
        $content = max($this->formatContent($fragment, $space, $constraints), self::markerHeight($box));
        $natural = ($box->hasContainedHeight() ? 0.0 : $content) + $fragment->edges->vertical;
        $fragment->naturalHeight = $natural;
        $fragment->height = $size->apply($box, $natural);
        if ($box->node->tag === 'button' && !$box->isAnonymous && $box->display !== 'flex' && $box->display !== 'inline-flex') {
            $fragment->usesOwnHeight = true;
            $fragment->shiftContents(max(0.0, $fragment->height - $natural) / 2);
        }

        return $fragment;
    }

    private static function markerHeight(Box $box): float
    {
        return $box->display === 'list-item' && ($box->style['list-style-type'] ?? 'none') !== 'none' ? InlineMetrics::of($box)->lineHeight : 0.0;
    }

    private function createFragment(Box $box, Constraints $constraints): BoxFragment
    {
        $edges = $box->edges($constraints->containerWidth);
        $width = $this->context->sizer->width($box, $constraints, $edges);
        $legend = $this->context->tree->legend($box);
        $placement = $legend === null ? null : FieldsetLegend::place($legend, $this, $width, $edges);
        $fragment = new BoxFragment($box, $width, 0.0, $placement?->edges ?? $edges);
        $placement?->attachTo($fragment);
        $fragment->marginAfter = new CollapsedMargin($box->margin('bottom', $constraints->containerWidth));

        return $fragment;
    }

    /** @return list<TrackContribution> */
    public function measureSubgridRows(Box $box, Constraints $constraints): array
    {
        $fragment = $this->createFragment($box, $constraints);
        $size = HeightRange::resolve($box, $constraints, $this->context->sizer, $fragment->width, $fragment->edges);

        return (new GridFormatter($this->context, $this, $fragment, $size->contentSpace($fragment, $constraints, $this->context->passesHeightThrough($box))))->measureRows();
    }

    public function measureColumnLines(Box $box, float $width): float
    {
        $constraints = new Constraints($width, null, $width);
        $fragment = $this->createFragment($box, $constraints);
        $size = HeightRange::resolve($box, $constraints, $this->context->sizer, $width, $fragment->edges);

        return (new FlexFormatter($this->context, $this, $fragment, $size->contentSpace($fragment, $constraints, $this->context->passesHeightThrough($box))))->measureColumnLines();
    }

    private function formatContent(BoxFragment $fragment, ContentSpace $space, Constraints $constraints): float
    {
        $context = $this->context;
        $box = $fragment->box;
        $outerQuery = $context->isHeightQueried;
        $context->isHeightQueried = false;
        $outerClamp = $context->lineClamp;
        $context->lineClamp = LineClamp::of($box) ?? ($box->isIsolated ? null : $outerClamp);
        $natural = $box->isIsolated ? $this->formatIsolated($fragment, $space) : $this->formatter($fragment, $space)->format();
        $context->lineClamp = $outerClamp;
        $fragment->hasRelativeHeights = $context->isHeightQueried;
        $fragment->usesOwnHeight = $context->isHeightQueried || isset(self::HEIGHT_SENSITIVE[$box->display]);
        $fragment->usesContainerHeight = ($context->isHeightQueried && $context->passesHeightThrough($box))
            || (!$box->isAnonymous && $box->usesContainerHeight && $constraints->height === null);
        $context->isHeightQueried = $outerQuery;

        return $natural;
    }

    public function formatIsolated(BoxFragment $fragment, ContentSpace $space): float
    {
        $context = $this->context;
        $outer = [$context->floats, $context->originX, $context->originY];
        $context->floats = new FloatContext();
        $context->originX = $context->originY = 0.0;
        $natural = $this->formatter($fragment, $space)->format();
        $natural = max($natural, $context->floats->lowestBottom() - $fragment->edges->top);
        [$context->floats, $context->originX, $context->originY] = $outer;

        return $natural;
    }

    private function formatter(BoxFragment $fragment, ContentSpace $space): Formatter
    {
        $this->context->tree->children($fragment->box);
        $formatter = ColumnGrid::isRequestedBy($fragment->box) ? MulticolFormatter::class : match ($fragment->box->display) {
            'flex', 'inline-flex' => FlexFormatter::class,
            'grid', 'inline-grid' => GridFormatter::class,
            'table', 'inline-table' => TableFormatter::class,
            default => $fragment->box->hasInlineChildren ? InlineFormatter::class : BlockFormatter::class,
        };

        return new $formatter($this->context, $this, $fragment, $space);
    }
}
