<?php

declare(strict_types=1);

namespace Phpromium\Shell\Icons;

use Phpromium\Graphics\Canvas;
use Phpromium\Shell\Theme;
use Phpromium\Svg\Document;

enum Elephant: string
{
    case Head = 'head';
    case Body = 'body';
    case Mini = 'mini';
    case Tiny = 'tiny';

    private const OPEN_EYE = '/<path fill="([^"]*)" d="M([\d.]+) ([\d.]+)a9 9 0 0 1 18 0z"\/>/';
    private const CLOSED_EYE = '<path transform="translate($2 $3)" fill="none" stroke="$1" stroke-width="4.5" stroke-linecap="round" d="M3-10 15 2M15-10 3 2"/>';

    public function markup(Theme $theme, string $attributes): string
    {
        $drawing = (string) file_get_contents(dirname(__DIR__) . "/Artwork/$this->value-$theme->name.svg");

        return substr_replace(trim($drawing), "<svg $attributes", 0, strlen('<svg'));
    }

    public static function fainted(Theme $theme, string $attributes): string
    {
        return (string) preg_replace(self::OPEN_EYE, self::CLOSED_EYE, self::Body->markup($theme, $attributes));
    }

    public function draw(Canvas $canvas, int $x, int $y, int $size, Theme $theme): void
    {
        /** @var array<string,array{w:int,h:int,rows:list<string>,alpha:bool}> $images */
        static $images = [];
        $key = "elephant:$this->value:$size:$theme->name";
        $image = $images[$key] ??= Document::parse($this->markup($theme, "width=\"$size\" height=\"$size\""))->rasterize($size, $size);
        $canvas->drawImage($x, $y, $size, $size, $image, $key);
    }

    /** @return list<string> pixel rows on an opaque tile, for places whose background is unknown */
    public static function tile(int $size): array
    {
        $theme = Theme::dark();
        $canvas = new Canvas($size, $size);
        $canvas->fillRect(0, 0, $size, $size, $theme->ground);
        $inset = intdiv($size, 16);
        self::Head->draw($canvas, $inset, $inset, $size - 2 * $inset, $theme);

        return $canvas->rows;
    }
}
