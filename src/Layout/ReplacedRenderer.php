<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\ImageItem;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\TextItem;

final class ReplacedRenderer
{
    private const FOCUS_ATTRIBUTE = 'data-foco';
    private const CARET_COLOR = [0, 0, 0, 1.0];
    private const TICK_COLOR = [30, 100, 220, 1.0];
    private const TICK_INSET = 3;
    private const TICK_SIZE = 7;
    private const PLACEHOLDER_TEXT_COLOR = [130, 130, 130, 1.0];
    private const MISSING_IMAGE_COLOR = [236, 236, 236, 1.0];
    private const MISSING_IMAGE_MIN_SIZE = 8;
    private const ALTERNATIVE_TEXT_COLOR = [110, 110, 110, 1.0];
    private const ALTERNATIVE_TEXT_INSET = 4;
    private const ALTERNATIVE_TEXT_BASELINE = 14;

    /** @param array<string,array> $images */
    public function __construct(private readonly DisplayList $display, private readonly array $images) {}

    public function render(Node $node, BoxGeometry $box, float $height): void
    {
        match (true) {
            $node->tag === 'img' => $this->renderImage($node, $box, $height),
            FormControl::isTickable($node) => $this->renderTick($node, $box),
            default => $this->renderTextControl($node, $box, $height),
        };
    }

    private function renderImage(Node $node, BoxGeometry $box, float $height): void
    {
        if (isset($this->images[$node->attribute('src') ?? ''])) {
            $this->display->add(new ImageItem($box->x, $box->y, $box->width, $height, $node));
        } elseif ($box->width > self::MISSING_IMAGE_MIN_SIZE && $height > self::MISSING_IMAGE_MIN_SIZE) {
            $this->display->add(new RectangleItem($box->x, $box->y, $box->width, $height, self::MISSING_IMAGE_COLOR, $node));
            $this->renderAlternativeText($node, $box, $height);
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
            $this->display->add(new RectangleItem($box->x + self::TICK_INSET, $box->y + self::TICK_INSET, self::TICK_SIZE, self::TICK_SIZE, self::TICK_COLOR, $node));
        }
    }

    private function renderTextControl(Node $node, BoxGeometry $box, float $height): void
    {
        $value = self::maskedText($node);
        $isEmpty = $value === '';
        $text = $isEmpty ? $node->attribute('placeholder') ?? '' : $value;
        $color = $isEmpty ? self::PLACEHOLDER_TEXT_COLOR : TextStyle::color($node->style);
        $font = Font::pick($node->style);
        $size = $node->style['font-size'];
        $isMultiline = $node->tag === 'textarea';
        $firstBaseline = $isMultiline ? $box->contentY + $size : $box->y + $height / 2 + $size * 0.35;
        $caretX = $box->contentX;
        $baseline = $firstBaseline;
        foreach ($isMultiline ? explode("\n", $text) : [str_replace("\n", ' ', $text)] as $index => $line) {
            $line = self::visibleTail($line, $font, $size, $box->contentWidth);
            $width = $font->width($line, $size);
            $x = $box->contentX + ($node->style['text-align'] === 'center' ? max(0, ($box->contentWidth - $width) / 2) : 0);
            $baseline = $firstBaseline + $index * $size * ReplacedSizer::CONTROL_LINE_HEIGHT;
            $caretX = $x + ($isEmpty ? 0 : $width);
            $this->display->add(new TextItem($x, $box->y, $width, $height, $node, $line, $font, $size, $color, $baseline));
        }
        if ($node->attribute(self::FOCUS_ATTRIBUTE) !== null) {
            $this->display->add(new RectangleItem($caretX, $baseline - $size * 0.85, 1, $size * 1.1, self::CARET_COLOR, $node));
        }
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
