<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Dom\TextCaret;
use Phpromium\Graphics\Font;
use Phpromium\Layout\Controls\ControlRenderer;
use Phpromium\Layout\Controls\ControlText;
use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\ImageItem;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\SvgItem;
use Phpromium\Layout\Display\TextItem;

final class ReplacedRenderer
{
    private const FOCUS_ATTRIBUTE = 'data-foco';
    private const SELECTION_COLOR = [51, 144, 255, 0.35];
    private const TICK_COLOR = [30, 100, 220, 1.0];
    private const DARK_TICK_COLOR = [153, 200, 255, 1.0];
    private const TICK_INSET = 3;
    private const TICK_SIZE = 7;
    private const PLACEHOLDER_COLOR = [117, 117, 117, 1.0];
    private const MISSING_IMAGE_COLOR = [236, 236, 236, 1.0];
    private const MISSING_IMAGE_MIN_SIZE = 8;
    private const NEGLIGIBLE_OVERFLOW = 0.5;
    private const ALTERNATIVE_TEXT_COLOR = [110, 110, 110, 1.0];
    private const ALTERNATIVE_TEXT_INSET = 4;
    private const ALTERNATIVE_TEXT_BASELINE = 14;

    /** @param array<string,array> $images */
    public function __construct(private readonly DisplayList $display, private readonly array $images) {}

    public function render(Node $node, BoxGeometry $box, float $height): void
    {
        match (true) {
            $node->tag === 'img' => $this->renderImage($node, $box, $height),
            $node->tag === 'svg' => $this->renderSvg($node, $box, $height),
            $node->tag === 'iframe' => null,
            FormControl::isTickable($node) => $this->renderTick($node, $box),
            ControlRenderer::canRender($node, $node->attribute(self::FOCUS_ATTRIBUTE) !== null) => (new ControlRenderer($this->display))->render($node, $box, $height),
            default => $this->renderTextControl($node, $box, $height),
        };
    }

    private function renderImage(Node $node, BoxGeometry $box, float $height): void
    {
        $source = ImageSource::of($node);
        $image = $this->images[$source->reference] ?? null;
        $contentHeight = max(0, $height - $box->verticalEdges);
        if ($image !== null) {
            $this->renderLoadedImage($node, $box, $contentHeight, $image, $source);
        } elseif ($source->reference !== '' && $box->width > self::MISSING_IMAGE_MIN_SIZE && $height > self::MISSING_IMAGE_MIN_SIZE) {
            $this->display->add(new RectangleItem($box->contentX, $box->contentY, $box->contentWidth, $contentHeight, self::MISSING_IMAGE_COLOR, $node));
            $this->renderAlternativeText($node, $box, $height);
        }
    }

    /** @param array{w:int,h:int,naturalWidth?:int,naturalHeight?:int,svg?:Node} $image */
    private function renderLoadedImage(Node $node, BoxGeometry $box, float $height, array $image, ImageSource $source): void
    {
        $natural = NaturalSize::ofImage($node, $image, $source->density);
        [$x, $y, $width, $fittedHeight] = ObjectFit::place($node, $box->contentX, $box->contentY, $box->contentWidth, $height, $natural->width, $natural->height);
        $item = isset($image['svg'])
            ? new SvgItem($x, $y, $width, $fittedHeight, $node, $image['svg'])
            : new ImageItem($x, $y, $width, $fittedHeight, $node, $source->reference);
        $overflows = $width > $box->contentWidth + self::NEGLIGIBLE_OVERFLOW || $fittedHeight > $height + self::NEGLIGIBLE_OVERFLOW;
        if (!$overflows) {
            $this->display->add($item);

            return;
        }
        $this->display->add(new PushEffectItem($box->contentX, $box->contentY, $box->contentWidth, $height, $node, clipRadii: [0.0, 0.0, 0.0, 0.0]));
        $this->display->add($item);
        $this->display->add(new PopEffectItem($box->contentX, $box->contentY, $box->contentWidth, $height, $node));
    }

    private function renderSvg(Node $node, BoxGeometry $box, float $height): void
    {
        $contentHeight = $height - $box->verticalEdges;
        if ($box->contentWidth > 0 && $contentHeight > 0) {
            $this->display->add(new SvgItem($box->contentX, $box->contentY, $box->contentWidth, $contentHeight, $node, $node));
        }
    }

