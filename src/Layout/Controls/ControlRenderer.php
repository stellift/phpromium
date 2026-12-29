<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Css\Color;
use Phpromium\Css\PseudoClass;
use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Layout\BoxGeometry;
use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\SvgItem;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Layout\Drawing;
use Phpromium\Layout\TextStyle;

final class ControlRenderer
{
    private const DROPDOWN_TEXT_INSET = 4;
    private const CHEVRON_SIZE = 10;
    private const CHEVRON_INSET = 2;
    private const CHEVRON = '<path d="M1 3l4 4 4-4"/>';
    private const CALENDAR = '<path d="M2 3h12v11H2zM2 5h12M5 1v2M11 1v2"/>';
    private const CLOCK = '<circle cx="8" cy="8" r="6.5"/><path d="M8 4v4l3 2"/>';
    private const SELECTED_ROW_COLOR = [206, 206, 206, 1.0];
    private const DARK_SELECTED_ROW_COLOR = [84, 84, 84, 1.0];
    private const SWATCH_BORDER = '#777';
    private const DEFAULT_SWATCH = '#000000';
    private const SWATCH_PADDING_X = 2;
    private const SWATCH_PADDING_Y = 4;

    public function __construct(private readonly DisplayList $display) {}

    public static function canRender(Node $control, bool $isFocused): bool
    {
        return in_array($control->tag, ['select', 'progress', 'meter'], true) || ($control->tag === 'input' && match (FormControl::type($control)) {
            'range', 'color', 'file' => true,
            'checkbox', 'radio' => ControlType::hasNativeLook($control),
            default => !$isFocused && DateField::is($control),
        });
    }

    public function render(Node $control, BoxGeometry $box, float $height): void
    {
        $contentHeight = max(0.0, $height - $box->verticalEdges);
        $baseline = $box->y + ControlText::baseline($control, $height);
        match (true) {
            ControlType::isList($control) => $this->renderList($control, $box, $contentHeight),
            $control->tag === 'select' => $this->renderDropdown($control, $box, $height, $baseline),
            ControlType::isInput($control, 'color') => $this->renderColor($control, $box, $contentHeight),
            ControlType::isInput($control, 'file') => $this->renderFile($control, $box, $contentHeight, $baseline),
            DateField::is($control) => $this->renderDate($control, $box, $contentHeight, $baseline),
            $box->contentWidth > 0 && $contentHeight > 0 => $this->draw($control, $box->contentX, $box->contentY, $box->contentWidth, $contentHeight, self::drawing($control, $box->contentWidth, $contentHeight)),
            default => null,
        };
    }

    private static function drawing(Node $control, float $width, float $height): Node
    {
        return match (true) {
            FormControl::isTickable($control) => TickDrawing::create($control, $width, $height),
            $control->tag === 'input' => RangeDrawing::create($control, $width, $height),
            default => GaugeDrawing::create($control, $width, $height),
        };
    }

    private function renderDropdown(Node $select, BoxGeometry $box, float $height, float $baseline): void
    {
        $isNative = ControlType::hasNativeLook($select);
        $inset = $isNative ? self::DROPDOWN_TEXT_INSET : 0;
        $chevronWidth = $isNative ? self::CHEVRON_SIZE + self::CHEVRON_INSET : 0;
        $available = max(0.0, $box->contentWidth - $inset - $chevronWidth);
        $this->renderText($select, ControlText::of($select), $box->contentX + $inset, $box->y, $height, $baseline, $available);
        if ($isNative) {
            $right = $box->x + $box->width - $box->borderRight - self::CHEVRON_INSET;
            $this->draw($select, $right - self::CHEVRON_SIZE, $box->y + ($height - self::CHEVRON_SIZE) / 2, self::CHEVRON_SIZE, self::CHEVRON_SIZE, self::strokedIcon($select, self::CHEVRON_SIZE, 2.0, self::CHEVRON));
        }
    }

    private function renderList(Node $list, BoxGeometry $box, float $height): void
    {
        $rowHeight = ControlSize::listRowHeight($list);
        $font = Font::pick($list->style);
        $size = $list->style['font-size'];
        $ascent = ($rowHeight - ControlText::contentHeight($font, $size)) / 2 + round($font->ascent * $size);
        $selectedColor = isset($list->style['used-color-scheme']) ? self::DARK_SELECTED_ROW_COLOR : self::SELECTED_ROW_COLOR;
        $this->clip($list, $box->contentX, $box->contentY, $box->contentWidth, $height, function () use ($list, $box, $height, $rowHeight, $ascent, $selectedColor): void {
            foreach (array_slice(FormControl::options($list), 0, (int) ceil($height / $rowHeight)) as $index => $option) {
                $y = $box->contentY + $index * $rowHeight;
                if ($option->attribute('selected') !== null) {
                    $this->display->add(new RectangleItem($box->contentX, $y, $box->contentWidth, $rowHeight, $selectedColor, $list));
                }
                $this->renderText($list, ControlText::ofOption($option), $box->contentX + ControlSize::LIST_OPTION_PADDING, $y, $rowHeight, $y + $ascent);
            }
        });
    }

