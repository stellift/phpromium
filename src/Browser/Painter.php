<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\Color;
use Phpromium\Graphics\Canvas;
use Phpromium\Paint\BoxDecorationPainter;
use Phpromium\Paint\DisplayIndex;
use Phpromium\Paint\DisplayListPainter;
use Phpromium\Paint\ScrollView;
use Phpromium\Paint\Style\BoxDecoration;
use Phpromium\Paint\Style\ScrollbarColor;

final class Painter
{
    private const WHITE = [255, 255, 255, 1.0];
    private const DARK = [18, 18, 18, 1.0];
    private const SCROLLBAR_WIDTH = 6;
    private const MIN_THUMB = 24;

    public function __construct(private readonly Canvas $canvas, private readonly int $top) {}

    public function paint(Page $page, float $scroll): void
    {
        $collectsCycles = gc_enabled();
        gc_disable();
        $this->paintPage($page, $scroll);
        if ($collectsCycles) {
            gc_enable();
        }
    }

    private function paintPage(Page $page, float $scroll): void
    {
        $canvas = $this->canvas;
        $canvas->resetState($this->top);
        $view = new ScrollView($this->top, $scroll, $canvas->height - $this->top);
        $this->paintCanvasBackground($page, $view);
        $items = $page->layout->items;
        (new DisplayListPainter($canvas, $page->images, $page->url, $view))->paint($items, 0, count($items), DisplayIndex::of($page->layout));
        $canvas->resetState($this->top);
        $this->paintScrollbar($page->layout->height, $scroll, ScrollbarColor::of($page->root()->style));
    }

    private function paintCanvasBackground(Page $page, ScrollView $view): void
    {
        $canvas = $this->canvas;
        $html = $page->root();
        $base = isset($html->style['used-color-scheme']) ? self::DARK : self::WHITE;
        $canvas->fillRect(0, $this->top, $canvas->width, $canvas->height, $base);
        foreach ([$html, $html->find('body')] as $node) {
            $color = Color::parse($node?->style['background-color'] ?? '');
            $decoration = $node === null ? null : BoxDecoration::ofCanvas($node->style);
            if ($decoration === null && ($color === null || $color[3] <= 0)) {
                continue;
            }
            $canvas->fillRect(0, $this->top, $canvas->width, $canvas->height, $color ?? $base);
            if ($decoration !== null) {
                $this->paintCanvasLayers($page, $decoration, $view);
            }
            return;
        }
    }

    private function paintCanvasLayers(Page $page, BoxDecoration $decoration, ScrollView $view): void
    {
        $canvas = $this->canvas;
        $boxes = new BoxDecorationPainter($canvas, $page->images, $page->url);
        $height = max($page->layout->height, $canvas->height - $this->top);
        $shape = $boxes->shape(null, 0, $view->offset, $canvas->width, $height);
        $boxes->paintLayers($decoration, $shape, [0.0, $view->offset, (float) $canvas->width, $height]);
    }

    /** @param array{int,int,int,float} $color */
    private function paintScrollbar(float $contentHeight, float $scroll, array $color): void
    {
        $viewHeight = $this->canvas->height - $this->top;
        if ($contentHeight <= $viewHeight) {
            return;
        }
        $thumb = max(self::MIN_THUMB, $viewHeight * $viewHeight / $contentHeight);
        $y = $this->top + $scroll / ($contentHeight - $viewHeight) * ($viewHeight - $thumb);
        $this->canvas->fillRect($this->canvas->width - self::SCROLLBAR_WIDTH - 2, $y, self::SCROLLBAR_WIDTH, $thumb, $color);
    }
}
