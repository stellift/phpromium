<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Phpromium\Graphics\Cff\CffOutlines;
use Phpromium\Graphics\Woff\TransformedOutlines;
use Phpromium\Graphics\Woff\Woff2File;
use RuntimeException;

final class OpenTypeFile
{
    private const REQUIRED_TABLES = ['head', 'hhea', 'hmtx', 'cmap', 'maxp'];

    public readonly int $unitsPerEm;
    public readonly float $ascent;
    public readonly float $descent;
    /** @var array<int,int> */
    private readonly array $glyphsByCodepoint;
    private readonly BinaryReader $horizontalMetrics;
    private readonly int $horizontalMetricCount;
    private readonly OutlineSource $outlines;

    public function __construct(string $data)
    {
        $tables = FontTables::read($data);
        foreach (self::REQUIRED_TABLES as $tag) {
            if (!isset($tables[$tag])) {
                throw new RuntimeException("Font without the $tag table");
            }
        }
        $head = new BinaryReader($tables['head']);
        $horizontalHeader = new BinaryReader($tables['hhea']);
        $this->unitsPerEm = max(1, $head->uint16At(18));
        $this->ascent = $horizontalHeader->int16At(4) / $this->unitsPerEm;
        $this->descent = -$horizontalHeader->int16At(6) / $this->unitsPerEm;
        $this->horizontalMetricCount = max(1, $horizontalHeader->uint16At(34));
        $this->horizontalMetrics = new BinaryReader($tables['hmtx']);
        $this->glyphsByCodepoint = CharacterMap::parse($tables['cmap']);
        $this->outlines = self::createOutlines($tables, $head->uint16At(50) !== 0);
    }

    /** @param array<string,string> $tables */
    private static function createOutlines(array $tables, bool $hasLongOffsets): OutlineSource
    {
        $compact = $tables['CFF '] ?? $tables['CFF2'] ?? null;
        if ($compact !== null) {
            return new CffOutlines($compact);
        }
        if (isset($tables[Woff2File::TRANSFORMED_OUTLINES])) {
            return new TransformedOutlines($tables[Woff2File::TRANSFORMED_OUTLINES]);
        }
        if (!isset($tables['glyf'], $tables['loca'])) {
            throw new RuntimeException('Font without outlines');
        }

        return new GlyphOutlines(
            $tables['glyf'],
            $tables['loca'],
            glyphCount: (new BinaryReader($tables['maxp']))->uint16At(4),
            hasLongOffsets: $hasLongOffsets,
        );
    }

    public function hasGlyph(int $codepoint): bool
    {
        return ($this->glyphsByCodepoint[$codepoint] ?? 0) !== 0;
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