    private function renderDate(Node $control, BoxGeometry $box, float $height, float $baseline): void
    {
        $size = $control->style['font-size'];
        $iconX = $box->contentX + $box->contentWidth - $size;
        $this->renderText($control, DateField::text($control), $box->contentX, $box->contentY, $height, $baseline, max(0.0, $box->contentWidth - $size));
        if (PseudoClass::isDisabled($control)) {
            return;
        }
        $icon = self::strokedIcon($control, 16, 1.5, ControlType::isInput($control, 'time') ? self::CLOCK : self::CALENDAR);
        $this->draw($control, $iconX, $box->contentY + ($height - $size) / 2, $size, $size, $icon);
    }

    private function renderColor(Node $control, BoxGeometry $box, float $height): void
    {
        $value = FormControl::value($control);
        $color = preg_match('/^#[0-9a-f]{6}$/i', $value) ? $value : self::DEFAULT_SWATCH;
        $width = $box->contentWidth - 2 * self::SWATCH_PADDING_X;
        $height -= 2 * self::SWATCH_PADDING_Y;
        if ($width > 1 && $height > 1) {
            $shape = self::outlinedBox($width, $height, 0, $color, self::SWATCH_BORDER);
            $this->draw($control, $box->contentX + self::SWATCH_PADDING_X, $box->contentY + self::SWATCH_PADDING_Y, $width, $height, $shape);
        }
    }

    private function renderFile(Node $control, BoxGeometry $box, float $height, float $baseline): void
    {
        $size = $control->style['font-size'];
        $colors = ControlColors::of($control);
        $buttonWidth = FileField::buttonWidth($control, Font::pick($control->style), $size);
        $this->clip($control, $box->contentX, $box->contentY, $box->contentWidth, $height, function () use ($control, $box, $height, $baseline, $buttonWidth, $colors): void {
            $this->draw($control, $box->contentX, $box->contentY, $buttonWidth, $height, self::outlinedBox($buttonWidth, $height, 2, $colors->button, $colors->buttonBorder));
            $this->renderText($control, FileField::buttonLabel($control), $box->contentX + FileField::BUTTON_PADDING, $box->contentY, $height, $baseline, color: Color::parse($colors->buttonText));
            $this->renderText($control, FileField::EMPTY_LABEL, $box->contentX + $buttonWidth + FileField::GAP, $box->contentY, $height, $baseline);
        });
    }

    /** @param ?array{int,int,int,float} $color */
    private function renderText(Node $control, string $text, float $x, float $y, float $height, float $baseline, float $available = INF, ?array $color = null): void
    {
        $font = Font::pick($control->style);
        $size = $control->style['font-size'];
        $width = $font->width($text, $size);
        $add = fn() => $this->display->add(new TextItem($x, $y, $width, $height, $control, $text, $font, $size, $color ?? TextStyle::color($control->style), $baseline));
        $width > $available ? $this->clip($control, $x, $y, $available, $height, $add) : $add();
    }

    private function clip(Node $control, float $x, float $y, float $width, float $height, callable $render): void
    {
        $this->display->add(new PushEffectItem($x, $y, $width, $height, $control, clipRadii: [0.0, 0.0, 0.0, 0.0]));
        $render();
        $this->display->add(new PopEffectItem($x, $y, $width, $height, $control));
    }

    private function draw(Node $control, float $x, float $y, float $width, float $height, Node $drawing): void
    {
        if ($width > 0 && $height > 0) {
            $this->display->add(new SvgItem($x, $y, $width, $height, $control, $drawing));
        }
    }

    private static function strokedIcon(Node $control, int $size, float $strokeWidth, string $shapes): Node
    {
        $color = Drawing::color(TextStyle::color($control->style));

        return Drawing::of("viewBox=\"0 0 $size $size\" fill=\"none\" stroke=\"$color\" stroke-width=\"$strokeWidth\"", $shapes);
    }

    private static function outlinedBox(float $width, float $height, int $radius, string $color, string $border): Node
    {
        $shape = sprintf('<rect x=".5" y=".5" width="%s" height="%s" rx="%d"/>', $width - 1, $height - 1, $radius);

        return Drawing::of("viewBox=\"0 0 $width $height\" fill=\"$color\" stroke=\"$border\"", $shape);
    }
}
