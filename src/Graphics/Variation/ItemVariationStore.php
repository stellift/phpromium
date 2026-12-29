<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Variation;

use Phpromium\Graphics\BinaryReader;

final class ItemVariationStore
{
    private const LONG_WORDS = 0x8000;
    private const NORMALIZED_ONE = 16384;

    private readonly BinaryReader $reader;
    /** @var list<float> */
    private readonly array $scalars;

    /** @param list<float> $coordinates */
    public function __construct(string $table, private readonly int $start, array $coordinates)
    {
        $this->reader = new BinaryReader($table);
        $regions = $start + $this->reader->uint32At($start + 2);
        $axisCount = $this->reader->uint16At($regions);
        $scalars = [];
        for ($region = 0, $count = $this->reader->uint16At($regions + 2); $region < $count; $region++) {
            $scalars[] = $this->scalar($regions + 4 + $region * $axisCount * 6, $axisCount, $coordinates);
        }
        $this->scalars = $scalars;
    }

    /** @param list<float> $coordinates */
    private function scalar(int $region, int $axisCount, array $coordinates): float
    {
        $scalar = 1.0;
        for ($axis = 0; $axis < $axisCount; $axis++) {
            $position = $region + $axis * 6;
            $scalar *= AxisInfluence::of(
                $coordinates[$axis] ?? 0.0,
                $this->reader->int16At($position) / self::NORMALIZED_ONE,
                $this->reader->int16At($position + 2) / self::NORMALIZED_ONE,
                $this->reader->int16At($position + 4) / self::NORMALIZED_ONE,
            );
        }

        return $scalar;
    }

    public function delta(int $outer, int $inner): float
    {
        if ($outer >= $this->reader->uint16At($this->start + 6)) {
            return 0.0;
        }
        $data = $this->start + $this->reader->uint32At($this->start + 8 + 4 * $outer);
        $regionCount = $this->reader->uint16At($data + 4);
        if ($inner >= $this->reader->uint16At($data)) {
            return 0.0;
        }
        $wordCount = $this->reader->uint16At($data + 2);
        $isLong = ($wordCount & self::LONG_WORDS) !== 0;
        $wordCount &= self::LONG_WORDS - 1;
        [$wideSize, $narrowSize] = $isLong ? [4, 2] : [2, 1];
        $position = $data + 6 + 2 * $regionCount + $inner * ($wordCount * $wideSize + ($regionCount - $wordCount) * $narrowSize);
        $delta = 0.0;
        for ($index = 0; $index < $regionCount; $index++) {
            $size = $index < $wordCount ? $wideSize : $narrowSize;
            $scalar = $this->scalars[$this->reader->uint16At($data + 6 + 2 * $index)] ?? 0.0;
            if ($scalar !== 0.0) {
                $delta += $scalar * match ($size) {
                    1 => $this->reader->int8At($position),
                    2 => $this->reader->int16At($position),
                    default => $this->reader->int32At($position),
                };
            }
            $position += $size;
        }

        return $delta;
    }
}
