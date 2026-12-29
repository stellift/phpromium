<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use RuntimeException;

final class PngHeader
{
    private const MAX_PIXELS = 8_000_000;
    private const BIT_DEPTHS = [1, 2, 4, 8];

    public readonly int $bytesPerPixel;
    public readonly int $stride;

    private function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly int $bitDepth,
        public readonly PngColorType $colorType,
    ) {
        $bitsPerPixel = $colorType->channels() * $bitDepth;
        $this->bytesPerPixel = max(1, $bitsPerPixel >> 3);
        $this->stride = ($width * $bitsPerPixel + 7) >> 3;
    }

    public static function parse(string $chunk): self
    {
        $fields = $chunk === '' ? false : unpack('Nwidth/Nheight/CbitDepth/CcolorType/Ccompression/Cfilter/Cinterlace', $chunk);
        if (
            $fields === false
            || $fields['interlace'] !== 0
            || !in_array($fields['bitDepth'], self::BIT_DEPTHS, true)
            || $fields['width'] * $fields['height'] > self::MAX_PIXELS
        ) {
            throw new RuntimeException('Unsupported PNG');
        }
        $colorType = PngColorType::tryFrom($fields['colorType']) ?? throw new RuntimeException('Invalid PNG');
        if ($fields['bitDepth'] < 8 && $colorType->channels() > 1) {
            throw new RuntimeException('Invalid PNG');
        }

        return new self($fields['width'], $fields['height'], $fields['bitDepth'], $colorType);
    }
}
