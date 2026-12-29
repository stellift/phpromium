<?php

declare(strict_types=1);

namespace Phpromium\Browser;

final class UndecodableImage
{
    private const SIZE_PROPERTY = 'ispe';
    private const HEADER_LENGTH = 4096;

    /** @return ?array{int,int} the size that an AVIF or HEIF file declares */
    public static function size(string $body): ?array
    {
        if (substr($body, 4, 4) !== 'ftyp') {
            return null;
        }
        $header = substr($body, 0, self::HEADER_LENGTH);
        $largest = null;
        for ($offset = 0; ($offset = strpos($header, self::SIZE_PROPERTY, $offset)) !== false && strlen($header) >= $offset + 16; $offset += 16) {
            ['w' => $width, 'h' => $height] = unpack('Nw/Nh', $header, $offset + 8);
            if ($width > 0 && $height > 0 && ($largest === null || $width * $height > $largest[0] * $largest[1])) {
                $largest = [$width, $height];
            }
        }

        return $largest;
    }
}
