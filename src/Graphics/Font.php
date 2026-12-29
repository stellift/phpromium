<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Closure;
use Phpromium\Graphics\Emoji\EmojiClusters;
use Phpromium\Graphics\Emoji\EmojiFont;

final class Font
{
    public const BOLD_WEIGHT = 600;
    private const NORMAL_WEIGHT = 400;
    private const MAX_CACHED_WIDTHS = 50000;
    private const MAX_CACHED_GLYPHS = 20000;
    private const MAX_CACHED_PAIRS = 50000;
    private const OBLIQUE_SLANT = 0.2;
    private const EMBOLDENING = 1 / 24;
    private const SPACE = 32;
    private const FIRST_MULTIBYTE = 0x80;
    private const PAIR_FACTOR = 0x100000083;
    private const FULL_COVERAGE = 256;

    /** @var array<string,Font> */
    private static array $loaded = [];
    private static int $count = 0;

    public readonly int $id;
    public readonly float $ascent;
    public readonly float $descent;
    public readonly float $lineGap;
    public readonly float $xHeight;
    public readonly float $averageWidth;
    public readonly float $maximumWidth;
    private readonly bool $hasOpticalSizes;
    /** @var array<string,array{int,int,array<int,array<int,int>>}> */
    private array $glyphs = [];
    /** @var array<string,list<array{float,float,float,float}>> */
    private array $outlines = [];
    /** @var array<string,float> */
    private array $widths = [];
    /** @var array<int,float> */
    private array $advances = [];
    /** @var array<int,float> */
    private array $pairs = [];
    /** @var array<int,float> advance of a codepoint after another one, kerning included */
    private array $steps = [];
    /** @var ?array{array<string,float>,array<string,float>} */
    private ?array $spaceKerning = null;

    /** @param non-empty-list<OpenTypeFile> $sources */
    private function __construct(
        private readonly array $sources,
        private readonly int $weight,
        private readonly bool $isKerned,
        private readonly bool $isEmboldened = false,
        private readonly bool $isSlanted = false,
    ) {
        $this->id = ++self::$count;
        $this->ascent = $sources[0]->ascent;
        $this->descent = $sources[0]->descent;
        $this->lineGap = $sources[0]->lineGap;
        $this->xHeight = $sources[0]->xHeight;
        $this->averageWidth = $sources[0]->averageWidth;
        $this->maximumWidth = $sources[0]->maximumWidth;
        $this->hasOpticalSizes = $sources[0]->hasAxis('opsz');
    }

    public static function fromFile(OpenTypeFile $file, int $weight): Font
    {
        return new self([$file->instance(['wght' => (float) $weight])], $weight, true);
    }

    /** @param array<string,mixed> $style */
    public static function pick(array $style): Font
    {
        $key = "{$style['font-family']}|{$style['font-weight']}|{$style['font-style']}|" . ($style['font-families'] ?? '');
        if (isset($style['font-stretch']) || isset($style['font-variation-settings']) || isset($style['font-kerning']) || isset($style['font-optical-sizing'])) {
            $key .= '|' . ($style['font-stretch'] ?? '') . '|' . ($style['font-variation-settings'] ?? '') . '|' . ($style['font-kerning'] ?? '') . '|' . ($style['font-optical-sizing'] ?? '');
        }
        $font = self::$loaded[$key] ??= self::match(FontRequest::fromStyle($style));

        return $font->hasOpticalSizes ? self::$loaded["$key|{$style['font-size']}"] ??= self::match(FontRequest::fromStyle($style)) : $font;
    }

    public static function numericWeight(string $weight): int
    {
        return match ($weight) {
            'bold', 'bolder' => 700,
            'normal', 'lighter' => self::NORMAL_WEIGHT,
            default => (int) $weight ?: self::NORMAL_WEIGHT,
        };
    }

