<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class ImageScaler
{
    /**
     * @param array{w:int,h:int,rows:list<string>,alpha:bool} $image
     * @return list<string>
     */
    public static function scale(array $image, int $width, int $height, string $backdrop): array
    {
        $rows = [];
        for ($y = 0; $y < $height; $y++) {
            $rows[] = self::scaleRow($image['rows'][intdiv($y * $image['h'], $height)], $image['w'], $width, $backdrop);
        }

        return $rows;
    }

    private static function scaleRow(string $source, int $sourceWidth, int $width, string $backdrop): string
    {
        $backBlue = ord($backdrop[0]);
        $backGreen = ord($backdrop[1]);
        $backRed = ord($backdrop[2]);
        $row = '';
        for ($x = 0; $x < $width; $x++) {
            $offset = intdiv($x * $sourceWidth, $width) * 4;
            $alpha = ord($source[$offset + 3]);
            if ($alpha === 255) {
                $row .= $source[$offset + 2] . $source[$offset + 1] . $source[$offset] . "\0";
                continue;
            }
            $row .= chr($backBlue + intdiv((ord($source[$offset + 2]) - $backBlue) * $alpha, 255))
                . chr($backGreen + intdiv((ord($source[$offset + 1]) - $backGreen) * $alpha, 255))
                . chr($backRed + intdiv((ord($source[$offset]) - $backRed) * $alpha, 255))
                . "\0";
        }

        return $row;
    }
}
