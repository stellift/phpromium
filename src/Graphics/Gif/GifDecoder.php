<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Gif;

use Phpromium\Graphics\DecodedImage;
use RuntimeException;

final class GifDecoder
{
    public const SIGNATURE = 'GIF8';
    private const MAX_PIXELS = 24_000_000;
    private const HEADER_SIZE = 13;
    private const DESCRIPTOR_SIZE = 10;
    private const EXTENSION = "\x21";
    private const GRAPHIC_CONTROL = "\xf9";
    private const IMAGE = "\x2c";
    private const TRANSPARENT = "\0\0\0\0";
    private const OPAQUE = "\xff";
    private const INTERLACE_PASSES = [[0, 8], [4, 8], [2, 4], [1, 2]];

    private readonly int $width;
    private readonly int $height;
    /** @var list<string> */
    private readonly array $globalColors;
    private int $offset = self::HEADER_SIZE;
    private ?int $transparentIndex = null;

    private function __construct(private readonly string $data)
    {
        if (strlen($data) < self::HEADER_SIZE) {
            throw new RuntimeException('Corrupt GIF');
        }
        ['width' => $this->width, 'height' => $this->height, 'flags' => $flags] = unpack('vwidth/vheight/Cflags', $data, 6);
        if ($this->width * $this->height === 0 || $this->width * $this->height > self::MAX_PIXELS) {
            throw new RuntimeException('Unsupported GIF');
        }
        $this->globalColors = $this->readColors($flags);
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int} */
    public static function decode(string $data): array
    {
        return (new self($data))->firstFrame();
    }

    /** @return list<string> */
    private function readColors(int $flags): array
    {
        if (($flags & 0x80) === 0) {
            return [];
        }
        $size = 3 * (2 << ($flags & 7));
        $colors = str_split(str_pad(substr($this->data, $this->offset, $size), $size, "\0"), 3);
        $this->offset += $size;

        return array_map(static fn(string $color) => $color . self::OPAQUE, $colors);
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int} */
    private function firstFrame(): array
    {
        while ($this->offset + self::DESCRIPTOR_SIZE < strlen($this->data)) {
            $introducer = $this->data[$this->offset];
            if ($introducer === self::IMAGE) {
                return $this->readFrame();
            }
            if ($introducer !== self::EXTENSION) {
                break;
            }
            $isGraphicControl = $this->data[$this->offset + 1] === self::GRAPHIC_CONTROL;
            $this->offset += 2;
            $content = $this->readSubBlocks();
            if ($isGraphicControl && strlen($content) >= 4) {
                $this->transparentIndex = ord($content[0]) & 1 ? ord($content[3]) : null;
            }
        }
        throw new RuntimeException('Corrupt GIF');
    }

    private function readSubBlocks(): string
    {
        $content = '';
        while (($size = ord($this->data[$this->offset] ?? "\0")) !== 0) {
            $content .= substr($this->data, $this->offset + 1, $size);
            $this->offset += 1 + $size;
        }
        $this->offset++;

        return $content;
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int} */
    private function readFrame(): array
    {
        ['left' => $left, 'top' => $top, 'width' => $width, 'height' => $height, 'flags' => $flags]
            = unpack('vleft/vtop/vwidth/vheight/Cflags', $this->data, $this->offset + 1);
        $this->offset += self::DESCRIPTOR_SIZE;
        $colors = $this->readColors($flags) ?: $this->globalColors;
        if ($width * $height === 0 || $width * $height > self::MAX_PIXELS) {
            throw new RuntimeException('Unsupported GIF');
        }
        $minimumCodeSize = max(1, min(8, ord($this->data[$this->offset++] ?? "\0")));
        $indices = LzwDecoder::decode($this->readSubBlocks(), $minimumCodeSize, $width * $height);
        $rows = self::colorize($indices, $width, $height, $this->palette($colors));
        if ($flags & 0x40) {
            $rows = self::deinterlace($rows);
        }
        $coversScreen = $left === 0 && $top === 0 && $width >= $this->width && $height >= $this->height;
        $hasAlpha = $this->transparentIndex !== null || !$coversScreen || strlen($indices) < $width * $height;

        return DecodedImage::create($this->placeOnScreen($rows, $left, $top, $width), $hasAlpha);
    }

    /**
     * @param list<string> $colors
     * @return list<string>
     */
    private function palette(array $colors): array
    {
        $palette = array_pad($colors, 256, "\0\0\0" . self::OPAQUE);
        if ($this->transparentIndex !== null) {
            $palette[$this->transparentIndex] = self::TRANSPARENT;
        }

        return $palette;
    }

    /**
     * @param list<string> $palette
     * @return list<string>
     */
    private static function colorize(string $indices, int $width, int $height, array $palette): array
    {
        $rows = [];
        for ($y = 0; $y < $height; $y++) {
            $row = '';
            $line = substr($indices, $y * $width, $width);
            for ($x = 0, $length = strlen($line); $x < $length; $x++) {
                $row .= $palette[ord($line[$x])];
            }
            $rows[] = str_pad($row, 4 * $width, self::TRANSPARENT);
        }

        return $rows;
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private static function deinterlace(array $rows): array
    {
        $ordered = $rows;
        $source = 0;
        foreach (self::INTERLACE_PASSES as [$start, $step]) {
            for ($y = $start; $y < count($rows); $y += $step) {
                $ordered[$y] = $rows[$source++];
            }
        }

        return $ordered;
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private function placeOnScreen(array $rows, int $left, int $top, int $width): array
    {
        if ($left === 0 && $top === 0 && $width === $this->width && count($rows) === $this->height) {
            return $rows;
        }
        $screen = [];
        $before = str_repeat(self::TRANSPARENT, $left);
        for ($y = 0; $y < $this->height; $y++) {
            $row = isset($rows[$y - $top]) ? $before . $rows[$y - $top] : '';
            $screen[] = substr(str_pad($row, 4 * $this->width, self::TRANSPARENT), 0, 4 * $this->width);
        }

        return $screen;
    }
}
