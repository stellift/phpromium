<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class CharacterMap
{
    private const MACINTOSH_PLATFORM = 1;
    private const SEGMENT_FORMAT = 4;
    private const LAST_CODEPOINT = 0xffff;

    private readonly BinaryReader $reader;
    /** @var array<int,int> */
    private array $glyphs = [];

    private function __construct(string $table)
    {
        $this->reader = new BinaryReader($table);
    }

    /** @return array<int,int> */
    public static function parse(string $table): array
    {
        $map = new self($table);
        $subtable = $map->findSegmentSubtable();
        if ($subtable !== null) {
            $map->readSegments($subtable);
        }

        return $map->glyphs;
    }

    private function findSegmentSubtable(): ?int
    {
        $count = $this->reader->uint16At(2);
        for ($index = 0; $index < $count; $index++) {
            $record = 4 + 8 * $index;
            $subtable = $this->reader->uint32At($record + 4);
            $isMacintosh = $this->reader->uint16At($record) === self::MACINTOSH_PLATFORM;
            if (!$isMacintosh && $this->reader->uint16At($subtable) === self::SEGMENT_FORMAT) {
                return $subtable;
            }
        }

        return null;
    }

    private function readSegments(int $subtable): void
    {
        $arraySize = $this->reader->uint16At($subtable + 6) & ~1;
        $ends = $subtable + 14;
        $starts = $ends + $arraySize + 2;
        $deltas = $starts + $arraySize;
        $rangeOffsets = $deltas + $arraySize;
        for ($segment = 0; $segment < $arraySize; $segment += 2) {
            $this->readSegment(
                $this->reader->uint16At($starts + $segment),
                $this->reader->uint16At($ends + $segment),
                $this->reader->uint16At($deltas + $segment),
                $rangeOffsets + $segment,
            );
        }
    }

    private function readSegment(int $start, int $end, int $delta, int $rangeOffsetPosition): void
    {
        $rangeOffset = $this->reader->uint16At($rangeOffsetPosition);
        for ($codepoint = $start; $codepoint <= $end && $codepoint < self::LAST_CODEPOINT; $codepoint++) {
            if ($rangeOffset === 0) {
                $this->glyphs[$codepoint] = ($codepoint + $delta) & 0xffff;
                continue;
            }
            $glyph = $this->reader->uint16At($rangeOffsetPosition + $rangeOffset + 2 * ($codepoint - $start));
            if ($glyph !== 0) {
                $this->glyphs[$codepoint] = ($glyph + $delta) & 0xffff;
            }
        }
    }
}
