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
    private const INTERLACE_PASSES = [[0, 0, 8, 8], [4, 0, 8, 8], [0, 4, 4, 8], [2, 0, 4, 4], [0, 2, 2, 4], [1, 0, 2, 2], [0, 1, 1, 2]];
    private const INFLATE_MARGIN = 1024;
    private const PALETTE_SIZE = 256;
    private const OPAQUE = "\xff";

    private string $pixels;
    /** @var list<string> */
    private readonly array $colors;
    private readonly ?string $transparentColor;

    /** @param array<string,string> $chunks */
    private function __construct(private readonly PngHeader $header, array $chunks)
    {
        $size = array_sum(array_map(static fn(PngHeader $pass) => ($pass->stride + 1) * $pass->height, $this->passes()));
        $this->pixels = self::inflate($chunks['IDAT'], $size);
        $this->colors = match ($header->colorType) {
            PngColorType::Palette => self::paletteColors($chunks['PLTE'], $chunks['tRNS']),
            PngColorType::Grayscale => self::grayColors((1 << min(8, $header->bitDepth)) - 1, self::sampleBytes($chunks['tRNS'], $header->bitDepth)),
            default => [],
        };
        $isKeyed = $header->colorType === PngColorType::Rgb && strlen($chunks['tRNS']) >= 6;
        $this->transparentColor = $isKeyed ? self::sampleBytes($chunks['tRNS'], $header->bitDepth) : null;
    }

    private static function sampleBytes(string $samples, int $bitDepth): string
    {
        return implode('', array_map(static fn(string $sample) => $sample[$bitDepth === 16 ? 0 : 1] ?? "\0", $samples === '' ? [] : str_split($samples, 2)));
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} */
    public static function decode(string $data): array
    {
        if (!str_starts_with($data, Png::SIGNATURE)) {
            throw new RuntimeException('Corrupt PNG');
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
    private static function grayColors(int $maximum, string $transparentLevel): array
    {
        $colors = [];
        for ($level = 0; $level <= $maximum; $level++) {
            $opacity = $transparentLevel !== '' && $level === ord($transparentLevel) ? "\0" : self::OPAQUE;
            $colors[] = str_repeat(chr(intdiv($level * 255, $maximum)), 3) . $opacity;
        }

        return $colors;
    }

    /** @return array<int,PngHeader> */
    private function passes(): array
    {
        if (!$this->header->isInterlaced) {
            return [$this->header];
        }
        $passes = [];
        foreach (self::INTERLACE_PASSES as $index => [$left, $top, $columnStep, $rowStep]) {
            $width = intdiv($this->header->width - $left + $columnStep - 1, $columnStep);
            $height = intdiv($this->header->height - $top + $rowStep - 1, $rowStep);
            if ($width > 0 && $height > 0) {
                $passes[$index] = $this->header->withSize($width, $height);
            }
        }

        return $passes;
    }

    /** @return list<string> */
    private function rows(): array
    {
        $rows = $this->header->isInterlaced ? array_fill(0, $this->header->height, str_repeat("\0", 4 * $this->header->width)) : [];
        $offset = 0;
        foreach ($this->passes() as $index => $pass) {
            $passRows = $this->passRows($pass, $offset);
            $offset += ($pass->stride + 1) * $pass->height;
            $rows = $this->header->isInterlaced ? self::scatter($rows, $passRows, ...self::INTERLACE_PASSES[$index]) : $passRows;
        }

        return $rows;
    }

    /**
     * @param list<string> $rows
     * @param list<string> $passRows
     * @return list<string>
     */
    private static function scatter(array $rows, array $passRows, int $left, int $top, int $columnStep, int $rowStep): array
    {
        foreach ($passRows as $index => $passRow) {
            $y = $top + $index * $rowStep;
            $row = $rows[$y];
            for ($source = 0, $target = 4 * $left, $length = strlen($passRow); $source < $length; $source += 4, $target += 4 * $columnStep) {
                $row[$target] = $passRow[$source];
                $row[$target + 1] = $passRow[$source + 1];
                $row[$target + 2] = $passRow[$source + 2];
                $row[$target + 3] = $passRow[$source + 3];
            }
            $rows[$y] = $row;
        }

        return $rows;
    }

    /** @return list<string> */
    private function passRows(PngHeader $header, int $offset): array
    {
        $lineSize = $header->stride + 1;
        $padding = array_fill(0, $header->bytesPerPixel, 0);
        $previous = array_fill(0, $header->stride + $header->bytesPerPixel, 0);
        $samples = $header->withByteSamples();
        $rows = [];
        for ($y = 0; $y < $header->height; $y++, $offset += $lineSize) {
            $filter = ord($this->pixels[$offset]);
            $line = unpack('C*', substr($this->pixels, $offset + 1, $header->stride));
            $previous = match ($filter) {
                self::FILTER_NONE => [...$padding, ...$line],
                self::FILTER_SUB => self::undoSub($line, $padding),
                self::FILTER_UP => self::undoUp($line, $padding, $previous),
                self::FILTER_AVERAGE => self::undoAverage($line, $padding, $previous),
                default => self::undoPaeth($line, $padding, $previous),
            };
            $rows[] = $this->toRgba($samples, $header->bitDepth === 16 ? self::highBytes($previous) : $previous);
        }

        return $rows;
    }

    /**
     * @param list<int> $line
     * @return list<int>
     */
    private static function highBytes(array $line): array
    {
        $bytes = [];
        for ($index = 0, $count = count($line); $index < $count; $index += 2) {
            $bytes[] = $line[$index];
        }

        return $bytes;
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
    private function toRgba(PngHeader $header, array $line): string
    {
        return match ($header->colorType) {
            PngColorType::Palette, PngColorType::Grayscale => $this->indexedToRgba($header, $line),
            PngColorType::Rgb => $this->rgbToRgba($header, $line),
            PngColorType::GrayscaleAlpha => $this->grayAlphaToRgba($header, $line),
            PngColorType::Rgba => pack('C*', ...array_slice($line, $header->bytesPerPixel)),
        };
    }

    private function indexedToRgba(PngHeader $header, array $line): string
    {
        $colors = $this->colors;
        $bitDepth = $header->bitDepth;
        $firstByte = $header->bytesPerPixel;
        $mask = (1 << $bitDepth) - 1;
        $rgba = '';
        for ($bit = 0, $end = $header->width * $bitDepth; $bit < $end; $bit += $bitDepth) {
            $rgba .= $colors[$line[$firstByte + ($bit >> 3)] >> (8 - $bitDepth - ($bit & 7)) & $mask];
        }

        return $rgba;
    }

    private function rgbToRgba(PngHeader $header, array $line): string
    {
        $rgba = '';
        for ($index = 3, $end = $header->stride + 3; $index < $end; $index += 3) {
            $rgba .= chr($line[$index]) . chr($line[$index + 1]) . chr($line[$index + 2]) . self::OPAQUE;
        }
        if ($this->transparentColor !== null) {
            $pixels = array_map(fn(string $pixel) => str_starts_with($pixel, $this->transparentColor) ? "\0\0\0\0" : $pixel, str_split($rgba, 4));
            $rgba = implode('', $pixels);
        }

        return $rgba;
    }

    private function grayAlphaToRgba(PngHeader $header, array $line): string
    {
        $rgba = '';
        for ($index = 2, $end = $header->stride + 2; $index < $end; $index += 2) {
            $rgba .= str_repeat(chr($line[$index]), 3) . chr($line[$index + 1]);
        }

        return $rgba;
    }
}
