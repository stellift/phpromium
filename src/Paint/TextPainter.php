<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Css\Length;
use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Layout\Display\TextDecoration;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Paint\Style\Shadow;
use Phpromium\Paint\Style\StyleColor;

final class TextPainter
{
    private const THIN_BLUR = 0.5;
    private const WHITE = [255, 255, 255, 1.0];

    public function __construct(private readonly Canvas $canvas) {}

    public function paint(TextItem $item, float $offset): void
    {
        $baseline = $item->baseline + $offset;
        $shadows = $item->node->style['text-shadow'] ?? 'none';
        if ($shadows !== 'none') {
            foreach (array_reverse(Shadow::parseList($shadows, $item->size, $item->node->style['color'])) as $shadow) {
                $this->paintShadow($item, $baseline, $shadow);
            }
        }
        $this->paintDecorated($item, $item->x, $baseline, $item->color, self::decorationColor($item));
    }

    public function paintSilhouette(TextItem $item, float $offset): void
    {
        $this->paintDecorated($item, $item->x, $item->baseline + $offset, self::WHITE, self::WHITE);
    }

    /** @return array{int,int,int,float} */
    private static function decorationColor(TextItem $item): array
    {
        $value = $item->node->style['text-decoration-color'] ?? null;

        return $value === null ? $item->color : StyleColor::parse($value, $item->node->style['color']) ?? $item->color;
    }

    /**
     * @param array{int,int,int,float} $color
     * @param array{int,int,int,float} $lineColor
     */
    private function paintDecorated(TextItem $item, float $x, float $baseline, array $color, array $lineColor): void
    {
        if ($item->decoration === TextDecoration::Underline || $item->decoration === TextDecoration::Overline) {
            $this->paintLine($item, $x, $baseline, $lineColor);
        }
        $this->canvas->drawText($x, $baseline, $item->text, $item->font, $item->size, $color, $item->letterSpacing);
        if ($item->decoration === TextDecoration::LineThrough) {
            $this->paintLine($item, $x, $baseline, $lineColor);
        }
    }

    /** @param array{int,int,int,float} $color */
    private function paintLine(TextItem $item, float $x, float $baseline, array $color): void
    {
        $lineStyle = $item->node->style;
        $specified = Length::resolve($lineStyle['text-decoration-thickness'] ?? null, $item->size, $item->size);
        $thickness = max(1.0, round($specified ?? $item->size / 16));
        $gap = Length::resolve($lineStyle['text-underline-offset'] ?? null, $item->size, $item->size) ?? $item->size * 0.1;
        $baseline = round($baseline);
        $y = match ($item->decoration) {
            TextDecoration::Underline => $baseline + max(1.0, round($gap)),
            TextDecoration::Overline => $baseline - round($item->size * $item->font->ascent),
            default => $baseline - round($item->size * 0.3),
        };
        $style = $lineStyle['text-decoration-style'] ?? 'solid';
        if ($style === 'dotted' || $style === 'dashed') {
            $line = [[$x, $y + $thickness / 2], [$x + $item->width, $y + $thickness / 2]];
            $this->canvas->fillPath(DashedLine::dashes($line, $thickness, $style === 'dotted', false, false), $color);
            return;
        }
        $this->canvas->fillRect($x, $y, $item->width, $thickness, $color);
        if ($style === 'double') {
            $this->canvas->fillRect($x, $y + 2 * $thickness, $item->width, $thickness, $color);
        }
    }

    private function paintShadow(TextItem $item, float $baseline, Shadow $shadow): void
    {
        $x = $item->x + $shadow->offsetX;
        $baseline += $shadow->offsetY;
        if ($shadow->blur <= self::THIN_BLUR) {
            $this->paintDecorated($item, $x, $baseline, $shadow->color, $shadow->color);
            return;
        }
        $reach = $shadow->blur * 1.5;
        [$left, $top, $right, $bottom] = $this->canvas->transform->boundsOf($x - $reach, $baseline - $item->size - $reach, $x + $item->width + $reach, $baseline + $item->size * 0.4 + $reach);
        $bounds = PixelBounds::around($left, $top, $right, $bottom);
        $visible = $bounds->intersect($this->canvas->clip);
        if ($visible->isEmpty()) {
            return;
        }
        $layer = new Canvas($bounds->right - $bounds->left, $bounds->bottom - $bounds->top);
        $layer->transform = AffineTransform::translation(-$bounds->left, -$bounds->top)->after($this->canvas->transform);
        $black = [0, 0, 0, 1.0];
        (new self($layer))->paintDecorated($item, $x, $baseline, $black, $black);
        $weights = BlurredCoverage::fromBlackOnWhite($layer->rows, $layer->width, $shadow->deviation * $this->canvas->transform->a);
        $this->canvas->fillWeights($bounds->left, $bounds->top, $weights, $shadow->color);
    }
}
