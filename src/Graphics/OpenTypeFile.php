<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Phpromium\Graphics\Cff\CffOutlines;
use Phpromium\Graphics\Hinting\Autohinter;
use Phpromium\Graphics\Shaping\Kerning;
use Phpromium\Graphics\Shaping\LegacyKerning;
use Phpromium\Graphics\Shaping\PairPositioning;
use Phpromium\Graphics\Variation\AdvanceVariations;
use Phpromium\Graphics\Variation\DesignPosition;
use Phpromium\Graphics\Variation\GlyphVariations;
use Phpromium\Graphics\Variation\ItemVariationStore;
use Phpromium\Graphics\Variation\VariationAxes;
use Phpromium\Graphics\Woff\TransformedOutlines;
use Phpromium\Graphics\Woff\Woff2File;
use RuntimeException;

final class OpenTypeFile
{
    private const USES_TYPOGRAPHIC_METRICS = 0x80;
    private const DEFAULT_X_HEIGHT = 0.52;
    private const REQUIRED_TABLES = ['head', 'hhea', 'hmtx', 'cmap', 'maxp'];
    private const OPTIONAL_TABLES = ['GPOS' => true, 'GDEF' => true, 'kern' => true, 'gvar' => true, 'HVAR' => true, 'GSUB' => true, 'STAT' => true, 'COLR' => true, 'CPAL' => true];
    private const VARIATION_STORE_VERSION = 0x00010003;

    public readonly int $unitsPerEm;
    public readonly float $ascent;
    public readonly float $descent;
    public readonly float $lineGap;
    public readonly float $xHeight;
    public readonly float $averageWidth;
    public readonly float $maximumWidth;
    public private(set) string $identity;
    /** @var array<int,int> */
    private readonly array $glyphsByCodepoint;
    private readonly BinaryReader $horizontalMetrics;
    private readonly int $horizontalMetricCount;
    private readonly ?VariationAxes $axes;
    private OutlineSource $outlines;
    private ?AdvanceVariations $advanceVariations = null;
    private ?Kerning $kerning = null;
    private bool $hasLoadedKerning = false;
    private ?Autohinter $hinter = null;
    /** @var array<string,self> */
    private array $instances = [];
    /** @var list<float> */
    private array $coordinates = [];
    /** @var array<string,string> */
    private readonly array $tables;

    public function __construct(string $data, float $scale = 1.0)
    {
        $tables = FontTables::read($data);
        foreach (self::REQUIRED_TABLES as $tag) {
            if (!isset($tables[$tag])) {
                throw new RuntimeException("Font without the $tag table");
            }
        }
        $this->identity = hash('xxh128', $tables['head'] . $tables['maxp'] . $tables['hmtx'] . strlen($data) . ",$scale");
        $head = new BinaryReader($tables['head']);
        $horizontalHeader = new BinaryReader($tables['hhea']);
        $this->unitsPerEm = max(1, (int) round($head->uint16At(18) / $scale));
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
        $this->axes = isset($tables['fvar']) ? VariationAxes::parse($tables['fvar'], $tables['avar'] ?? null) : null;
        $this->tables = array_intersect_key($tables, self::OPTIONAL_TABLES);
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

    /** @return array<string,float> axis values that a static file was made for */
    public function designPosition(): array
    {
        return $this->axes !== null || !isset($this->tables['STAT']) ? [] : DesignPosition::parse($this->tables['STAT']);
    }

    public function hasAxis(string $tag): bool
    {
        return $this->axes?->has($tag) ?? false;
    }

    public function hasGlyph(int $codepoint): bool
    {
        return ($this->glyphsByCodepoint[$codepoint] ?? 0) !== 0;
    }

    public function advance(int $codepoint): float
    {
        return $this->glyphAdvance($this->glyphIndex($codepoint));
    }

    public function glyphAdvance(int $glyph): float
    {
        $metric = min($glyph, $this->horizontalMetricCount - 1);
        $width = $this->horizontalMetrics->uint16At(4 * $metric) + ($this->advanceVariations?->delta($glyph) ?? 0);

        return $width / $this->unitsPerEm;
    }

    /** @return list<list<array{int|float,int|float,bool}>> */
    public function contours(int $codepoint): array
    {
        return $this->glyphContours($this->glyphIndex($codepoint));
    }

    /** @return list<list<array{int|float,int|float,bool}>> */
    public function glyphContours(int $glyph): array
    {
        return $this->outlines->contours($glyph);
    }

    /** @return list<list<array{int|float,int|float,bool}>> */
    public function hintedContours(int $codepoint, float $size): array
    {
        if ($this->outlines instanceof CffOutlines) {
            return $this->contours($codepoint);
        }
        $this->hinter ??= new Autohinter($this->contours(...), $this->unitsPerEm);

        return $this->hinter->hint($this->contours($codepoint), $size);
    }

    public function kerning(int $left, int $right): float
    {
        if (!$this->hasLoadedKerning) {
            $this->hasLoadedKerning = true;
            $this->kerning = $this->loadKerning();
        }

        return $this->kerning === null ? 0.0 : $this->kerning->between($this->glyphIndex($left), $this->glyphIndex($right)) / $this->unitsPerEm;
    }

    private function loadKerning(): ?Kerning
    {
        $pairs = isset($this->tables['GPOS']) ? PairPositioning::fromTable($this->tables['GPOS'], $this->layoutVariations()) : null;

        return $pairs ?? (isset($this->tables['kern']) ? new LegacyKerning($this->tables['kern']) : null);
    }

    private function layoutVariations(): ?ItemVariationStore
    {
        $definitions = new BinaryReader($this->tables['GDEF'] ?? '');
        $offset = $definitions->uint32At(0) >= self::VARIATION_STORE_VERSION ? $definitions->uint32At(14) : 0;

        return $offset === 0 || $this->coordinates === [] ? null : new ItemVariationStore($this->tables['GDEF'], $offset, $this->coordinates);
    }

    /** @param array<string,float> $settings axis values by tag */
    public function instance(array $settings): self
    {
        $coordinates = $this->axes?->normalize($settings) ?? [];
        if (array_filter($coordinates) === []) {
            return $this;
        }

        return $this->instances[implode(',', $coordinates)] ??= $this->vary($coordinates);
    }

    /** @param list<float> $coordinates */
    private function vary(array $coordinates): self
    {
        $instance = clone $this;
        $instance->instances = [];
        $instance->hinter = $instance->kerning = null;
        $instance->hasLoadedKerning = false;
        $instance->coordinates = $coordinates;
        $instance->identity .= ',' . implode(',', $coordinates);
        $instance->advanceVariations = isset($this->tables['HVAR']) ? new AdvanceVariations($this->tables['HVAR'], $coordinates) : null;
        if (isset($this->tables['gvar'])) {
            $instance->outlines = $this->outlines->varied(new GlyphVariations($this->tables['gvar'], $coordinates));
        }

        return $instance;
    }

    public function table(string $tag): ?string
    {
        return $this->tables[$tag] ?? null;
    }

    public function glyphIndex(int $codepoint): int
    {
        return $this->glyphsByCodepoint[$codepoint] ?? 0;
    }
}
