<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

use Phpromium\Graphics\SampleRow;
use Phpromium\Graphics\YuvConverter;

final class ColorConverter
{
    private const OPAQUE = 0xff000000;
    public function __construct(private readonly ColorModel $model) {}

    /** @param list<SampleRow> $rows */
    public function convert(array $rows, int $width): string
    {
        return match ($this->model) {
            ColorModel::Grayscale => self::convertGrayscale($rows[0], $width),
            ColorModel::YCbCr => YuvConverter::fullRange()->convert($rows[0], $rows[1], $rows[2], $width),
            ColorModel::Rgb => self::convertRgb($rows, $width),
            ColorModel::Cmyk => self::convertCmyk($rows, $width),
            ColorModel::Ycck => self::applyBlack(YuvConverter::fullRange()->convert($rows[0], $rows[1], $rows[2], $width), $rows[3], $width),
        };
    }

    private static function convertGrayscale(SampleRow $row, int $width): string
    {
        $pixels = [];
        for ($x = 0; $x < $width; $x++) {
            $pixels[] = $row->samples[$row->offset + $x] * 0x010101 | self::OPAQUE;
        }

        return pack('V*', ...$pixels);
    }

    /** @param list<SampleRow> $rows */
    private static function convertRgb(array $rows, int $width): string
    {
        $pixels = [];
        for ($x = 0; $x < $width; $x++) {
            $pixels[] = $rows[0]->at($x) | $rows[1]->at($x) << 8 | $rows[2]->at($x) << 16 | self::OPAQUE;
        }

        return pack('V*', ...$pixels);
    }

    /** @param list<SampleRow> $rows */
    private static function convertCmyk(array $rows, int $width): string
    {
        $pixels = [];
        for ($x = 0; $x < $width; $x++) {
            $black = $rows[3]->at($x);
            $pixels[] = intdiv($rows[0]->at($x) * $black, 255)
                | intdiv($rows[1]->at($x) * $black, 255) << 8
                | intdiv($rows[2]->at($x) * $black, 255) << 16
                | self::OPAQUE;
        }

        return pack('V*', ...$pixels);
    }

    private static function applyBlack(string $pixels, SampleRow $black, int $width): string
    {
        for ($x = 0; $x < $width; $x++) {
            $level = $black->at($x);
            for ($channel = 4 * $x, $end = $channel + 3; $channel < $end; $channel++) {
                $pixels[$channel] = chr(intdiv((255 - ord($pixels[$channel])) * $level, 255));
            }
        }

        return $pixels;
    }
}
