<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Cff;

use Phpromium\Graphics\BinaryReader;
use Phpromium\Graphics\OutlineSource;
use Phpromium\Graphics\Variation\GlyphVariations;

final class CffOutlines implements OutlineSource
{
    private readonly CffIndex $charstrings;
    private readonly CffIndex $globalSubroutines;
    private readonly bool $isVariable;
    private readonly BinaryReader $reader;
    private readonly int $fontSelect;
    /** @var list<?CffIndex> */
    private array $localSubroutines = [];
    /** @var list<int> */
    private readonly array $regionCounts;

    public function __construct(private readonly string $data)
    {
        $this->reader = new BinaryReader($data);
        $this->isVariable = ord($data[0]) === 2;
        $headerSize = ord($data[2]);
        if ($this->isVariable) {
            $topLength = $this->reader->uint16At(3);
            $top = CffDictionary::parse(substr($data, $headerSize, $topLength));
            $this->globalSubroutines = new CffIndex($data, $headerSize + $topLength, true);
        } else {
            $topIndex = new CffIndex($data, (new CffIndex($data, $headerSize))->end);
            $top = CffDictionary::parse($topIndex->get(0));
            $this->globalSubroutines = new CffIndex($data, (new CffIndex($data, $topIndex->end))->end);
        }
        $this->charstrings = new CffIndex($data, $top[CffDictionary::CHARSTRINGS][0], $this->isVariable);
        $this->fontSelect = $top[CffDictionary::FONT_SELECT][0] ?? 0;
        $this->regionCounts = isset($top[CffDictionary::VARIATION_STORE]) ? $this->readRegionCounts($top[CffDictionary::VARIATION_STORE][0] + 2) : [];
        $dictionaries = isset($top[CffDictionary::FONT_ARRAY]) ? $this->readFontArray($top[CffDictionary::FONT_ARRAY][0]) : [$top];
        foreach ($dictionaries as $dictionary) {
            $this->localSubroutines[] = $this->readSubroutines($dictionary[CffDictionary::PRIVATE] ?? null);
        }
    }

    /** @return list<array<int,list<int|float>>> */
    private function readFontArray(int $offset): array
    {
        $index = new CffIndex($this->data, $offset, $this->isVariable);
        $dictionaries = [];
        for ($font = 0; $font < $index->count; $font++) {
            $dictionaries[] = CffDictionary::parse($index->get($font));
        }

        return $dictionaries;
    }

    /** @param ?list<int|float> $location */
    private function readSubroutines(?array $location): ?CffIndex
    {
        if ($location === null || count($location) < 2) {
            return null;
        }
        [$size, $offset] = $location;
        $relative = CffDictionary::parse(substr($this->data, (int) $offset, (int) $size))[CffDictionary::SUBROUTINES][0] ?? null;

        return $relative === null ? null : new CffIndex($this->data, (int) ($offset + $relative), $this->isVariable);
    }

    /** @return list<int> */
    private function readRegionCounts(int $store): array
    {
        $counts = [];
        for ($index = 0, $total = $this->reader->uint16At($store + 6); $index < $total; $index++) {
            $counts[] = $this->reader->uint16At($store + $this->reader->uint32At($store + 8 + 4 * $index) + 4);
        }

        return $counts;
    }

    public function varied(GlyphVariations $variations): static
    {
        return $this;
    }

    public function contours(int $glyph): array
    {
        $charstring = $this->charstrings->get($glyph);
        if ($charstring === '') {
            return [];
        }
        $local = $this->localSubroutines[$this->fontOf($glyph)] ?? null;

        return (new CharstringInterpreter($this->globalSubroutines, $local, $this->regionCounts, $this->isVariable))->run($charstring);
    }

    private function fontOf(int $glyph): int
    {
        if ($this->fontSelect === 0) {
            return 0;
        }
        $format = ord($this->data[$this->fontSelect]);
        if ($format === 0) {
            return ord($this->data[$this->fontSelect + 1 + $glyph]);
        }
        $isLong = $format === 4;
        $count = $isLong ? $this->reader->uint32At($this->fontSelect + 1) : $this->reader->uint16At($this->fontSelect + 1);
        $ranges = $this->fontSelect + ($isLong ? 5 : 3);
        $recordSize = $isLong ? 6 : 3;
        $low = 0;
        $high = $count - 1;
        while ($low < $high) {
            $middle = $low + $high + 1 >> 1;
            $position = $ranges + $middle * $recordSize;
            $first = $isLong ? $this->reader->uint32At($position) : $this->reader->uint16At($position);
            if ($first <= $glyph) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }
        $position = $ranges + $low * $recordSize;

        return $isLong ? $this->reader->uint16At($position + 4) : ord($this->data[$position + 2]);
    }
}
