<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

enum Orientation: int
{
    case Normal = 1;
    case MirroredHorizontally = 2;
    case Rotated180 = 3;
    case MirroredVertically = 4;
    case Transposed = 5;
    case Rotated90 = 6;
    case Transversed = 7;
    case Rotated270 = 8;

    private const EXIF_SIGNATURE = "Exif\0\0";
    private const ORIENTATION_TAG = 0x0112;

    public static function fromExif(string $segment): self
    {
        if (!str_starts_with($segment, self::EXIF_SIGNATURE) || strlen($segment) < 16) {
            return self::Normal;
        }
        $tiff = substr($segment, strlen(self::EXIF_SIGNATURE));
        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $directory = unpack($long, $tiff, 4)[1];
        $count = $directory + 2 <= strlen($tiff) ? unpack($short, $tiff, $directory)[1] : 0;
        for ($entry = $directory + 2, $end = $entry + 12 * $count; $entry < $end && $entry + 12 <= strlen($tiff); $entry += 12) {
            if (unpack($short, $tiff, $entry)[1] === self::ORIENTATION_TAG) {
                return self::tryFrom(unpack($short, $tiff, $entry + 8)[1]) ?? self::Normal;
            }
        }

        return self::Normal;
    }

    public function swapsAxes(): bool
    {
        return $this->value >= self::Transposed->value;
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    public function apply(array $rows): array
    {
        return match ($this) {
            self::Normal => $rows,
            self::MirroredHorizontally => self::mirror($rows),
            self::Rotated180 => array_reverse(self::mirror($rows)),
            self::MirroredVertically => array_reverse($rows),
            self::Transposed => self::transpose($rows),
            self::Rotated90 => self::transpose(array_reverse($rows)),
            self::Transversed => array_reverse(self::transpose(array_reverse($rows))),
            self::Rotated270 => array_reverse(self::transpose($rows)),
        };
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private static function mirror(array $rows): array
    {
        return array_map(static fn(string $row) => implode('', array_reverse(str_split($row, 4))), $rows);
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private static function transpose(array $rows): array
    {
        $columns = array_fill(0, strlen($rows[0]) >> 2, '');
        foreach ($rows as $row) {
            foreach (str_split($row, 4) as $x => $pixel) {
                $columns[$x] .= $pixel;
            }
        }

        return $columns;
    }
}
