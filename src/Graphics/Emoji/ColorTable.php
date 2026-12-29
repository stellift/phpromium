<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\BinaryReader;

final class ColorTable
{
    public const LAYERS = 1;
    public const SOLID = 2;
    public const LINEAR = 4;
    public const RADIAL = 6;
    public const GLYPH = 10;
    public const COLOR_GLYPH = 11;
    public const COMPOSITE = 32;

    private const TRANSFORM = 12;
    private const TRANSLATE = 14;
    private const SCALE = 16;
    private const SCALE_AROUND = 18;
    private const SCALE_EVENLY = 20;
    private const SCALE_EVENLY_AROUND = 22;
    private const ROTATE = 24;
    private const ROTATE_AROUND = 26;
    private const FRACTION = 16384;
    private const FIXED = 65536;
    private const FOREGROUND = 0xffff;
    private const BLACK = [0.0, 0.0, 0.0, 1.0];

    public readonly BinaryReader $reader;
    private readonly BinaryReader $palette;
    private readonly int $layerList;
    /** @var array<int,int> paint offset by glyph */
    private array $paints = [];
    /** @var array<int,int> layer record of the first version by glyph */
    private array $flatRecords = [];

    public function __construct(string $colors, string $palettes)
    {
        $this->reader = $reader = new BinaryReader($colors);
        $this->palette = new BinaryReader($palettes);
        $records = $reader->uint32At(4);
        for ($index = 0, $count = $reader->uint16At(2); $index < $count; $index++) {
            $this->flatRecords[$reader->uint16At($records + 6 * $index)] = $records + 6 * $index;
        }
        $isLayered = $reader->uint16At(0) > 0;
        $this->layerList = $isLayered ? $reader->uint32At(18) : 0;
        $list = $isLayered ? $reader->uint32At(14) : 0;
        for ($index = 0, $count = $list === 0 ? 0 : $reader->uint32At($list); $index < $count; $index++) {
            $record = $list + 4 + 6 * $index;
            $this->paints[$reader->uint16At($record)] = $list + $reader->uint32At($record + 2);
        }
    }

    public function has(int $glyph): bool
    {
        return isset($this->paints[$glyph]) || isset($this->flatRecords[$glyph]);
    }

    public function paintOf(int $glyph): ?int
    {
        return $this->paints[$glyph] ?? null;
    }

    /** @return list<array{int,array{float,float,float,float}}> glyph and color of each layer */
    public function flatLayers(int $glyph): array
    {
        $record = $this->flatRecords[$glyph] ?? null;
        if ($record === null) {
            return [];
        }
        $first = $this->reader->uint16At($record + 2);
        $layers = [];
        for ($index = $first, $end = $first + $this->reader->uint16At($record + 4); $index < $end; $index++) {
            $layer = $this->reader->uint32At(8) + 4 * $index;
            $layers[] = [$this->reader->uint16At($layer), $this->color($this->reader->uint16At($layer + 2))];
        }

        return $layers;
    }

    /** @return list<int> paint offsets */
    public function layers(int $paint): array
    {
        $first = $this->reader->uint32At($paint + 2);
        $offsets = [];
        for ($index = $first, $end = $first + $this->reader->uint8At($paint + 1); $index < $end; $index++) {
            $offsets[] = $this->layerList + $this->reader->uint32At($this->layerList + 4 + 4 * $index);
        }

        return $offsets;
    }

    public function child(int $paint, int $position = 1): int
    {
        return $paint + ($this->reader->uint8At($paint + $position) << 16 | $this->reader->uint16At($paint + $position + 1));
    }

    public function source(int $paint): ?PaintSource
    {
        $reader = $this->reader;

        return match ($reader->uint8At($paint)) {
            self::SOLID => new SolidPaint($this->color($reader->uint16At($paint + 1), $reader->int16At($paint + 3) / self::FRACTION)),
            self::LINEAR => new LinearPaint(
                $this->colorLine($this->child($paint)),
                [$reader->int16At($paint + 4), $reader->int16At($paint + 6)],
                [$reader->int16At($paint + 8), $reader->int16At($paint + 10)],
                [$reader->int16At($paint + 12), $reader->int16At($paint + 14)],
            ),
            self::RADIAL => new RadialPaint(
                $this->colorLine($this->child($paint)),
                $reader->int16At($paint + 4),
                $reader->int16At($paint + 6),
                $reader->uint16At($paint + 8),
                $reader->int16At($paint + 10),
                $reader->int16At($paint + 12),
                $reader->uint16At($paint + 14),
            ),
            default => null,
        };
    }

    public function transform(int $paint): ?AffineTransform
    {
        $first = $this->fraction($paint + 4);
        $second = $this->fraction($paint + 6);

        return match ($this->reader->uint8At($paint)) {
            self::TRANSFORM => new AffineTransform(...array_map(
                fn(int $index) => $this->reader->int32At($this->child($paint, 4) + 4 * $index) / self::FIXED,
                range(0, 5),
            )),
            self::TRANSLATE => AffineTransform::translation($this->reader->int16At($paint + 4), $this->reader->int16At($paint + 6)),
            self::SCALE => new AffineTransform(a: $first, d: $second),
            self::SCALE_AROUND => $this->around(new AffineTransform(a: $first, d: $second), $paint + 8),
            self::SCALE_EVENLY => new AffineTransform(a: $first, d: $first),
            self::SCALE_EVENLY_AROUND => $this->around(new AffineTransform(a: $first, d: $first), $paint + 6),
            self::ROTATE => self::rotation($first),
            self::ROTATE_AROUND => $this->around(self::rotation($first), $paint + 6),
            default => null,
        };
    }

    private function fraction(int $offset): float
    {
        return $this->reader->int16At($offset) / self::FRACTION;
    }

    private static function rotation(float $halfTurns): AffineTransform
    {
        $sine = sin($halfTurns * M_PI);
        $cosine = cos($halfTurns * M_PI);

        return new AffineTransform($cosine, $sine, -$sine, $cosine);
    }

    private function around(AffineTransform $transform, int $center): AffineTransform
    {
        $x = $this->reader->int16At($center);
        $y = $this->reader->int16At($center + 2);

        return AffineTransform::translation($x, $y)->after($transform)->after(AffineTransform::translation(-$x, -$y));
    }

    private function colorLine(int $offset): ColorLine
    {
        $stops = [];
        for ($index = 0, $count = max(1, $this->reader->uint16At($offset + 1)); $index < $count; $index++) {
            $stop = $offset + 3 + 6 * $index;
            $stops[] = [$this->fraction($stop), $this->color($this->reader->uint16At($stop + 2), $this->fraction($stop + 4))];
        }
        usort($stops, static fn(array $first, array $second) => $first[0] <=> $second[0]);

        return new ColorLine($stops);
    }

    /** @return array{float,float,float,float} */
    private function color(int $index, float $alpha = 1.0): array
    {
        if ($index === self::FOREGROUND) {
            return self::BLACK;
        }
        $record = $this->palette->uint32At(8) + 4 * ($this->palette->uint16At(12) + $index);

        return [
            $this->palette->uint8At($record + 2) / 255,
            $this->palette->uint8At($record + 1) / 255,
            $this->palette->uint8At($record) / 255,
            $this->palette->uint8At($record + 3) / 255 * $alpha,
        ];
    }
}
