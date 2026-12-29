<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Phpromium\Graphics\Gif\GifDecoder;
use Phpromium\Graphics\Jpeg\JpegDecoder;
use Phpromium\Graphics\WebP\WebPDecoder;
use Phpromium\Svg\Document;
use RuntimeException;

final class ImageDecoder
{
    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth?:int,naturalHeight?:int} */
    public static function decode(string $data, int $targetWidth = 0, int $targetHeight = 0): array
    {
        return match (true) {
            str_starts_with($data, JpegDecoder::SIGNATURE) => JpegDecoder::decode($data, $targetWidth, $targetHeight),
            str_starts_with($data, Png::SIGNATURE) => Png::decode($data),
            WebPDecoder::matches($data) => WebPDecoder::decode($data),
            str_starts_with($data, GifDecoder::SIGNATURE) => GifDecoder::decode($data),
            Document::matches($data) => Document::parse($data)->rasterize($targetWidth, $targetHeight),
            default => throw new RuntimeException('Unsupported image format'),
        };
    }
}
