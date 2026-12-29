<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class ImageResampler
{
    private const WEIGHT_BITS = 7;
    private const WEIGHT_SUM = 1 << self::WEIGHT_BITS;
    private const ROUNDING = 0x0040004000400040;
    private const CHANNELS = 0x00ff00ff00ff00ff;
    private const MAX_SUPPORT = 4.0;

    /**
     * @param array{w:int,h:int,rows:list<string>,alpha:bool} $image
     * @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int}
     */
    public static function resize(array $image, int $width, int $height): array
    {
        $columns = self::weights($image['w'], $width);
        $lines = [];
        $rows = [];
        foreach (self::weights($image['h'], $height) as $weights) {
            foreach ($lines as $source => $_) {
                if ($source < $weights[0][0]) {
                    unset($lines[$source]);
                }
            }
            foreach ($weights as [$source]) {
                $lines[$source] ??= self::resizeLine($image['rows'][$source], $columns, $image['alpha']);
            }
            $rows[] = self::blendLines($lines, $weights, $width, $image['alpha']);
        }

        return DecodedImage::create($rows, $image['alpha'], $image['naturalWidth'] ?? $image['w'], $image['naturalHeight'] ?? $image['h']);
    }

    /** @return list<non-empty-list<array{int,int}>> */
    private static function weights(int $sourceSize, int $size): array
    {
        $ratio = $sourceSize / $size;
        $support = max(1.0, min(self::MAX_SUPPORT, $ratio));
        $table = [];
        for ($index = 0; $index < $size; $index++) {
            $center = ($index + 0.5) * $ratio - 0.5;
            $shares = [];
            for ($source = (int) ceil($center - $support), $last = (int) floor($center + $support); $source <= $last; $source++) {
                $share = $support - abs($source - $center);
                $clamped = max(0, min($sourceSize - 1, $source));
                $shares[$clamped] = ($shares[$clamped] ?? 0) + $share;
            }
            $table[] = self::quantize($shares);
        }

        return $table;
    }

    /**
     * @param non-empty-array<int,float> $shares
     * @return non-empty-list<array{int,int}>
     */
    private static function quantize(array $shares): array
    {
        $scale = self::WEIGHT_SUM / array_sum($shares);
        $weights = [];
        $assigned = 0;
        $accumulated = 0.0;
        foreach ($shares as $source => $share) {
            $accumulated += $share * $scale;
            $weight = (int) round($accumulated) - $assigned;
            $assigned += $weight;
            if ($weight > 0) {
                $weights[] = [$source, $weight];
            }
        }

        return $weights;
    }

    /**
     * @param list<non-empty-list<array{int,int}>> $columns
     * @return list<int>
     */
    private static function resizeLine(string $row, array $columns, bool $hasAlpha): array
    {
        $pixels = [];
        foreach (unpack('V*', $row) as $pixel) {
            if ($hasAlpha) {
                $pixel = self::premultiply($pixel);
            }
            $pixels[] = $pixel & 0xff | ($pixel & 0xff00) << 8 | ($pixel & 0xff0000) << 16 | ($pixel & 0xff000000) << 24;
        }
        $line = [];
        foreach ($columns as $weights) {
            $sum = self::ROUNDING;
            foreach ($weights as [$source, $weight]) {
                $sum += $pixels[$source] * $weight;
            }
            $line[] = $sum >> self::WEIGHT_BITS & self::CHANNELS;
        }

        return $line;
    }

    private static function premultiply(int $pixel): int
    {
        $alpha = $pixel >> 24;
        if ($alpha === 255) {
            return $pixel;
        }

        return $pixel & 0xff000000
            | intdiv(($pixel >> 16 & 0xff) * $alpha, 255) << 16
            | intdiv(($pixel >> 8 & 0xff) * $alpha, 255) << 8
            | intdiv(($pixel & 0xff) * $alpha, 255);
    }

    /**
     * @param array<int,list<int>> $lines
     * @param non-empty-list<array{int,int}> $weights
     */
    private static function blendLines(array $lines, array $weights, int $width, bool $hasAlpha): string
    {
        $sums = array_fill(0, $width, self::ROUNDING);
        foreach ($weights as [$source, $weight]) {
            foreach ($lines[$source] as $x => $pixel) {
                $sums[$x] += $pixel * $weight;
            }
        }
        foreach ($sums as $x => $sum) {
            $pixel = $sum >> self::WEIGHT_BITS;
            $pixel = $pixel & 0xff | $pixel >> 8 & 0xff00 | $pixel >> 16 & 0xff0000 | $pixel >> 24 & 0xff000000;
            $sums[$x] = $hasAlpha ? self::unpremultiply($pixel) : $pixel;
        }

        return pack('V*', ...$sums);
    }

    private static function unpremultiply(int $pixel): int
    {
        $alpha = $pixel >> 24;
        if ($alpha === 0 || $alpha === 255) {
            return $pixel;
        }

        return $pixel & 0xff000000
            | min(255, intdiv(($pixel >> 16 & 0xff) * 255, $alpha)) << 16
            | min(255, intdiv(($pixel >> 8 & 0xff) * 255, $alpha)) << 8
            | min(255, intdiv(($pixel & 0xff) * 255, $alpha));
    }
}
