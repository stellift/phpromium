<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class DecodedImage
{
    /**
     * @param list<string> $rows
     * @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int}
     */
    public static function create(array $rows, bool $hasAlpha, ?int $naturalWidth = null, ?int $naturalHeight = null): array
    {
        $width = strlen($rows[0] ?? '') >> 2;
        $height = count($rows);

        return [
            'w' => $width,
            'h' => $height,
            'rows' => $rows,
            'alpha' => $hasAlpha,
            'naturalWidth' => $naturalWidth ?? $width,
            'naturalHeight' => $naturalHeight ?? $height,
        ];
    }
}