    private static function match(FontRequest $request): Font
    {
        $faces = [];
        foreach (explode(',', $request->families) as $family) {
            $faces = [...$faces, ...self::facesOf($family, $request)];
            if ($faces !== [] && $faces[0]->file->hasGlyph(self::SPACE)) {
                break;
            }
        }
        $isComplete = $faces !== [] && !WebFontRegistry::has($family);
        $faces = $isComplete ? $faces : [...$faces, self::installedAmong($request)];
        $traits = $faces[0]->traits;

        return new self(
            array_map(static fn(WebFace $face) => $face->file->instance($request->axisValues($face->traits)), $faces),
            $request->weight,
            $request->isKerned,
            $request->isBolderThan($traits) && !$faces[0]->file->hasAxis('wght'),
            $request->isItalic && !$traits->isItalic,
        );
    }

    /** @return list<WebFace> */
    private static function facesOf(string $family, FontRequest $request): array
    {
        $faces = WebFontRegistry::select($family, $request);
        if ($faces === []) {
            $installed = InstalledFonts::find($family, $request->weight, $request->isItalic);

            return $installed === null ? [] : [$installed];
        }
        if (count($faces) > 1) {
            $order = array_map(static fn(WebFace $face) => [!$face->file->hasGlyph(self::SPACE), $request->distanceTo($face->file)], $faces);
            array_multisort($order, array_keys($faces), $faces);
        }

        return $faces;
    }

    private static function installedAmong(FontRequest $request): WebFace
    {
        foreach (explode(',', $request->families) as $family) {
            $face = InstalledFonts::find($family, $request->weight, $request->isItalic);
            if ($face !== null) {
                return $face;
            }
        }

        return InstalledFonts::standard($request->weight, $request->isItalic);
    }

    public static function get(string $family, bool $bold = false, bool $italic = false): Font
    {
        return self::pick(['font-family' => $family, 'font-weight' => $bold ? '700' : '400', 'font-style' => $italic ? 'italic' : 'normal']);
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

        return (EmojiClusters::mayBeIn($text) ? EmojiClusters::split($text) : null) ?? self::plainChars($text);
    }

    /** @return list<int> */
    public static function plainChars(string $text): array
    {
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
        return ($this->advances[$codepoint] ??= self::isInvisible($codepoint) ? 0.0 : $this->loadAdvance($codepoint)) * $size;
    }

    private function loadAdvance(int $codepoint): float
    {
        $emoji = EmojiClusters::glyph($codepoint);

        return $emoji === null ? $this->source($codepoint)->advance($codepoint) : EmojiFont::installed()->advance($emoji);
    }

    public function kerning(int $left, int $right, float $size): float
    {
        return $this->isKerned ? ($this->pairs[$left * self::PAIR_FACTOR + $right] ?? $this->loadPair($left, $right)) * $size : 0.0;
    }

    /** @return array{array<string,float>,array<string,float>} kerning of a space after and before each letter that has any, for a size of one pixel */
    public function spaceKerning(): array
    {
        return $this->spaceKerning ??= $this->isKerned ? [
            $this->letterKerning(fn(int $letter) => $this->loadPair($letter, self::SPACE)),
            $this->letterKerning(fn(int $letter) => $this->loadPair(self::SPACE, $letter)),
        ] : [[], []];
    }

    /**
     * @param Closure(int): float $kerningOf
     * @return array<string,float>
     */
    private function letterKerning(Closure $kerningOf): array
    {
        $kerning = [];
        for ($letter = self::SPACE + 1; $letter < self::FIRST_MULTIBYTE; $letter++) {
            $kerning[chr($letter)] = $kerningOf($letter);
        }

        return array_filter($kerning);
    }

    private function loadPair(int $left, int $right): float
    {
        if (count($this->pairs) >= self::MAX_CACHED_PAIRS) {
            $this->pairs = [];
        }
        $source = $this->source($left);

        return $this->pairs[$left * self::PAIR_FACTOR + $right] = $source === $this->source($right) ? $source->kerning($left, $right) : 0.0;
    }

    public function width(string $text, float $size): float
    {
        return ($this->widths[$text] ?? $this->measure($text)) * $size;
    }

    private function measure(string $text): float
    {
        $width = 0.0;
        $previous = 0;
        foreach (self::chars($text) as $codepoint) {
            $width += $this->steps[$previous + $codepoint] ?? $this->loadStep($previous, $codepoint);
            $previous = $codepoint * self::PAIR_FACTOR;
        }
        if (count($this->widths) > self::MAX_CACHED_WIDTHS) {
            $this->widths = [];
        }

        return $this->widths[$text] = $width;
    }

