<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class Png
{
    public const SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} */
    public static function decode(string $data): array
    {
        return PngDecoder::decode($data);
    }

    /** @param list<string> $rows */
    public static function encode(int $width, array $rows): string
    {
        return PngEncoder::encode($width, $rows);
    }
}
