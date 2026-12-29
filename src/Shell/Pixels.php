<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;

final class Pixels
{
    private const BYTES = 4;

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    public static function slice(array $rows, PixelBounds $area): array
    {
        $rows = array_slice($rows, $area->top, $area->bottom - $area->top);
        $offset = $area->left * self::BYTES;
        $length = ($area->right - $area->left) * self::BYTES;
        if ($offset === 0 && $length === strlen($rows[0] ?? '')) {
            return $rows;
        }
        foreach ($rows as $index => $row) {
            $rows[$index] = substr($row, $offset, $length);
        }

        return $rows;
    }

    /** @param list<string> $rows */
    public static function draw(Canvas $canvas, array $rows, int $left, int $top): void
    {
        $width = intdiv(strlen($rows[0] ?? ''), self::BYTES);
        $area = $canvas->clip->intersect(new PixelBounds($left, $top, $left + $width, $top + count($rows)));
        if ($area->isEmpty()) {
            return;
        }
        $skipped = ($area->left - $left) * self::BYTES;
        $length = ($area->right - $area->left) * self::BYTES;
        $offset = $area->left * self::BYTES;
        for ($y = $area->top; $y < $area->bottom; $y++) {
            $canvas->rows[$y] = substr_replace($canvas->rows[$y], substr($rows[$y - $top], $skipped, $length), $offset, $length);
        }
    }

    /**
     * @param non-empty-list<string> $rows
     * @return list<string>
     */
    public static function fit(array $rows, int $width, int $height): array
    {
        $rows = self::fitWidth(array_slice($rows, 0, $height), $width);

        return count($rows) === $height ? $rows : array_pad($rows, $height, str_repeat(substr(end($rows), -self::BYTES), $width));
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    public static function fitWidth(array $rows, int $width): array
    {
        $length = $width * self::BYTES;
        $current = strlen($rows[0] ?? '');
        if ($current === $length) {
            return $rows;
        }
        foreach ($rows as $index => $row) {
            $rows[$index] = $current > $length ? substr($row, 0, $length) : $row . str_repeat(substr($row, -self::BYTES), $width - intdiv($current, self::BYTES));
        }

        return $rows;
    }
}
