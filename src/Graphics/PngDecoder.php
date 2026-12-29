<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use RuntimeException;

final class PngDecoder
{
    private const FILTER_NONE = 0;
    private const FILTER_SUB = 1;
    private const FILTER_UP = 2;
    private const FILTER_AVERAGE = 3;
    private const INFLATE_MARGIN = 1024;
    private const PALETTE_SIZE = 256;
    private const OPAQUE = "\xff";

    private readonly string $pixels;
    /** @var list<string> */
    private readonly array $colors;

    /** @param array<string,string> $chunks */
    private function __construct(private readonly PngHeader $header, array $chunks)
    {
        $this->pixels = self::inflate($chunks['IDAT'], ($header->stride + 1) * $header->height);
        $this->colors = match ($header->colorType) {
            PngColorType::Palette => self::paletteColors($chunks['PLTE'], $chunks['tRNS']),
            PngColorType::Grayscale => self::grayColors((1 << $header->bitDepth) - 1),
            default => [],
        };
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} */
    public static function decode(string $data): array
    {
        if (!str_starts_with($data, Png::SIGNATURE)) {
            throw new RuntimeException('Only PNG is supported for now');
        }
        $chunks = self::readChunks($data);
        $header = PngHeader::parse($chunks['IHDR']);

        return [
            'w' => $header->width,
            'h' => $header->height,
            'rows' => (new self($header, $chunks))->rows(),
            'alpha' => $header->colorType->hasAlpha() || $chunks['tRNS'] !== '',
        ];
    }

    /** @return array<string,string> */
    private static function readChunks(string $data): array
    {
        $chunks = ['IHDR' => '', 'PLTE' => '', 'tRNS' => '', 'IDAT' => ''];
        $offset = strlen(Png::SIGNATURE);
        while ($offset + 8 <= strlen($data)) {
            ['length' => $length, 'type' => $type] = unpack('Nlength/a4type', $data, $offset);
            $content = substr($data, $offset + 8, $length);
            $offset += 12 + $length;
            if ($type === 'IEND') {
                break;
            }
            if ($type === 'IDAT') {
                $chunks['IDAT'] .= $content;
            } elseif (isset($chunks[$type])) {
                $chunks[$type] = $content;
            }
        }

        return $chunks;
    }

    /** @return list<string> */
    private static function paletteColors(string $palette, string $transparency): array
    {
        $colors = [];
        for ($index = 0; $index < self::PALETTE_SIZE; $index++) {
            $colors[] = str_pad(substr($palette, 3 * $index, 3), 3, "\0") . ($transparency[$index] ?? self::OPAQUE);
        }

        return $colors;
    }

    /** @return list<string> */
    private static function grayColors(int $maximum): array
    {
        $colors = [];
        for ($level = 0; $level <= $maximum; $level++) {
            $colors[] = str_repeat(chr(intdiv($level * 255, $maximum)), 3) . self::OPAQUE;
        }

        return $colors;
    }

    /** @return list<string> */
    private function rows(): array
    {
        $lineSize = $this->header->stride + 1;
        $padding = array_fill(0, $this->header->bytesPerPixel, 0);
        $previous = array_fill(0, $this->header->stride + $this->header->bytesPerPixel, 0);
        $rows = [];
        for ($y = 0; $y < $this->header->height; $y++) {
            $filter = ord($this->pixels[$y * $lineSize]);
            $line = unpack('C*', substr($this->pixels, $y * $lineSize + 1, $this->header->stride));
            $previous = match ($filter) {
                self::FILTER_NONE => [...$padding, ...$line],
                self::FILTER_SUB => self::undoSub($line, $padding),
                self::FILTER_UP => self::undoUp($line, $padding, $previous),
                self::FILTER_AVERAGE => self::undoAverage($line, $padding, $previous),
                default => self::undoPaeth($line, $padding, $previous),
            };
            $rows[] = $this->toRgba($previous);
        }

        return $rows;
    }

    private static function inflate(string $data, int $size): string
    {
        $pixels = @zlib_decode($data, $size + self::INFLATE_MARGIN);
        if ($pixels === false || strlen($pixels) < $size) {
            throw new RuntimeException('Corrupt PNG');
        }

        return $pixels;
    }

    private static function undoSub(array $line, array $current): array
    {
        $index = 0;
        foreach ($line as $byte) {
            $current[] = ($byte + $current[$index++]) & 0xff;
        }

        return $current;
    }

    private static function undoUp(array $line, array $current, array $previous): array
    {
        $index = count($current);
        foreach ($line as $byte) {
            $current[] = ($byte + $previous[$index++]) & 0xff;
        }

        return $current;
    }

    private static function undoAverage(array $line, array $current, array $previous): array
    {
        $bytesPerPixel = count($current);
        $index = 0;
        foreach ($line as $byte) {
            $current[] = ($byte + (($current[$index] + $previous[$index + $bytesPerPixel]) >> 1)) & 0xff;
            $index++;
        }

        return $current;
    }

    private static function undoPaeth(array $line, array $current, array $previous): array
    {
        $bytesPerPixel = count($current);
        $index = 0;
        foreach ($line as $byte) {
            $left = $current[$index];
            $up = $previous[$index + $bytesPerPixel];
            $upLeft = $previous[$index++];
            $leftDistance = abs($up - $upLeft);
            $upDistance = abs($left - $upLeft);
            $upLeftDistance = abs($left + $up - 2 * $upLeft);
            $predictor = $leftDistance <= $upDistance && $leftDistance <= $upLeftDistance
                ? $left
                : ($upDistance <= $upLeftDistance ? $up : $upLeft);
            $current[] = ($byte + $predictor) & 0xff;
        }

        return $current;
    }

    /** @param list<int> $line */
    private function toRgba(array $line): string
    {
        return match ($this->header->colorType) {
            PngColorType::Palette, PngColorType::Grayscale => $this->indexedToRgba($line),
            PngColorType::Rgb => $this->rgbToRgba($line),
            PngColorType::GrayscaleAlpha => $this->grayAlphaToRgba($line),
            PngColorType::Rgba => pack('C*', ...array_slice($line, $this->header->bytesPerPixel)),
        };
    }

    private function indexedToRgba(array $line): string
    {
        $colors = $this->colors;
        $bitDepth = $this->header->bitDepth;
        $firstByte = $this->header->bytesPerPixel;
        $mask = (1 << $bitDepth) - 1;
        $rgba = '';
        for ($bit = 0, $end = $this->header->width * $bitDepth; $bit < $end; $bit += $bitDepth) {
            $rgba .= $colors[$line[$firstByte + ($bit >> 3)] >> (8 - $bitDepth - ($bit & 7)) & $mask];
        }

        return $rgba;
    }

    private function rgbToRgba(array $line): string
    {
        $rgba = '';
        for ($index = 3, $end = $this->header->stride + 3; $index < $end; $index += 3) {
            $rgba .= chr($line[$index]) . chr($line[$index + 1]) . chr($line[$index + 2]) . self::OPAQUE;
        }

        return $rgba;
    }

    private function grayAlphaToRgba(array $line): string
    {
        $rgba = '';
        for ($index = 2, $end = $this->header->stride + 2; $index < $end; $index += 2) {
            $rgba .= str_repeat(chr($line[$index]), 3) . chr($line[$index + 1]);
        }

        return $rgba;
    }
}
