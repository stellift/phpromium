<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Graphics\RoundedRectangle;
use Phpromium\Shell\Corners;
use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Icons\Elephant;
use Phpromium\Shell\Icons\Icon;
use Phpromium\Shell\Icons\IconPainter;
use Phpromium\Shell\Pixels;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Tabs\Tab;
use Phpromium\Shell\Text;
use Phpromium\Shell\Theme;
use Phpromium\Shell\Typeface;

final class TabRow
{
    public const RADIUS = 9.0;
    private const ICON_SIZE = 16;
    private const LETTER_BASELINE = 12;
    private const CELL = 2;
    private const RAMP_START = 0.55;
    private const MIN_RAMP = 24;

    /** @var array<string,list<string>> */
    private static array $pills = [];

    /** @param list<string> $ground */
    public static function paintSelection(Canvas $canvas, PixelBounds $area, array $ground, Theme $theme, float $quietWidth): void
    {
        $width = $area->right - $area->left;
        $height = $area->bottom - $area->top;
        $key = "$theme->name:$width:$height:" . (int) $quietWidth;
        if (count(self::$pills) > 8) {
            self::$pills = [];
        }
        $pill = self::$pills[$key] ??= self::pill($width, $height, $theme, (int) $quietWidth);
        if ($area->top >= 0 && isset($ground[$area->bottom])) {
            $pill = Corners::round($pill, $ground, $area->left, $area->top, (int) self::RADIUS);
        }
        Pixels::draw($canvas, $pill, $area->left, $area->top);
    }

    /** @return list<string> */
    private static function pill(int $width, int $height, Theme $theme, int $quietWidth): array
    {
        $paper = Theme::pixels($theme->paper, $width);
        $iris = Theme::pixels(Theme::IRIS, $width);
        $start = max($quietWidth, (int) ($width * self::RAMP_START));
        $levels = [];
        for ($x = 0; $x < $width; $x += self::CELL) {
            $rise = max(0.0, ($x - $start) / max(1, $width - $start));
            $levels[] = $width - $start < self::MIN_RAMP ? 0 : (int) ($theme->irisDensity * $rise ** 2);
        }
        $rows = [];
        for ($y = 0; $y < $height; $y++) {
            $rows[] = Bayer::mix($paper, $iris, Bayer::shapedMask($levels, $y, $width, self::CELL));
        }

        return $rows;
    }

    /** @param array{int,int,int,float} $color */
    public static function round(Canvas $canvas, PixelBounds $area, array $color, float $radius = self::RADIUS): void
    {
        $canvas->fillRounded(RoundedRectangle::withCircularCorners($area->left, $area->top, $area->right, $area->bottom, [$radius, $radius, $radius, $radius]), $color);
    }

    public static function iconLeft(PixelBounds $area, bool $isRail): int
    {
        return $isRail ? intdiv($area->left + $area->right - self::ICON_SIZE, 2) : $area->left + 10;
    }

    public static function paintIcon(Canvas $canvas, Tab $tab, int $x, int $y, Theme $theme): void
    {
        if ($tab->favicon !== null) {
            $canvas->drawImage($x, $y, self::ICON_SIZE, self::ICON_SIZE, $tab->favicon, $tab->favicon['key']);
            return;
        }
        $host = Address::host($tab->url);
        if ($host === '') {
            str_starts_with($tab->url, 'about:') ? Elephant::Tiny->draw($canvas, $x, $y, self::ICON_SIZE, $theme) : IconPainter::draw($canvas, Icon::File, $x, $y, $theme->muted);
            return;
        }
        $area = new PixelBounds($x, $y, $x + self::ICON_SIZE, $y + self::ICON_SIZE);
        self::round($canvas, $area, $theme->accent, 5.0);
        $letter = strtoupper(substr($host, 0, 1));
        $font = Typeface::text(Typeface::STRONG);
        $width = $font->width($letter, Text::SMALL);
        $canvas->drawText($x + (self::ICON_SIZE - $width) / 2, $y + self::LETTER_BASELINE, $letter, $font, Text::SMALL, $theme->isDark ? $theme->ground : $theme->paper);
    }
}
