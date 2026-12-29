<?php

declare(strict_types=1);

namespace Phpromium\Shell\Icons;

use Phpromium\Graphics\Canvas;
use Phpromium\Shell\Theme;
use Phpromium\Svg\Document;

final class IconPainter
{
    private const VIEW_SIZE = 16;

    /** @var array<string,array{w:int,h:int,rows:list<string>,alpha:bool}> */
    private static array $images = [];

    /** @param array{int,int,int,float} $color */
    public static function draw(Canvas $canvas, Icon $icon, int $x, int $y, array $color, int $size = self::VIEW_SIZE): void
    {
        $opacity = round($color[3], 1);
        if ($opacity <= 0) {
            return;
        }
        $key = "shell:$icon->name:$size:" . Theme::hex($color) . ":$opacity";
        $image = self::$images[$key] ??= self::render($icon, Theme::hex($color), $opacity, $size);
        $canvas->drawImage($x, $y, $size, $size, $image, $key);
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} */
    private static function render(Icon $icon, string $color, float $opacity, int $size): array
    {
        $view = self::VIEW_SIZE;

        return Document::parse("<svg width=\"$size\" height=\"$size\" viewBox=\"0 0 $view $view\" fill=\"none\" stroke=\"$color\" stroke-width=\"1.5\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><g opacity=\"$opacity\">$icon->value</g></svg>")->rasterize($size, $size);
    }
}
