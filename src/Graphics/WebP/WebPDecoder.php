<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP;

use Phpromium\Graphics\DecodedImage;
use Phpromium\Graphics\WebP\Lossless\LosslessDecoder;
use Phpromium\Graphics\WebP\Vp8\Vp8Decoder;
use RuntimeException;

final class WebPDecoder
{
    private const MAX_PIXELS = 12_000_000;
    private const HEADER_SIZE = 12;
    private const FRAME_HEADER_SIZE = 16;
    private const TRANSPARENT = "\0\0\0\0";

    public static function matches(string $data): bool
    {
        return str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP';
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int} */
    public static function decode(string $data): array
    {
        $chunks = self::readChunks(substr($data, self::HEADER_SIZE));
        if (!isset($chunks['ANMF'])) {
            [$rows, $hasAlpha] = self::decodeBitstream($chunks);

            return DecodedImage::create($rows, $hasAlpha);
        }
        if (strlen($chunks['VP8X'] ?? '') < 10 || strlen($chunks['ANMF']) < self::FRAME_HEADER_SIZE) {
            throw new RuntimeException('Corrupt WebP');
        }
        [$rows, $hasAlpha] = self::decodeBitstream(self::readChunks(substr($chunks['ANMF'], self::FRAME_HEADER_SIZE)));
        $width = self::readSize($chunks['VP8X'], 4) + 1;
        $height = self::readSize($chunks['VP8X'], 7) + 1;
        if ($width * $height > self::MAX_PIXELS) {
            throw new RuntimeException('Unsupported WebP');
        }
        $left = 2 * self::readSize($chunks['ANMF'], 0);
        $top = 2 * self::readSize($chunks['ANMF'], 3);
        $coversCanvas = strlen($rows[0]) >= 4 * $width && count($rows) >= $height;

        return DecodedImage::create($coversCanvas ? $rows : self::placeOnCanvas($rows, $left, $top, $width, $height), $hasAlpha || !$coversCanvas);
    }

    /** @return array<string,string> */
    private static function readChunks(string $data): array
    {
        $chunks = [];
        for ($offset = 0; $offset + 8 <= strlen($data); $offset += 8 + $size + ($size & 1)) {
            ['type' => $type, 'size' => $size] = unpack('a4type/Vsize', $data, $offset);
            $chunks[$type] ??= substr($data, $offset + 8, $size);
        }

        return $chunks;
    }

    private static function readSize(string $data, int $offset): int
    {
        return ord($data[$offset]) | ord($data[$offset + 1]) << 8 | ord($data[$offset + 2]) << 16;
    }

    /**
     * @param array<string,string> $chunks
     * @return array{list<string>,bool}
     */
    private static function decodeBitstream(array $chunks): array
    {
        if (isset($chunks['VP8 '])) {
            $rows = Vp8Decoder::decode($chunks['VP8 ']);
            if (!isset($chunks['ALPH'])) {
                return [$rows, false];
            }

            return [AlphaPlane::apply($rows, AlphaPlane::decode($chunks['ALPH'], strlen($rows[0]) >> 2, count($rows))), true];
        }
        if (!isset($chunks['VP8L'])) {
            throw new RuntimeException('Corrupt WebP');
        }
        $image = LosslessDecoder::decode($chunks['VP8L']);

        return [self::packRows($image['pixels'], $image['width'], $image['hasAlpha']), $image['hasAlpha']];
    }

    /**
     * @param list<int> $pixels
     * @return list<string>
     */
    private static function packRows(array $pixels, int $width, bool $hasAlpha): array
    {
        $opacity = $hasAlpha ? 0 : 0xff;
        $rows = [];
        foreach (array_chunk($pixels, $width) as $line) {
            foreach ($line as $index => $pixel) {
                $line[$index] = ($pixel & 0xffffff) << 8 | $pixel >> 24 | $opacity;
            }
            $rows[] = pack('N*', ...$line);
        }

        return $rows;
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private static function placeOnCanvas(array $rows, int $left, int $top, int $width, int $height): array
    {
        $canvas = [];
        $before = str_repeat(self::TRANSPARENT, $left);
        for ($y = 0; $y < $height; $y++) {
            $row = isset($rows[$y - $top]) ? $before . $rows[$y - $top] : '';
            $canvas[] = substr(str_pad($row, 4 * $width, self::TRANSPARENT), 0, 4 * $width);
        }

        return $canvas;
    }
}
