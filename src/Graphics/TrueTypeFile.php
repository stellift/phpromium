<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class TrueTypeFile
{
    private const TABLE_DIRECTORY = 12;
    private const TABLE_RECORD_SIZE = 16;

    public readonly int $unitsPerEm;
    public readonly float $ascent;
    public readonly float $descent;
    /** @var array<int,int> */
    private readonly array $glyphsByCodepoint;
    private readonly BinaryReader $horizontalMetrics;
    private readonly int $horizontalMetricCount;
    private readonly GlyphOutlines $outlines;

    public function __construct(string $path)
    {
        $tables = self::readTables(file_get_contents($path));
        $head = new BinaryReader($tables['head']);
        $horizontalHeader = new BinaryReader($tables['hhea']);
        $this->unitsPerEm = $head->uint16At(18);
        $this->ascent = $horizontalHeader->int16At(4) / $this->unitsPerEm;
        $this->descent = -$horizontalHeader->int16At(6) / $this->unitsPerEm;
        $this->horizontalMetricCount = $horizontalHeader->uint16At(34);
        $this->horizontalMetrics = new BinaryReader($tables['hmtx']);
        $this->glyphsByCodepoint = CharacterMap::parse($tables['cmap']);
        $this->outlines = new GlyphOutlines(
            $tables['glyf'],
            $tables['loca'],
            glyphCount: (new BinaryReader($tables['maxp']))->uint16At(4),
            hasLongOffsets: $head->uint16At(50) !== 0,
        );
    }

    /** @return array<string,string> */
    private static function readTables(string $data): array
    {
        $tables = [];
        $count = (new BinaryReader($data))->uint16At(4);
        for ($index = 0; $index < $count; $index++) {
            $record = unpack('a4tag/Nchecksum/Noffset/Nlength', $data, self::TABLE_DIRECTORY + self::TABLE_RECORD_SIZE * $index);
            $tables[$record['tag']] = substr($data, $record['offset'], $record['length']);
        }

        return $tables;
    }

    public function advance(int $codepoint): float
    {
        $metric = min($this->glyphIndex($codepoint), $this->horizontalMetricCount - 1);

        return $this->horizontalMetrics->uint16At(4 * $metric) / $this->unitsPerEm;
    }

    /** @return list<list<array{int|float,int|float,bool}>> */
    public function contours(int $codepoint): array
    {
        return $this->outlines->contours($this->glyphIndex($codepoint));
    }

    private function glyphIndex(int $codepoint): int
    {
        return $this->glyphsByCodepoint[$codepoint] ?? 0;
    }
}
