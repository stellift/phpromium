<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class Font
{
    public const BOLD_WEIGHT = 600;
    private const NORMAL_WEIGHT = 400;
    private const MAX_CACHED_WIDTHS = 50000;
    private const MAX_CACHED_GLYPHS = 20000;
    private const OBLIQUE_SLANT = 0.2;

    /** @var array<string,Font> */
    private static array $loaded = [];
    /** @var array<string,OpenTypeFile> */
    private static array $files = [];
    private static int $count = 0;

    public readonly int $id;
    public readonly float $ascent;
    public readonly float $descent;
    public readonly float $lineGap;
    public readonly float $xHeight;
    public readonly float $averageWidth;
    public readonly float $maximumWidth;
    /** @var array<string,array{int,int,array<int,array<int,int>>}> */
    private array $glyphs = [];
    /** @var array<string,float> */
    private array $widths = [];
    /** @var array<int,float> */
    private array $advances = [];

    /** @param non-empty-list<OpenTypeFile> $sources */
    private function __construct(private readonly array $sources, private readonly bool $isEmboldened = false, private readonly bool $isSlanted = false)
    {
        $this->id = ++self::$count;
        $this->ascent = $sources[0]->ascent;
        $this->descent = $sources[0]->descent;
        $this->lineGap = $sources[0]->lineGap;
        $this->xHeight = $sources[0]->xHeight;
        $this->averageWidth = $sources[0]->averageWidth;
        $this->maximumWidth = $sources[0]->maximumWidth;
    }

    /** @param array<string,mixed> $style */
    public static function pick(array $style): Font
    {
        $weight = $style['font-weight'];
        $slant = $style['font-style'];
        $family = $style['font-family'];

        $families = WebFontRegistry::isEmpty() ? '' : $style['font-families'] ?? '';

        return self::$loaded["$family|$weight|$slant|$families"] ??= self::match($family, $families, self::numericWeight($weight), $slant !== 'normal');
    }

    public static function numericWeight(string $weight): int
    {
        return match ($weight) {
            'bold', 'bolder' => 700,
            'normal', 'lighter' => self::NORMAL_WEIGHT,
            default => (int) $weight ?: self::NORMAL_WEIGHT,
        };
    }

    private static function match(string $installedFamily, string $families, int $weight, bool $isItalic): Font
    {
        $isBold = $weight >= self::BOLD_WEIGHT;
        foreach ($families === '' ? [] : explode(',', $families) as $family) {
            $faces = WebFontRegistry::select($family, $weight, $isItalic);
            if ($faces !== []) {
                $sources = array_map(static fn(WebFace $face) => $face->file, $faces);
                usort($sources, static fn(OpenTypeFile $first, OpenTypeFile $second) => $second->hasGlyph(ord('x')) <=> $first->hasGlyph(ord('x')));
                return new self(
                    [...$sources, self::installedFile($installedFamily, $isBold, $isItalic)],
                    $isBold && $faces[0]->traits->maximumWeight < self::BOLD_WEIGHT,
                    $isItalic && !$faces[0]->traits->isItalic,
                );
            }
        }

        return self::get($installedFamily, $isBold, $isItalic);
    }

    public static function get(string $family, bool $bold = false, bool $italic = false): Font
    {
        $key = $family . ($bold ? 'b' : '') . ($italic ? 'i' : '');

        return self::$loaded[$key] ??= new self([self::installedFile($family, $bold, $italic)]);
    }

    private static function installedFile(string $family, bool $isBold, bool $isItalic): OpenTypeFile
    {
        $path = FontLibrary::locate($family, $isBold, $isItalic);

        return self::$files[$path] ??= new OpenTypeFile(file_get_contents($path));
    }

    public static function forgetLoaded(): void
    {
        self::$loaded = [];
    }

    /** @return list<int> */
    public static function chars(string $text): array
    {
        if ($text === '') {
            return [];
        }
        if (!preg_match('/[\x80-\xff]/', $text)) {
            return array_values(unpack('C*', $text));
        }

        return array_map(self::codepoint(...), preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    private static function codepoint(string $character): int
    {
        $lead = ord($character[0]);

        return match (strlen($character)) {
            1 => $lead,
            2 => ($lead & 0x1f) << 6 | ord($character[1]) & 0x3f,
            3 => ($lead & 0x0f) << 12 | (ord($character[1]) & 0x3f) << 6 | ord($character[2]) & 0x3f,
            default => ($lead & 0x07) << 18 | (ord($character[1]) & 0x3f) << 12 | (ord($character[2]) & 0x3f) << 6 | ord($character[3]) & 0x3f,
        };
    }

    private static function isInvisible(int $codepoint): bool
    {
        return match ($codepoint) {
            0xad, 0x200b, 0x200c, 0x200d, 0x200e, 0x200f, 0x2060, 0xfe0f, 0xfeff => true,
            default => false,
        };
    }

    public function advance(int $codepoint, float $size): float
    {
        return ($this->advances[$codepoint] ??= self::isInvisible($codepoint) ? 0.0 : $this->source($codepoint)->advance($codepoint)) * $size;
    }

    public function width(string $text, float $size): float
    {
        return ($this->widths[$text] ?? $this->measure($text)) * $size;
    }

    private function measure(string $text): float
    {
        $width = 0.0;
        foreach (self::chars($text) as $codepoint) {
            $width += $this->advance($codepoint, 1.0);
        }
        if (count($this->widths) > self::MAX_CACHED_WIDTHS) {
            $this->widths = [];
        }

        return $this->widths[$text] = $width;
    }

    private function source(int $codepoint): OpenTypeFile
    {
        foreach ($this->sources as $source) {
            if ($source->hasGlyph($codepoint)) {
                return $source;
            }
        }

        return FontFallback::find($codepoint) ?? $this->sources[0];
    }

    /** @return array{int,int,array<int,array<int,int>>} */
    public function glyph(int $codepoint, float $size): array
    {
        return $this->glyphs["$codepoint:$size"] ??= $this->rasterize($codepoint, $size);
    }

    private function rasterize(int $codepoint, float $size): array
    {
        if (count($this->glyphs) >= self::MAX_CACHED_GLYPHS) {
            $this->glyphs = [];
        }
        if (self::isInvisible($codepoint)) {
            return [0, 0, []];
        }
        $source = $this->source($codepoint);
        $contours = $source->contours($codepoint);
        if ($this->isSlanted) {
            $contours = array_map(static fn(array $contour) => array_map(static fn(array $point) => [$point[0] + $point[1] * self::OBLIQUE_SLANT, $point[1], $point[2]], $contour), $contours);
        }
        $glyph = GlyphRasterizer::rasterize($contours, $size, $source->unitsPerEm);

        return $this->isEmboldened ? self::embolden($glyph) : $glyph;
    }

    /**
     * @param array{int,int,array<int,array<int,int>>} $glyph
     * @return array{int,int,array<int,array<int,int>>}
     */
    private static function embolden(array $glyph): array
    {
        foreach ($glyph[2] as $y => $row) {
            $thick = $row;
            foreach ($row as $x => $coverage) {
                $thick[$x + 1] = max($thick[$x + 1] ?? 0, $coverage);
            }
            ksort($thick);
            $glyph[2][$y] = $thick;
        }

        return $glyph;
    }
}
