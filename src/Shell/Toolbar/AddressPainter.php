<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Icons\Icon;
use Phpromium\Shell\Icons\IconPainter;
use Phpromium\Shell\Palette\FieldPainter;
use Phpromium\Shell\Palette\Palette;
use Phpromium\Shell\Sidebar\TabRow;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Text;
use Phpromium\Shell\Theme;
use Phpromium\Shell\Typeface;

final class AddressPainter
{
    public const PLACEHOLDER = 'Search or enter address';
    private const RADIUS = 10.0;
    public const ICON_LEFT = 11;
    public const TEXT_LEFT = 36;
    private const TEXT_RIGHT = 12;
    private const TEXT_SIZE = 14;
    private const BORDER = 2;

    private readonly FieldPainter $field;

    public function __construct()
    {
        $this->field = new FieldPainter(self::TEXT_SIZE);
    }

    public function paint(Canvas $canvas, PixelBounds $area, Palette $address, string $url, Theme $theme, float $hover): void
    {
        $url = Address::wanted($url);
        if ($address->isOpen) {
            TabRow::round($canvas, $area, $theme->isDark ? Theme::IRIS : Theme::BLUE, self::RADIUS);
            TabRow::round($canvas, $area->grownBy(-self::BORDER), $theme->paper, self::RADIUS - self::BORDER);
        } else {
            TabRow::round($canvas, $area, $theme->field, self::RADIUS);
            TabRow::round($canvas, $area, Theme::faded($theme->hover, $hover), self::RADIUS);
        }
        $isTyped = $address->isOpen && $address->isTyped;
        IconPainter::draw($canvas, $isTyped ? Icon::Search : self::icon($url), $area->left + self::ICON_LEFT, $area->top + 7, $theme->muted);
        if ($address->isOpen) {
            $this->field->paint($canvas, self::textArea($area), $address->field, $theme, self::PLACEHOLDER);
        } else {
            self::paintAddress($canvas, self::textArea($area), $url, $theme);
        }
    }

    private static function textArea(PixelBounds $area): PixelBounds
    {
        return new PixelBounds($area->left + self::TEXT_LEFT, $area->top, $area->right - self::TEXT_RIGHT, $area->bottom);
    }

    private static function icon(string $url): Icon
    {
        return match (true) {
            str_starts_with($url, 'https:') => Icon::Lock,
            str_starts_with($url, 'http:') => Icon::Globe,
            str_starts_with($url, 'file:') => Icon::File,
            default => Icon::Search,
        };
    }

    private static function paintAddress(Canvas $canvas, PixelBounds $area, string $url, Theme $theme): void
    {
        $width = $area->right - $area->left;
        if (Address::editable($url) === '') {
            Text::draw($canvas, $area->left, $area, self::PLACEHOLDER, $theme->muted, $width, self::TEXT_SIZE);
            return;
        }
        [$host, $rest] = Address::parts($url);
        $end = Text::draw($canvas, $area->left, $area, $host, $theme->ink, $width, self::TEXT_SIZE, Typeface::text(Typeface::MEDIUM));
        Text::draw($canvas, (int) round($end), $area, $rest, $theme->muted, max(0, $area->right - $end), self::TEXT_SIZE);
    }

    public function caretAt(Palette $address, PixelBounds $area, int $x): int
    {
        return $this->field->caretAt($address->field, $x - self::textArea($area)->left);
    }
}
