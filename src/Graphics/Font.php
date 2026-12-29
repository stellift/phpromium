<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class Font
{
    private const BOLD_WEIGHT = 600;
    private const MAX_CACHED_WIDTHS = 50000;
    private const UNSUPPORTED_CODEPOINT = 0x1fffd;

    /** @var array<string,Font> */
    private static array $loaded = [];

    public readonly float $ascent;
    public readonly float $descent;
    /** @var array<string,array{int,int,array<int,array<int,int>>}> */
    private array $glyphs = [];
    /** @var array<string,float> */
    private array $widths = [];
    /** @var array<int,float> */
    private array $advances = [];

    private function __construct(private readonly TrueTypeFile $file)
    {
        $this->ascent = $file->ascent;
        $this->descent = $file->descent;
    }

    /** @param array<string,mixed> $style */
    public static function pick(array $style): Font
    {
        $weight = $style['font-weight'];
        $isBold = $weight === 'bold' || $weight === 'bolder' || (int) $weight >= self::BOLD_WEIGHT;

        return self::get($style['font-family'], $isBold, $style['font-style'] !== 'normal');
    }

    public static function get(string $family, bool $bold = false, bool $italic = false): Font
    {
        $key = $family . ($bold ? 'b' : '') . ($italic ? 'i' : '');

        return self::$loaded[$key] ??= new self(new TrueTypeFile(FontLibrary::locate($family, $bold, $italic)));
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
            default => self::UNSUPPORTED_CODEPOINT,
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
        return ($this->advances[$codepoint] ??= self::isInvisible($codepoint) ? 0.0 : $this->file->advance($codepoint)) * $size;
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

    /** @return array{int,int,array<int,array<int,int>>} */
    public function glyph(int $codepoint, float $size): array
    {
        return $this->glyphs["$codepoint:$size"] ??= $this->rasterize($codepoint, $size);
    }

    private function rasterize(int $codepoint, float $size): array
    {
        $contours = self::isInvisible($codepoint) ? [] : $this->file->contours($codepoint);

        return GlyphRasterizer::rasterize($contours, $size, $this->file->unitsPerEm);
    }
}
