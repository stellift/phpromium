<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class CharacterMap
{
    private const MACINTOSH_PLATFORM = 1;
    private const SEGMENT_FORMAT = 4;
    private const GROUP_FORMAT = 12;
    private const GROUP_SIZE = 12;
    private const MAX_GROUPS = 100000;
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
        $groups = $map->findSubtable(self::GROUP_FORMAT);
        $segments = $groups === null ? $map->findSubtable(self::SEGMENT_FORMAT) : null;
        if ($groups !== null) {
            $map->readGroups($groups);
        } elseif ($segments !== null) {
            $map->readSegments($segments);
        }

        return $map->glyphs;
    }

    private function findSubtable(int $format): ?int
    {
        $count = $this->reader->uint16At(2);
        for ($index = 0; $index < $count; $index++) {
            $record = 4 + 8 * $index;
            $subtable = $this->reader->uint32At($record + 4);
            $isMacintosh = $this->reader->uint16At($record) === self::MACINTOSH_PLATFORM;
            if (!$isMacintosh && $this->reader->uint16At($subtable) === $format) {
                return $subtable;
            }
        }

        return null;
    }

    private function readGroups(int $subtable): void
    {
        $count = min(self::MAX_GROUPS, $this->reader->uint32At($subtable + 12));
        for ($group = 0; $group < $count; $group++) {
            $position = $subtable + 16 + $group * self::GROUP_SIZE;
            $start = $this->reader->uint32At($position);
            $end = min($start + 0xffff, $this->reader->uint32At($position + 4));
            $glyph = $this->reader->uint32At($position + 8);
            for ($codepoint = $start; $codepoint <= $end; $codepoint++) {
                $this->glyphs[$codepoint] = $glyph++;
            }
        }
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
