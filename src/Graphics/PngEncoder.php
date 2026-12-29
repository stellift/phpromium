<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class PngEncoder
{
    private const BIT_DEPTH = 8;
    private const NO_FILTER = "\0";

    /** @param list<string> $bgrxRows */
    public static function encode(int $width, array $bgrxRows): string
    {
        $header = pack('NNC5', $width, count($bgrxRows), self::BIT_DEPTH, PngColorType::Rgb->value, 0, 0, 0);
        $pixels = '';
        foreach ($bgrxRows as $row) {
            $pixels .= self::NO_FILTER . preg_replace('/(.)(.)(.)./s', '$3$2$1', $row);
        }

        return Png::SIGNATURE . self::chunk('IHDR', $header) . self::chunk('IDAT', gzcompress($pixels)) . self::chunk('IEND', '');
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
