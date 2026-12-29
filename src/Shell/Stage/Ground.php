<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Graphics\RoundedRectangle;
use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Pixels;
use Phpromium\Shell\ShellLayout;
use Phpromium\Shell\Theme;

final class Ground
{
    private const SHADOW_REACH = 11;
    private const SHADOW_DROP = 3;
    private const SHADOW_STRENGTH = 0.42;

    private ?Canvas $canvas = null;
    /** @var list<string> */
    private array $base = [];
    private string $baseKey = '';
    private string $key = '';

    /** @return list<string> */
    public function rows(ShellLayout $layout, Theme $theme, int $quietHeight = 0): array
    {
        $baseKey = "$theme->name:$layout->width:$layout->height:$quietHeight";
        $key = "$baseKey:$layout->sidebarWidth";
        if ($key === $this->key) {
            return $this->canvas->rows;
        }
        if ($baseKey !== $this->baseKey) {
            $this->base = Haze::rows($layout->width, $layout->height, $theme, $quietHeight);
            $this->canvas = new Canvas($layout->width, $layout->height);
            $this->baseKey = $baseKey;
        }
        $this->key = $key;
        $this->canvas->rows = $this->base;
        $card = $layout->page;
        $band = self::SHADOW_REACH + ShellLayout::CARD_RADIUS;
        $firstSide = min($card->top + $band, $card->bottom);
        $lastSide = max($firstSide, $card->bottom - $band);
        $this->paintSides($card, $firstSide, $lastSide, $theme);
        $this->paintEnds($card, [[0, $firstSide], [$lastSide, $layout->height]], $theme);

        return $this->canvas->rows;
    }

    private function paintSides(PixelBounds $card, int $first, int $last, Theme $theme): void
    {
        $width = $this->canvas->width;
        $left = max(0, $card->left - self::SHADOW_REACH);
        $right = min($width, $card->right + self::SHADOW_REACH);
        $leftWidth = $card->left - 1 - $left;
        $rightWidth = $right - $card->right - 1;
        $inside = Theme::pixels($theme->line, $card->right - $card->left + 2);
        $shadow = Theme::pixels($theme->shadow, max($leftWidth, $rightWidth));
        $masks = [];
        for ($y = $first; $y < $last; $y++) {
            [$leftMask, $rightMask] = $masks[$y & 7] ??= [self::maskRow(0, $y, $leftWidth, $card, $left), self::maskRow(0, $y, $rightWidth, $card, $card->right + 1)];
            $row = $this->canvas->rows[$y];
            $this->canvas->rows[$y] = substr($row, 0, $left * 4)
                . Bayer::mix(substr($row, $left * 4, $leftWidth * 4), $shadow, $leftMask)
                . $inside
                . Bayer::mix(substr($row, ($card->right + 1) * 4, $rightWidth * 4), $shadow, $rightMask)
                . substr($row, $right * 4);
        }
    }

    /** @param list<array{int,int}> $bands */
    private function paintEnds(PixelBounds $card, array $bands, Theme $theme): void
    {
        $left = max(0, $card->left - self::SHADOW_REACH);
        $width = min($this->canvas->width, $card->right + self::SHADOW_REACH) - $left;
        $shadow = Theme::pixels($theme->shadow, $width);
        $radius = (float) ShellLayout::CARD_RADIUS + 1;
        $ring = RoundedRectangle::withCircularCorners($card->left - 1, $card->top - 1, $card->right + 1, $card->bottom + 1, [$radius, $radius, $radius, $radius]);
        foreach ($bands as [$start, $end]) {
            for ($y = $start; $y < $end; $y++) {
                $above = $card->top + self::SHADOW_DROP + ShellLayout::CARD_RADIUS - $y;
                $below = $y - ($card->bottom + self::SHADOW_DROP - ShellLayout::CARD_RADIUS);
                $row = $this->canvas->rows[$y];
                $mixed = Bayer::mix(substr($row, $left * 4, $width * 4), $shadow, self::maskRow(max(0, $above, $below), $y, $width, $card, $left));
                $this->canvas->rows[$y] = substr_replace($row, $mixed, $left * 4, $width * 4);
            }
            $this->canvas->clip = new PixelBounds(0, $start, $this->canvas->width, $end);
            $this->canvas->fillRounded($ring, $theme->line);
        }
        $this->canvas->resetState();
    }

    private static function maskRow(int $depth, int $y, int $width, PixelBounds $card, int $left): string
    {
        $radius = ShellLayout::CARD_RADIUS;
        $mask = Bayer::mask(self::levelAt(0, $depth), $y, $width + $left % Bayer::SIZE);
        $mask = substr($mask, $left % Bayer::SIZE * 4, $width * 4);
        $thresholds = Bayer::thresholds()[$y % Bayer::SIZE];
        foreach ([[$left, $card->left + $radius], [$card->right - $radius, $left + $width]] as [$from, $to]) {
            for ($x = max($left, $from); $x < min($to, $left + $width); $x++) {
                $sideways = max(0, $card->left + $radius - $x, $x - ($card->right - $radius));
                $isShaded = $thresholds[$x % Bayer::SIZE] < self::levelAt($sideways, $depth);
                $mask = substr_replace($mask, $isShaded ? "\xff\xff\xff\xff" : "\0\0\0\0", ($x - $left) * 4, 4);
            }
        }

        return $mask;
    }

    private static function levelAt(int $sideways, int $depth): int
    {
        $distance = hypot($sideways, $depth) - ShellLayout::CARD_RADIUS;
        $share = 1 - max(0.0, $distance) / self::SHADOW_REACH;

        return $share <= 0 ? 0 : Bayer::level(self::SHADOW_STRENGTH * $share * $share);
    }

    /** @param list<string> $rows */
    public static function restore(Canvas $canvas, array $rows, PixelBounds $area): void
    {
        $canvas->clip = $area;
        Pixels::draw($canvas, $rows, 0, 0);
    }
}
