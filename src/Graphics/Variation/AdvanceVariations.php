<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Variation;

use Phpromium\Graphics\BinaryReader;

final class AdvanceVariations
{
    private const INNER_BITS = 0x0f;

    private readonly BinaryReader $reader;
    private readonly ItemVariationStore $store;
    private readonly int $mapping;

    /** @param list<float> $coordinates */
    public function __construct(string $table, array $coordinates)
    {
        $this->reader = new BinaryReader($table);
        $this->store = new ItemVariationStore($table, $this->reader->uint32At(4), $coordinates);
        $this->mapping = $this->reader->uint32At(8);
    }

    public function delta(int $glyph): float
    {
        return $this->mapping === 0 ? $this->store->delta(0, $glyph) : $this->store->delta(...$this->mappedIndex($glyph));
    }

    /** @return array{int,int} */
    private function mappedIndex(int $glyph): array
    {
        $format = $this->reader->uint8At($this->mapping + 1);
        $isLong = $this->reader->uint8At($this->mapping) === 1;
        $count = $isLong ? $this->reader->uint32At($this->mapping + 2) : $this->reader->uint16At($this->mapping + 2);
        $size = ($format >> 4 & 3) + 1;
        $position = $this->mapping + ($isLong ? 6 : 4) + min($glyph, $count - 1) * $size;
        $entry = 0;
        for ($byte = 0; $byte < $size; $byte++) {
            $entry = $entry << 8 | $this->reader->uint8At($position + $byte);
        }
        $innerBits = ($format & self::INNER_BITS) + 1;

        return [$entry >> $innerBits, $entry & (1 << $innerBits) - 1];
    }
}
