<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

use RuntimeException;

final class LosslessDecoder
{
    private const SIGNATURE = 0x2f;
    private const MAX_PIXELS = 12_000_000;
    private const PREDICTOR = 0;
    private const CROSS_COLOR = 1;
    private const SUBTRACT_GREEN = 2;

    /** @return array{width:int,height:int,hasAlpha:bool,pixels:list<int>} */
    public static function decode(string $data): array
    {
        $reader = new BitReader($data);
        if ($reader->read(8) !== self::SIGNATURE) {
            throw new RuntimeException('Corrupt WebP');
        }
        $width = $reader->read(14) + 1;
        $height = $reader->read(14) + 1;
        $hasAlpha = $reader->read(1) === 1;
        if ($reader->read(3) !== 0) {
            throw new RuntimeException('Unsupported WebP');
        }

        return ['width' => $width, 'height' => $height, 'hasAlpha' => $hasAlpha, 'pixels' => self::decodePixels($reader, $width, $height)];
    }

    /** @return list<int> */
    public static function decodeHeaderless(string $data, int $width, int $height): array
    {
        return self::decodePixels(new BitReader($data), $width, $height);
    }

    /** @return list<int> */
    private static function decodePixels(BitReader $reader, int $width, int $height): array
    {
        if ($width * $height > self::MAX_PIXELS) {
            throw new RuntimeException('Unsupported WebP');
        }
        $transforms = [];
        while ($reader->read(1) === 1) {
            $type = $reader->read(2);
            if (isset($transforms[$type])) {
                throw new RuntimeException('Corrupt WebP');
            }
            [$transforms[$type], $width] = self::readTransform($reader, $type, $width, $height);
        }
        $pixels = (new EntropyImage($reader))->decode($width, $height, true);
        foreach (array_reverse($transforms) as $transform) {
            $pixels = $transform->invert($pixels);
        }

        return $pixels;
    }

    /** @return array{Transform,int} */
    private static function readTransform(BitReader $reader, int $type, int $width, int $height): array
    {
        if ($type === self::SUBTRACT_GREEN) {
            return [new SubtractGreenTransform(), $width];
        }
        if ($type === self::PREDICTOR || $type === self::CROSS_COLOR) {
            $bits = $reader->read(3) + 2;
            $blocks = (new EntropyImage($reader))->decode(EntropyImage::blockCount($width, $bits), EntropyImage::blockCount($height, $bits), false);

            return [$type === self::PREDICTOR ? new PredictorTransform($blocks, $bits, $width) : new CrossColorTransform($blocks, $bits, $width), $width];
        }
        $colorCount = $reader->read(8) + 1;
        $colors = ColorIndexingTransform::accumulate((new EntropyImage($reader))->decode($colorCount, 1, false));
        $packingBits = ColorIndexingTransform::packingBits($colorCount);

        return [new ColorIndexingTransform($colors, $packingBits, $width), EntropyImage::blockCount($width, $packingBits)];
    }
}