    private function loadStep(int $previous, int $codepoint): float
    {
        if (count($this->steps) >= self::MAX_CACHED_PAIRS) {
            $this->steps = [];
        }
        $kerning = $previous === 0 ? 0.0 : $this->kerning(intdiv($previous, self::PAIR_FACTOR), $codepoint, 1.0);

        return $this->steps[$previous + $codepoint] = $this->advance($codepoint, 1.0) + $kerning;
    }

    private function source(int $codepoint): OpenTypeFile
    {
        foreach ($this->sources as $source) {
            if ($source->hasGlyph($codepoint)) {
                return $source;
            }
        }

        return FontFallback::find($codepoint)?->instance(['wght' => (float) $this->weight]) ?? $this->sources[0];
    }

    /**
     * @param float $shift fraction of a pixel to the right
     * @return array{int,int,array<int,array<int,int>>}
     */
    public function glyph(int $codepoint, float $size, float $shift = 0.0): array
    {
        return $this->glyphs["$codepoint:$size:$shift"] ??= $this->rasterize($codepoint, $size, $shift);
    }

    /** @return array{int,int,array<int,array<int,int>>} */
    private function rasterize(int $codepoint, float $size, float $shift): array
    {
        if (count($this->glyphs) >= self::MAX_CACHED_GLYPHS) {
            $this->glyphs = $this->outlines = [];
        }
        if (self::isInvisible($codepoint) || EmojiClusters::glyph($codepoint) !== null) {
            return [0, 0, []];
        }
        $source = $this->source($codepoint);
        $variant = $source->identity . (int) $this->isSlanted . (int) $this->isEmboldened;

        return GlyphStore::glyph($variant, $size, "$codepoint:$shift", fn() => $this->drawGlyph($source, $codepoint, $size, $shift));
    }

    /** @return array{int,int,array<int,array<int,int>>} */
    private function drawGlyph(OpenTypeFile $source, int $codepoint, float $size, float $shift): array
    {
        $glyph = GlyphRasterizer::rasterize($this->outlines["$codepoint:$size"] ??= $this->outline($source, $codepoint, $size), $shift);

        return $this->isEmboldened ? self::embolden($glyph, (int) (self::FULL_COVERAGE * min(1, $size * self::EMBOLDENING))) : $glyph;
    }

    /** @return list<list<array{float,float,bool}>> outline of a glyph for a font size of one, y up */
    public function contours(int $codepoint): array
    {
        if (self::isInvisible($codepoint) || EmojiClusters::glyph($codepoint) !== null) {
            return [];
        }
        $source = $this->source($codepoint);
        $unit = 1 / $source->unitsPerEm;
        $slant = $this->isSlanted ? self::OBLIQUE_SLANT : 0.0;

        return array_map(
            static fn(array $contour) => array_map(static fn(array $point) => [($point[0] + $point[1] * $slant) * $unit, $point[1] * $unit, $point[2]], $contour),
            $source->contours($codepoint),
        );
    }

    /** @return list<array{float,float,float,float}> */
    private function outline(OpenTypeFile $source, int $codepoint, float $size): array
    {
        $contours = $source->hintedContours($codepoint, $size);
        if ($this->isSlanted) {
            $contours = array_map(static fn(array $contour) => array_map(static fn(array $point) => [$point[0] + $point[1] * self::OBLIQUE_SLANT, $point[1], $point[2]], $contour), $contours);
        }

        return GlyphFlattener::flatten($contours, $size, $source->unitsPerEm);
    }

    /**
     * @param array{int,int,array<int,array<int,int>>} $glyph
     * @return array{int,int,array<int,array<int,int>>}
     */
    private static function embolden(array $glyph, int $share): array
    {
        foreach ($glyph[2] as $y => $row) {
            $thick = $row;
            foreach ($row as $x => $coverage) {
                $thick[$x + 1] = min(self::FULL_COVERAGE, ($thick[$x + 1] ?? 0) + ($coverage * $share >> 8));
            }
            ksort($thick);
            $glyph[2][$y] = $thick;
        }

        return $glyph;
    }
}
