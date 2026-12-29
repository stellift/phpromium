<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Phpromium\Graphics\Cff\CffOutlines;
use Phpromium\Graphics\Woff\TransformedOutlines;
use Phpromium\Graphics\Woff\Woff2File;
use RuntimeException;

final class OpenTypeFile
{
    private const USES_TYPOGRAPHIC_METRICS = 0x80;
    private const DEFAULT_X_HEIGHT = 0.52;
    private const REQUIRED_TABLES = ['head', 'hhea', 'hmtx', 'cmap', 'maxp'];

    public readonly int $unitsPerEm;
    public readonly float $ascent;
    public readonly float $descent;
    public readonly float $lineGap;
    public readonly float $xHeight;
    public readonly float $averageWidth;
    public readonly float $maximumWidth;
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
        $windowsMetrics = new BinaryReader($tables['OS/2'] ?? '');
        [$vertical, $offset] = $windowsMetrics->uint16At(62) & self::USES_TYPOGRAPHIC_METRICS ? [$windowsMetrics, 68] : [$horizontalHeader, 4];
        $this->ascent = $vertical->int16At($offset) / $this->unitsPerEm;
        $this->descent = -$vertical->int16At($offset + 2) / $this->unitsPerEm;
        $this->lineGap = max(0, $vertical->int16At($offset + 4)) / $this->unitsPerEm;
        $this->xHeight = $windowsMetrics->uint16At(0) >= 2 && $windowsMetrics->int16At(86) > 0 ? $windowsMetrics->int16At(86) / $this->unitsPerEm : self::DEFAULT_X_HEIGHT;
        $this->averageWidth = $windowsMetrics->int16At(2) / $this->unitsPerEm;
        $this->maximumWidth = ($head->int16At(40) - $head->int16At(36)) / $this->unitsPerEm;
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