    private function renderAlternativeText(Node $node, BoxGeometry $box, float $height): void
    {
        $text = $node->attribute('alt') ?? '';
        $font = Font::pick($node->style);
        $size = ReplacedSizer::ALTERNATIVE_TEXT_SIZE;
        if ($text === '' || $height < self::ALTERNATIVE_TEXT_BASELINE || $font->width($text, $size) > $box->width) {
            return;
        }
        $x = $box->x + self::ALTERNATIVE_TEXT_INSET;
        $baseline = $box->y + self::ALTERNATIVE_TEXT_BASELINE;
        $this->display->add(new TextItem($x, $box->y, $box->width, $height, $node, $text, $font, $size, self::ALTERNATIVE_TEXT_COLOR, $baseline));
    }

    private function renderTick(Node $node, BoxGeometry $box): void
    {
        if ($node->attribute('checked') !== null) {
            $this->display->add(new RectangleItem($box->x + self::TICK_INSET, $box->y + self::TICK_INSET, self::TICK_SIZE, self::TICK_SIZE, isset($node->style['used-color-scheme']) ? self::DARK_TICK_COLOR : self::TICK_COLOR, $node));
        }
    }

    private function renderTextControl(Node $node, BoxGeometry $box, float $height): void
    {
        $value = self::maskedText($node);
        $isEmpty = $value === '';
        $text = $isEmpty ? $node->attribute('placeholder') ?? '' : $value;
        $color = $isEmpty ? self::placeholderColor($node) : TextStyle::color($node->style);
        $font = Font::pick($node->style);
        $size = $node->style['font-size'];
        $isMultiline = $node->tag === 'textarea';
        $lineHeight = TextStyle::lineHeight($node->style, $font);
        $firstBaseline = $isMultiline ? $box->contentY + TextStyle::ascent($node->style, $font, $lineHeight) : $box->y + ControlText::baseline($node, $height);
        $edges = [];
        $selection = $node->attribute(self::FOCUS_ATTRIBUTE) === null || $isEmpty ? null : ControlSelection::of($node);
        $lineEnd = -1;
        foreach ($isMultiline ? explode("\n", $text) : [str_replace("\n", ' ', $text)] as $index => $line) {
            $lineEnd += strlen($line) + 1;
            $line = self::visibleTail($line, $font, $size, $box->contentWidth);
            $width = $font->width($line, $size);
            $x = $box->contentX + ($node->style['text-align'] === 'center' ? max(0, ($box->contentWidth - $width) / 2) : 0);
            $baseline = $firstBaseline + $index * $lineHeight;
            $edges[] = [$x + ($isEmpty ? 0 : $width), $baseline];
            $span = $selection?->span($line, $lineEnd - strlen($line), $font, $size);
            if ($span !== null) {
                $this->display->add(new RectangleItem($x + $span[0], $baseline - $size * 0.95, $span[1], $size * 1.25, self::SELECTION_COLOR, $node));
            }
            $this->display->add(new TextItem($x, $box->y, $width, $height, $node, $line, $font, $size, $color, $baseline));
        }
        if ($node->attribute(self::FOCUS_ATTRIBUTE) !== null) {
            [$before, $after] = TextCaret::split($node);
            $after = $isMultiline ? explode("\n", $after)[0] : $after;
            $after = FormControl::type($node) === 'password' ? str_repeat('*', count(Font::chars($after))) : $after;
            [$edge, $baseline] = $edges[$isMultiline ? min(substr_count($before, "\n"), count($edges) - 1) : 0];
            $caretX = max($box->contentX, $edge - ($after === '' ? 0 : $font->width($after, $size)));
            $this->display->add(new RectangleItem($caretX, $baseline - $size * 0.85, 1, $size * 1.1, TextStyle::caretColor($node->style), $node));
        }
    }

    /** @return array{int,int,int,float} */
    private static function placeholderColor(Node $node): array
    {
        if ($node->placeholderStyle === null) {
            return self::PLACEHOLDER_COLOR;
        }
        $color = TextStyle::color($node->placeholderStyle);
        $color[3] *= (float) ($node->placeholderStyle['opacity'] ?? 1);

        return $color;
    }

    private static function maskedText(Node $node): string
    {
        $text = ControlText::of($node);

        return FormControl::type($node) === 'password' ? str_repeat('*', count(Font::chars($text))) : $text;
    }

    private static function visibleTail(string $line, Font $font, float $size, float $width): string
    {
        while ($line !== '' && $font->width($line, $size) > $width + 1) {
            $line = preg_replace('/^./su', '', $line) ?? '';
        }

        return $line;
    }
}
