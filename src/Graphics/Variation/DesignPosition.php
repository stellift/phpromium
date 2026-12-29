<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Variation;

use Phpromium\Graphics\BinaryReader;

final class DesignPosition
{
    private const SINGLE_VALUE = 1;
    private const LINKED_VALUE = 3;

    /** @return array<string,float> axis values that a static font declares in its STAT table */
    public static function parse(string $table): array
    {
        $reader = new BinaryReader($table);
        $axisSize = $reader->uint16At(4);
        $axes = $reader->uint32At(8);
        $values = $reader->uint32At(14);
        $position = [];
        for ($index = 0, $count = $values === 0 ? 0 : $reader->uint16At(12); $index < $count; $index++) {
            $value = $values + $reader->uint16At($values + 2 * $index);
            if (in_array($reader->uint16At($value), [self::SINGLE_VALUE, self::LINKED_VALUE], true)) {
                $tag = substr($table, $axes + $axisSize * $reader->uint16At($value + 2), 4);
                $position[$tag] = $reader->int32At($value + 8) / 0x10000;
            }
        }

        return $position;
    }
}
