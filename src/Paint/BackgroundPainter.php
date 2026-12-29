<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;
use Phpromium\Graphics\AlphaSource;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelSource;
use Phpromium\Graphics\PixelSourceCache;
use Phpromium\Graphics\RoundedRectangle;
use Phpromium\Graphics\ScaledImage;
use Phpromium\Graphics\TiledSource;
use Phpromium\Layout\NaturalSize;
use Phpromium\Paint\Style\BackgroundLayer;
use Phpromium\Svg\Document;
use Phpromium\Svg\SchemeStyles;

final class BackgroundPainter
{
    private const MAX_TILE_SIZE = 8000;

    /** @param array<string,array> $images */
    public function __construct(private readonly Canvas $canvas, private readonly array $images, private readonly string $imageNamespace, private readonly bool $isMask = false) {}

    /**
     * @param RoundedRectangle $clip in device pixels
     * @param array{float,float,float,float} $area left, top, width and height before the canvas transform
     */
    public function paint(BackgroundLayer $layer, RoundedRectangle $clip, array $area, float $fontSize, string $colorScheme): void
    {
        [$left, $top, $areaWidth, $areaHeight] = $area;
        $image = $layer->url === null ? null : $this->images[$layer->url] ?? null;
        if ($areaWidth <= 0 || $areaHeight <= 0 || ($layer->url !== null && $image === null)) {
            return;
        }
        [$width, $height] = self::tileSize($layer->size, $areaWidth, $areaHeight, $image, $fontSize);
        [$width, $gapX] = self::fitRepeat($layer->repeatX, $width, $areaWidth);
        [$height, $gapY] = self::fitRepeat($layer->repeatY, $height, $areaHeight);
        [$offsetX, $offsetY] = $layer->position->resolve($areaWidth - $width, $areaHeight - $height, $fontSize);
        $offsetX = $gapX > 0 ? 0.0 : $offsetX;
        $offsetY = $gapY > 0 ? 0.0 : $offsetY;
        $scale = $this->canvas->transform->a;
        [$deviceLeft, $deviceTop] = $this->canvas->transform->apply($left + $offsetX, $top + $offsetY);
        $deviceLeft = (int) round($deviceLeft);
        $deviceTop = (int) round($deviceTop);
        $deviceWidth = min(self::MAX_TILE_SIZE, (int) round($width * $scale));
        $deviceHeight = min(self::MAX_TILE_SIZE, (int) round($height * $scale));
        if ($deviceWidth < 1 || $deviceHeight < 1) {
            return;
        }
        $tile = $this->createTile($layer, $image, $deviceWidth, $deviceHeight, $scale, $fontSize, $colorScheme);
        $tile = $this->isMask ? new AlphaSource($tile) : $tile;
        $periodX = $layer->repeatX === 'no-repeat' ? null : max(1, (int) round(($width + $gapX) * $scale));
        $periodY = $layer->repeatY === 'no-repeat' ? null : max(1, (int) round(($height + $gapY) * $scale));
        $this->canvas->clipped($clip, fn() => $this->drawTiles($tile, $deviceLeft, $deviceTop, $periodX, $periodY));
    }

    private function createTile(BackgroundLayer $layer, ?array $image, int $width, int $height, float $scale, float $fontSize, string $colorScheme): PixelSource
    {
        if ($image === null) {
            return PixelSourceCache::get("$layer->image:$width:$height:$scale:$fontSize", static fn() => $layer->gradient->createSource($width, $height, $scale, $fontSize));
        }
        $scheme = isset($image['svg']) ? SchemeStyles::adapt($image['svg'], $colorScheme) : '';

        return PixelSourceCache::get(md5($this->imageNamespace . $layer->url) . ":{$image['w']}:{$image['h']}:$width:$height:$scheme", static fn() => self::scaleImage($image, $width, $height));
    }

    private static function scaleImage(array $image, int $width, int $height): PixelSource
    {
        $pixels = isset($image['svg']) ? Document::rasterizeAt($image['svg'], $width, $height) : $image;

        return new ScaledImage($pixels, $width, $height);
    }

    private function drawTiles(PixelSource $tile, int $left, int $top, ?int $periodX, ?int $periodY): void
    {
        $clip = $this->canvas->clip;
        $isCovered = $left <= $clip->left && $top <= $clip->top && $left + $tile->width() >= $clip->right && $top + $tile->height() >= $clip->bottom;
        if ($isCovered || ($periodX === null && $periodY === null)) {
            $this->canvas->drawSource($left, $top, $tile);
            return;
        }
        $startX = $periodX === null ? $left : $clip->left;
        $startY = $periodY === null ? $top : $clip->top;
        $width = $periodX === null ? $tile->width() : $clip->right - $clip->left;
        $height = $periodY === null ? $tile->height() : $clip->bottom - $clip->top;
        $this->canvas->drawSource($startX, $startY, new TiledSource(
            $tile,
            $width,
            $height,
            $left - $startX,
            $top - $startY,
            $periodX ?? $width,
            $periodY ?? $height,
        ));
    }

    /**
     * @param ?array{w:int,h:int} $image
     * @return array{float,float}
     */
    private static function tileSize(string $size, float $areaWidth, float $areaHeight, ?array $image, float $fontSize): array
    {
        $naturalWidth = $image['naturalWidth'] ?? $image['w'] ?? $areaWidth;
        $naturalHeight = $image['naturalHeight'] ?? $image['h'] ?? $areaHeight;
        if (isset($image['svg']) && in_array($size, ['auto', 'auto auto'], true) && NaturalSize::ofSvg($image['svg'])->width === null) {
            $size = 'contain';
        }
        if ($size === 'cover' || $size === 'contain') {
            $ratios = [$areaWidth / $naturalWidth, $areaHeight / $naturalHeight];
            $ratio = $size === 'cover' ? max($ratios) : min($ratios);
            return [$naturalWidth * $ratio, $naturalHeight * $ratio];
        }
        $parts = Splitter::split($size, ' ');
        $width = Length::resolve($parts[0] ?? 'auto', $fontSize, $areaWidth);
        $height = Length::resolve($parts[1] ?? 'auto', $fontSize, $areaHeight);
        $isStretchable = $image === null;

        return match (true) {
            $width === null && $height === null => [$naturalWidth, $naturalHeight],
            $height === null => [$width, $isStretchable ? $areaHeight : $width * $naturalHeight / $naturalWidth],
            $width === null => [$isStretchable ? $areaWidth : $height * $naturalWidth / $naturalHeight, $height],
            default => [$width, $height],
        };
    }

    /** @return array{float,float} */
    private static function fitRepeat(string $repeat, float $size, float $available): array
    {
        if ($size <= 0 || ($repeat !== 'round' && $repeat !== 'space')) {
            return [$size, 0.0];
        }
        if ($repeat === 'round') {
            return [$available / max(1, round($available / $size)), 0.0];
        }
        $count = floor($available / $size);

        return [$size, $count > 1 ? ($available - $count * $size) / ($count - 1) : 0.0];
    }
}
