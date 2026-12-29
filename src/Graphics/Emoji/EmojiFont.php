<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\FontLibrary;
use Phpromium\Graphics\LayerPixels;
use Phpromium\Graphics\OpenTypeFile;
use Phpromium\Graphics\Shaping\Ligatures;
use RuntimeException;

final class EmojiFont
{
    private const FILES = ['Noto-COLRv1', 'NotoColorEmoji', 'TwemojiMozilla', 'Twemoji'];
    private const VARIATION_SELECTOR = 0xfe0f;
    private const MARGIN = 1;
    private const MAX_CACHED_IMAGES = 1000;
    private const MAX_SIZE = 512.0;

    private static ?self $installed = null;
    private static bool $hasSearched = false;

    private readonly ColorGlyphPainter $painter;
    private readonly ?Ligatures $sequences;
    /** @var array<string,array{int,int,LayerPixels}> */
    private array $images = [];

    private function __construct(private readonly OpenTypeFile $file, private readonly ColorTable $table)
    {
        $this->painter = new ColorGlyphPainter($table, $file->glyphContours(...));
        $substitutions = $file->table('GSUB');
        $this->sequences = $substitutions === null ? null : new Ligatures($substitutions, 'ccmp');
    }

    public static function installed(): ?self
    {
        if (!self::$hasSearched) {
            self::$hasSearched = true;
            self::$installed = self::search();
        }

        return self::$installed;
    }

    private static function search(): ?self
    {
        foreach (self::FILES as $name) {
            $path = FontLibrary::find($name);
            try {
                $file = $path === null ? null : FontLibrary::load($path);
            } catch (RuntimeException) {
                continue;
            }
            $colors = $file?->table('COLR');
            $palettes = $file?->table('CPAL');
            if ($colors !== null && $palettes !== null) {
                return new self($file, new ColorTable($colors, $palettes));
            }
        }

        return null;
    }

    /** @param list<int> $codepoints of one emoji */
    public function glyphOf(array $codepoints): ?int
    {
        $plain = array_values(array_filter($codepoints, static fn(int $codepoint) => $codepoint !== self::VARIATION_SELECTOR));
        foreach ([$codepoints, $plain] as $candidate) {
            $glyphs = array_map($this->file->glyphIndex(...), $candidate);
            $glyphs = count($glyphs) > 1 && $this->sequences !== null ? $this->sequences->apply($glyphs) : $glyphs;
            if (count($glyphs) === 1 && $this->table->has($glyphs[0])) {
                return $glyphs[0];
            }
        }

        return null;
    }

    public function advance(int $glyph): float
    {
        return $this->file->glyphAdvance($glyph);
    }

    /** @return array{int,int,LayerPixels} offsets from the baseline position and the picture */
    public function image(int $glyph, float $size, float $opacity): array
    {
        $size = min(self::MAX_SIZE, $size);
        $key = "$glyph:$size:$opacity";
        if (!isset($this->images[$key])) {
            if (count($this->images) >= self::MAX_CACHED_IMAGES) {
                $this->images = [];
            }
            $this->images[$key] = $this->render($glyph, $size, $opacity);
        }

        return $this->images[$key];
    }

    /** @return array{int,int,LayerPixels} */
    private function render(int $glyph, float $size, float $opacity): array
    {
        $ascent = (int) ceil($this->file->ascent * $size) + self::MARGIN;
        $height = $ascent + (int) ceil($this->file->descent * $size) + self::MARGIN;
        $width = (int) ceil($this->advance($glyph) * $size) + 2 * self::MARGIN;
        $scale = $size / $this->file->unitsPerEm;
        $surface = $this->painter->paint($glyph, new AffineTransform($scale, 0.0, 0.0, -$scale, self::MARGIN, $ascent), $width, $height);

        return [-self::MARGIN, -$ascent, $surface->toPixels($opacity)];
    }
}
