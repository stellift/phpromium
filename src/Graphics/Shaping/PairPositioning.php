<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Shaping;

use Phpromium\Graphics\Variation\ItemVariationStore;

final class PairPositioning implements Kerning
{
    private const PAIR_ADJUSTMENT = 2;
    private const EXTENSION = 9;
    private const ADVANCE = 0x0004;
    private const ADVANCE_DEVICE = 0x0040;
    private const VARIATION_INDEX = 0x8000;

    /** @var ?list<list<array{offset:int,coverage:array<int,int>,first:array<int,int>,second:array<int,int>}>> */
    private ?array $lookups = null;

    /** @param list<list<int>> $subtables */
    private function __construct(private readonly LayoutTable $table, private readonly array $subtables, private readonly ?ItemVariationStore $variations) {}

    public static function fromTable(string $data, ?ItemVariationStore $variations): ?self
    {
        $table = new LayoutTable($data);
        $subtables = $table->lookups('kern', self::PAIR_ADJUSTMENT, self::EXTENSION);

        return $subtables === [] ? null : new self($table, $subtables, $variations);
    }

    public function between(int $left, int $right): float
    {
        $this->lookups ??= array_map(fn(array $offsets) => array_map($this->prepare(...), $offsets), $this->subtables);
        $total = 0.0;
        foreach ($this->lookups as $lookup) {
            foreach ($lookup as $subtable) {
                $index = $subtable['coverage'][$left] ?? null;
                $value = $index === null ? null : $this->adjustment($subtable, $index, $left, $right);
                if ($value !== null) {
                    $total += $value;
                    break;
                }
            }
        }

        return $total;
    }

    /** @return array{offset:int,coverage:array<int,int>,first:array<int,int>,second:array<int,int>} */
    private function prepare(int $offset): array
    {
        $reader = $this->table->reader;
        $hasClasses = $reader->uint16At($offset) === 2;

        return [
            'offset' => $offset,
            'coverage' => $this->table->coverage($offset + $reader->uint16At($offset + 2)),
            'first' => $hasClasses ? $this->table->classes($offset + $reader->uint16At($offset + 8)) : [],
            'second' => $hasClasses ? $this->table->classes($offset + $reader->uint16At($offset + 10)) : [],
        ];
    }

    /** @param array{offset:int,coverage:array<int,int>,first:array<int,int>,second:array<int,int>} $subtable */
    private function adjustment(array $subtable, int $index, int $left, int $right): ?float
    {
        $reader = $this->table->reader;
        $offset = $subtable['offset'];
        $format = $reader->uint16At($offset + 4);
        $size = self::valueSize($format) + self::valueSize($reader->uint16At($offset + 6));
        if ($reader->uint16At($offset) === 2) {
            $row = ($subtable['first'][$left] ?? 0) * $reader->uint16At($offset + 14) + ($subtable['second'][$right] ?? 0);

            return $this->advance($offset + 16 + $row * $size, $format, $offset);
        }
        $pairs = $offset + $reader->uint16At($offset + 10 + 2 * $index);
        $low = 0;
        $high = $reader->uint16At($pairs) - 1;
        while ($low <= $high) {
            $middle = $low + $high >> 1;
            $record = $pairs + 2 + $middle * ($size + 2);
            $glyph = $reader->uint16At($record);
            if ($glyph === $right) {
                return $this->advance($record + 2, $format, $pairs);
            }
            if ($glyph < $right) {
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return null;
    }

    private static function valueSize(int $format): int
    {
        return 2 * substr_count(decbin($format), '1');
    }

    private function advance(int $position, int $format, int $parent): float
    {
        if (!($format & self::ADVANCE)) {
            return 0.0;
        }
        $reader = $this->table->reader;
        $advance = (float) $reader->int16At($position + self::valueSize($format & self::ADVANCE - 1));
        if ($this->variations === null || !($format & self::ADVANCE_DEVICE)) {
            return $advance;
        }
        $device = $reader->uint16At($position + self::valueSize($format & self::ADVANCE_DEVICE - 1));
        $device += $parent;

        return $device === $parent || $reader->uint16At($device + 4) !== self::VARIATION_INDEX
            ? $advance
            : $advance + $this->variations->delta($reader->uint16At($device), $reader->uint16At($device + 2));
    }
}
