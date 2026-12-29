<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\Font;

final class Toolbar
{
    public const HEIGHT = 42;
    public const BACK = 'back';
    public const FORWARD = 'forward';
    public const RELOAD = 'reload';
    public const ADDRESS = 'address';

    private const BACKGROUND = [226, 228, 242, 1.0];
    private const SEPARATOR = [180, 184, 210, 1.0];
    private const ENABLED = [40, 40, 60, 1.0];
    private const DISABLED = [180, 180, 195, 1.0];
    private const FIELD = [255, 255, 255, 1.0];
    private const FIELD_BORDER = [190, 194, 215, 1.0];
    private const FIELD_BORDER_FOCUSED = [79, 91, 147, 1.0];
    private const SELECTION = [185, 205, 255, 1.0];
    private const STATUS = [90, 90, 120, 1.0];
    private const FONT_SIZE = 14;
    private const FIELD_LEFT = 112;
    private const FIELD_MARGIN = 202;

    public string $address = '';
    public string $status = '';
    public private(set) bool $isFocused = false;
    private bool $isAllSelected = false;

    public function focus(): void
    {
        $this->isFocused = $this->isAllSelected = true;
    }

    public function blur(): void
    {
        $this->isFocused = false;
    }

    public function type(string $text): void
    {
        if ($text !== '') {
            $this->address = ($this->isAllSelected ? '' : $this->address) . $text;
            $this->isAllSelected = false;
        }
    }

    public function erase(): void
    {
        $this->address = $this->isAllSelected ? '' : preg_replace('/.$/su', '', $this->address);
        $this->isAllSelected = false;
    }

    public static function controlAt(int $x): string
    {
        return match (true) {
            $x < 38 => self::BACK,
            $x < 72 => self::FORWARD,
            $x < 108 => self::RELOAD,
            default => self::ADDRESS,
        };
    }

    public function paint(Canvas $canvas, History $history): void
    {
        $font = Font::get('sans');
        $canvas->resetState();
        $canvas->fillRect(0, 0, $canvas->width, self::HEIGHT, self::BACKGROUND);
        $canvas->fillRect(0, self::HEIGHT - 1, $canvas->width, 1, self::SEPARATOR);
        $canvas->drawText(12, 27, '←', $font, 20, $history->canMove(-1) ? self::ENABLED : self::DISABLED);
        $canvas->drawText(44, 27, '→', $font, 20, $history->canMove(1) ? self::ENABLED : self::DISABLED);
        $canvas->drawText(80, 26, 'F5', $font, self::FONT_SIZE, self::ENABLED);
        $this->paintAddress($canvas, $font);
        $canvas->drawText($canvas->width - 82, 26, $this->status, $font, 12, self::STATUS);
    }

    private function paintAddress(Canvas $canvas, Font $font): void
    {
        $width = $canvas->width - self::FIELD_MARGIN;
        $canvas->fillRect(self::FIELD_LEFT, 7, $width, 28, $this->isFocused ? self::FIELD_BORDER_FOCUSED : self::FIELD_BORDER);
        $canvas->fillRect(self::FIELD_LEFT + 1, 8, $width - 2, 26, self::FIELD);
        $text = $this->visibleAddress($font, $width - 20);
        $textWidth = $font->width($text, self::FONT_SIZE);
        if ($this->isFocused && $this->isAllSelected) {
            $canvas->fillRect(self::FIELD_LEFT + 8, 11, $textWidth, 20, self::SELECTION);
        }
        $canvas->drawText(self::FIELD_LEFT + 8, 26, $text, $font, self::FONT_SIZE, self::ENABLED);
        if ($this->isFocused) {
            $canvas->fillRect(self::FIELD_LEFT + 9 + $textWidth, 12, 1, 18, self::ENABLED);
        }
    }

    private function visibleAddress(Font $font, float $width): string
    {
        $text = $this->address;
        while ($text !== '' && $font->width($text, self::FONT_SIZE) > $width) {
            $text = preg_replace($this->isFocused ? '/^.{1,4}/su' : '/.{1,4}$/su', '', $text) ?? '';
        }

        return $text;
    }
}
