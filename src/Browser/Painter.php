<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\Color;
use Phpromium\Graphics\Canvas;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\ImageItem;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\TextDecoration;
use Phpromium\Layout\Display\TextItem;

final class Painter
{
    private const WHITE = [255, 255, 255, 1.0];
    private const SCROLLBAR = [120, 120, 140, 0.6];
    private const SCROLLBAR_WIDTH = 6;
    private const MIN_THUMB = 24;

    public function __construct(private readonly Canvas $canvas, private readonly int $top) {}

    public function paint(Page $page, float $scroll): void
    {
        $canvas = $this->canvas;
        $canvas->clipTop = $this->top;
        $canvas->fillRect(0, $this->top, $canvas->width, $canvas->height, self::WHITE);
        $canvas->fillRect(0, $this->top, $canvas->width, $canvas->height, self::background($page));
        $offset = $this->top - $scroll;
        foreach ($page->layout->items as $item) {
            $y = $item->y + $offset;
            if ($item->isVisible() && $y <= $canvas->height && $y + $item->height >= $this->top) {
                $this->paintItem($page, $item, $offset);
            }
        }
        $this->paintScrollbar($page->layout->height, $scroll);
    }

    private function paintItem(Page $page, DisplayItem $item, float $offset): void
    {
        match (true) {
            $item instanceof TextItem => $this->paintText($item, $offset),
            $item instanceof RectangleItem => $this->canvas->fillRect($item->x, $item->y + $offset, $item->width, $item->height, $item->color),
            $item instanceof ImageItem => $this->paintImage($page, $item, $offset),
        };
    }

    private static function background(Page $page): array
    {
        $html = $page->root();
        foreach ([$html, $html->find('body')] as $node) {
            $color = Color::parse($node?->style['background-color'] ?? '');
            if ($color !== null && $color[3] > 0) {
                return $color;
            }
        }

        return self::WHITE;
    }

    private function paintImage(Page $page, ImageItem $item, float $offset): void
    {
        $source = $item->node->attribute('src');
        $this->canvas->drawImage($item->x, $item->y + $offset, $item->width, $item->height, $page->images[$source], md5($page->baseUrl . $source));
    }

    private function paintText(TextItem $item, float $offset): void
    {
        $baseline = round($item->baseline + $offset);
        $this->canvas->drawText($item->x, $baseline, $item->text, $item->font, $item->size, $item->color);
        if ($item->decoration !== TextDecoration::None) {
            $y = $item->decoration === TextDecoration::Underline ? $baseline + max(1, round($item->size * 0.1)) : $baseline - round($item->size * 0.3);
            $this->canvas->fillRect($item->x, $y, $item->width, max(1, round($item->size / 16)), $item->color);
        }
    }

    private function paintScrollbar(float $contentHeight, float $scroll): void
    {
        $viewHeight = $this->canvas->height - $this->top;
        if ($contentHeight <= $viewHeight) {
            return;
        }
        $thumb = max(self::MIN_THUMB, $viewHeight * $viewHeight / $contentHeight);
        $y = $this->top + $scroll / ($contentHeight - $viewHeight) * ($viewHeight - $thumb);
        $this->canvas->fillRect($this->canvas->width - self::SCROLLBAR_WIDTH - 2, $y, self::SCROLLBAR_WIDTH, $thumb, self::SCROLLBAR);
    }
}
