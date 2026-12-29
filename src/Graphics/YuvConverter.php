<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class YuvConverter
{
    private const OPAQUE = 0xff000000;
    private const HEADROOM = 320;
    private const TABLE_SIZE = 2 * self::HEADROOM + 256;

    private static ?self $fullRange = null;
    private static ?self $videoRange = null;

    /** @var list<int> */
    private array $lumaLevels = [];
    /** @var list<int> */
    private array $redOffsets = [];
    /** @var list<int> */
    private array $blueOffsets = [];
    /** @var list<float> */
    private array $greenFromBlue = [];
    /** @var list<float> */
    private array $greenFromRed = [];
    /** @var list<int> */
    private array $redBits = [];
    /** @var list<int> */
    private array $greenBits = [];
    /** @var list<int> */
    private array $blueBits = [];

    private function __construct(int $black, float $lumaScale, float $chromaScale)
    {
        for ($value = 0; $value < 256; $value++) {
            $chroma = ($value - 128) * $chromaScale;
            $this->lumaLevels[] = (int) round(($value - $black) * $lumaScale);
            $this->redOffsets[] = self::HEADROOM + (int) round(1.402 * $chroma);
            $this->blueOffsets[] = self::HEADROOM + (int) round(1.772 * $chroma);
            $this->greenFromBlue[] = self::HEADROOM + 0.5 - 0.344136 * $chroma;
            $this->greenFromRed[] = -0.714136 * $chroma;
        }
        for ($index = 0; $index < self::TABLE_SIZE; $index++) {
            $level = max(0, min(255, $index - self::HEADROOM));
            $this->redBits[] = self::OPAQUE | $level;
            $this->greenBits[] = $level << 8;
            $this->blueBits[] = $level << 16;
        }
    }

    public static function fullRange(): self
    {
        return self::$fullRange ??= new self(0, 1.0, 1.0);
    }

    public static function videoRange(): self
    {
        return self::$videoRange ??= new self(16, 255 / 219, 255 / 224);
    }

    public function convert(SampleRow $luma, SampleRow $blue, SampleRow $red, int $width): string
    {
        $lumaLevels = $this->lumaLevels;
        $redOffsets = $this->redOffsets;
        $blueOffsets = $this->blueOffsets;
        $greenFromBlue = $this->greenFromBlue;
        $greenFromRed = $this->greenFromRed;
        $redBits = $this->redBits;
        $greenBits = $this->greenBits;
        $blueBits = $this->blueBits;
        $lumaSamples = $luma->samples;
        $lumaOffset = $luma->offset;
        $lumaShift = $luma->shift;
        $blueSamples = $blue->samples;
        $blueOffset = $blue->offset;
        $redSamples = $red->samples;
        $redOffset = $red->offset;
        $redShift = $red->shift;
        $step = 1 << $blue->shift;
        $pixels = [];
        for ($x = 0; $x < $width; $x += $step) {
            $chromaBlue = $blueSamples[$blueOffset++];
            $chromaRed = $redSamples[$redOffset + ($x >> $redShift)];
            $redBase = $redOffsets[$chromaRed];
            $greenBase = (int) ($greenFromBlue[$chromaBlue] + $greenFromRed[$chromaRed]);
            $blueBase = $blueOffsets[$chromaBlue];
            for ($column = $x, $end = min($width, $x + $step); $column < $end; $column++) {
                $level = $lumaLevels[$lumaSamples[$lumaOffset + ($column >> $lumaShift)]];
                $pixels[] = $redBits[$level + $redBase] | $greenBits[$level + $greenBase] | $blueBits[$level + $blueBase];
            }
        }

        return pack('V*', ...$pixels);
    }
}
