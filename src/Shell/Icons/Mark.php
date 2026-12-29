<?php

declare(strict_types=1);

namespace Phpromium\Shell\Icons;

use Phpromium\Graphics\Canvas;
use Phpromium\Shell\Start\Swatch;
use Phpromium\Shell\Theme;
use Phpromium\Svg\Document;

enum Mark: string
{
    case Body = 'M82 800V470A248 248 0 0 1 330 222H356A340 340 0 0 0 696 562V800H542A152 152 0 0 0 238 800z';
    case Band = 'M356 222H444A252 252 0 0 0 696 474V562A340 340 0 0 1 356 222z';
    case Head = 'M444 75H700A260 260 0 0 1 960 335V564Q858 552 785 474H696A252 252 0 0 1 444 222zM798 566Q876 602 960 596V800H866z';

    private const VIEW_BOX = '82 75 878 725';
    private const SQUARE_VIEW_BOX = '31 -52 980 980';
    private const TINY_SIZE = 16;
    private const TINY_VIEW_BOX = '0 0 16 16';
    private const TINY_BODY = 'M0 14V8l3-3h2v2l3 3h3v4H8v-2L7 11H4l-1 1v2zM7 2h6l3 3v5h-3L12 9H9L7 7zM13 11h3v3h-2z';
    private const TINY_BAND = 'M5 5h2v2l2 2h2v2H8L5 8z';

    public static function markup(Swatch $body, Swatch $band, string $attributes): string
    {
        $markup = "<svg $attributes viewBox=\"" . self::VIEW_BOX . '">';
        foreach (self::cases() as $piece) {
            $markup .= $piece->path($body, $band);
        }

        return "$markup</svg>";
    }

    public function alone(Swatch $body, Swatch $band, string $attributes): string
    {
        return "<svg $attributes viewBox=\"" . self::VIEW_BOX . "\">{$this->path($body, $band)}</svg>";
    }

    private function path(Swatch $body, Swatch $band): string
    {
        $color = $this === self::Band ? $band->color() : $body->color();

        return "<path fill=\"$color\" d=\"$this->value\"/>";
    }

    public static function draw(Canvas $canvas, int $x, int $y, int $size, Theme $theme): void
    {
        [$body, $band] = $theme->isDark ? [Swatch::Snow, Swatch::Cobalt] : [Swatch::Night, Swatch::Crimson];
        self::drawColored($canvas, $x, $y, $size, $body, $band);
    }

    private static function drawColored(Canvas $canvas, int $x, int $y, int $size, Swatch $body, Swatch $band): void
    {
        /** @var array<string,array{w:int,h:int,rows:list<string>,alpha:bool}> $images */
        static $images = [];
        $key = "mark:$size:$body->value:$band->value";
        $image = $images[$key] ??= Document::parse(self::square($size, $body, $band))->rasterize($size, $size);
        $canvas->drawImage($x, $y, $size, $size, $image, $key);
    }

    private static function square(int $size, Swatch $body, Swatch $band): string
    {
        $isTiny = $size <= self::TINY_SIZE;
        $shapes = $isTiny
            ? "<path fill=\"{$body->color()}\" d=\"" . self::TINY_BODY . "\"/><path fill=\"{$band->color()}\" d=\"" . self::TINY_BAND . '"/>'
            : implode('', array_map(static fn(self $piece) => $piece->path($body, $band), self::cases()));

        return "<svg width=\"$size\" height=\"$size\" viewBox=\"" . ($isTiny ? self::TINY_VIEW_BOX : self::SQUARE_VIEW_BOX) . "\">$shapes</svg>";
    }

    /** @return list<string> pixel rows on an opaque tile, for places whose background is unknown */
    public static function tile(int $size): array
    {
        $canvas = new Canvas($size, $size);
        $canvas->fillRect(0, 0, $size, $size, Swatch::Cobalt->channels());
        $inset = intdiv($size, 16);
        self::drawColored($canvas, $inset, $inset, $size - 2 * $inset, Swatch::Snow, Swatch::Ice);

        return $canvas->rows;
    }
}
