<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

use RuntimeException;

final class Frame
{
    private const MAX_PIXELS = 24_000_000;
    private const MAX_SAMPLING = 4;
    private const BLOCK_SIZE = 8;

    public readonly int $maxHorizontalSampling;
    public readonly int $maxVerticalSampling;
    public readonly int $mcusPerLine;
    public readonly int $mcuRows;

    /** @param list<Component> $components */
    private function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly array $components,
        public readonly bool $isProgressive,
    ) {
        $this->maxHorizontalSampling = max(array_map(static fn(Component $component) => $component->horizontalSampling, $components));
        $this->maxVerticalSampling = max(array_map(static fn(Component $component) => $component->verticalSampling, $components));
        $this->mcusPerLine = self::divideUp($width, self::BLOCK_SIZE * $this->maxHorizontalSampling);
        $this->mcuRows = self::divideUp($height, self::BLOCK_SIZE * $this->maxVerticalSampling);
        foreach ($components as $component) {
            $component->blocksPerLine = self::divideUp($width * $component->horizontalSampling, self::BLOCK_SIZE * $this->maxHorizontalSampling);
            $component->blocksPerColumn = self::divideUp($height * $component->verticalSampling, self::BLOCK_SIZE * $this->maxVerticalSampling);
            $component->storedBlocksPerLine = $this->mcusPerLine * $component->horizontalSampling;
        }
    }

    public static function parse(string $content, bool $isProgressive): self
    {
        if (strlen($content) < 6) {
            throw new RuntimeException('Corrupt JPEG');
        }
        ['precision' => $precision, 'height' => $height, 'width' => $width, 'count' => $count] = unpack('Cprecision/nheight/nwidth/Ccount', $content);
        if ($precision !== 8 || $width * $height === 0 || $width * $height > self::MAX_PIXELS || !in_array($count, [1, 3, 4], true) || strlen($content) < 6 + 3 * $count) {
            throw new RuntimeException('Unsupported JPEG');
        }
        $components = [];
        for ($index = 0; $index < $count; $index++) {
            $components[] = self::parseComponent(substr($content, 6 + 3 * $index, 3), $count === 1);
        }

        return new self($width, $height, $components, $isProgressive);
    }

    private static function parseComponent(string $content, bool $isAlone): Component
    {
        ['id' => $id, 'sampling' => $sampling, 'table' => $table] = unpack('Cid/Csampling/Ctable', $content);
        $horizontal = $isAlone ? 1 : $sampling >> 4;
        $vertical = $isAlone ? 1 : $sampling & 15;
        if ($horizontal < 1 || $vertical < 1 || $horizontal > self::MAX_SAMPLING || $vertical > self::MAX_SAMPLING) {
            throw new RuntimeException('Corrupt JPEG');
        }

        return new Component($id, $horizontal, $vertical, $table);
    }

    private static function divideUp(int $value, int $divisor): int
    {
        return intdiv($value + $divisor - 1, $divisor);
    }
}
