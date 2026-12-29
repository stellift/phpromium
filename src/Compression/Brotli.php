<?php

declare(strict_types=1);

namespace Phpromium\Compression;

use RuntimeException;

final class Brotli
{
    private const INSERT_CELLS = [0, 0, 0, 0, 8, 8, 0, 16, 8, 16, 16];
    private const COPY_CELLS = [0, 8, 0, 8, 0, 8, 16, 0, 16, 8, 16];
    private const INSERT_BASES = [0, 1, 2, 3, 4, 5, 6, 8, 10, 14, 18, 26, 34, 50, 66, 98, 130, 194, 322, 578, 1090, 2114, 6210, 22594];
    private const INSERT_EXTRA_BITS = [0, 0, 0, 0, 0, 0, 1, 1, 2, 2, 3, 3, 4, 4, 5, 5, 6, 7, 8, 9, 10, 12, 14, 24];
    private const COPY_BASES = [2, 3, 4, 5, 6, 7, 8, 9, 10, 12, 14, 18, 22, 30, 38, 54, 70, 102, 134, 198, 326, 582, 1094, 2118];
    private const COPY_EXTRA_BITS = [0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 2, 2, 3, 3, 4, 4, 5, 5, 6, 7, 8, 9, 10, 24];
    private const IMPLICIT_DISTANCE_COMMANDS = 128;
    private const RECENT_INDICES = [0, 1, 2, 3, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1];
    private const RECENT_ADJUSTMENTS = [0, 0, 0, 0, -1, 1, -2, 2, -3, 3, -1, 1, -2, 2, -3, 3];
    private const LITERAL_SYMBOLS = 256;
    private const COMMAND_SYMBOLS = 704;
    private const MAX_OUTPUT = 268435456;

    private readonly BitStream $bits;
    private readonly int $windowSize;
    private string $output = '';
    /** @var array{int,int,int,int} */
    private array $recentDistances = [4, 11, 15, 16];

    private function __construct(string $data)
    {
        $this->bits = new BitStream($data);
        $this->windowSize = (1 << $this->readWindowBits()) - 16;
    }

    public static function decode(string $data): string
    {
        $decoder = new self($data);
        while (!$decoder->readMetaBlock());

        return $decoder->output;
    }

    private function readWindowBits(): int
    {
        if ($this->bits->read(1) === 0) {
            return 16;
        }
        $large = $this->bits->read(3);
        if ($large !== 0) {
            return 17 + $large;
        }
        $small = $this->bits->read(3);

        return $small === 0 ? 17 : 8 + $small;
    }

    private function readMetaBlock(): bool
    {
        $bits = $this->bits;
        $isLast = $bits->read(1) === 1;
        if ($isLast && $bits->read(1) === 1) {
            return true;
        }
        $nibbles = $bits->read(2) + 4;
        if ($nibbles === 7) {
            $this->skipMetadata();
            return $isLast;
        }
        $length = $bits->read(4 * $nibbles) + 1;
        if (strlen($this->output) + $length > self::MAX_OUTPUT) {
            throw new RuntimeException('Brotli output too large');
        }
        if (!$isLast && $bits->read(1) === 1) {
            $bits->align();
            $this->output .= $bits->readBytes($length);
        } else {
            $this->readCompressed($length);
        }

        return $isLast;
    }

    private function skipMetadata(): void
    {
        $this->bits->read(1);
        $sizeBytes = $this->bits->read(2);
        $length = $sizeBytes === 0 ? 0 : $this->bits->read(8 * $sizeBytes) + 1;
        $this->bits->align();
        $this->bits->readBytes($length);
    }

    private function readCompressed(int $length): void
    {
        $bits = $this->bits;
        $literalBlocks = new BlockSwitcher($bits);
        $commandBlocks = new BlockSwitcher($bits);
        $distanceBlocks = new BlockSwitcher($bits);
        $postfixBits = $bits->read(2);
        $directCount = $bits->read(4) << $postfixBits;
        $contexts = [];
        for ($type = 0; $type < $literalBlocks->typeCount; $type++) {
            $contexts[] = LiteralContext::tables($bits->read(2));
        }
        $literalMap = ContextMap::read($bits, 64 * $literalBlocks->typeCount);
        $distanceMap = ContextMap::read($bits, 4 * $distanceBlocks->typeCount);
        $literalCodes = $this->readCodes($literalMap->treeCount, self::LITERAL_SYMBOLS);
        $commandCodes = $this->readCodes($commandBlocks->typeCount, self::COMMAND_SYMBOLS);
        $distanceCodes = $this->readCodes($distanceMap->treeCount, 16 + $directCount + (48 << $postfixBits));
        $literalTrees = $literalMap->trees;
        $end = strlen($this->output) + $length;
        $written = strlen($this->output);
        while ($written < $end) {
            if ($commandBlocks->remaining-- === 0) {
                $commandBlocks->advance();
                $commandBlocks->remaining--;
            }
            $command = $bits->decode($commandCodes[$commandBlocks->type]);
            $cell = $command >> 6;
            $insertCode = self::INSERT_CELLS[$cell] + ($command >> 3 & 7);
            $copyCode = self::COPY_CELLS[$cell] + ($command & 7);
            $insertLength = self::INSERT_BASES[$insertCode] + $bits->read(self::INSERT_EXTRA_BITS[$insertCode]);
            $copyLength = self::COPY_BASES[$copyCode] + $bits->read(self::COPY_EXTRA_BITS[$copyCode]);
            $last = $written > 0 ? ord($this->output[$written - 1]) : 0;
            $beforeLast = $written > 1 ? ord($this->output[$written - 2]) : 0;
            for ($index = 0; $index < $insertLength; $index++) {
                if ($literalBlocks->remaining-- === 0) {
                    $literalBlocks->advance();
                    $literalBlocks->remaining--;
                }
                $type = $literalBlocks->type;
                $literal = $bits->decode($literalCodes[$literalTrees[$type << 6 | $contexts[$type][0][$last] | $contexts[$type][1][$beforeLast]]]);
                $this->output .= chr($literal);
                $beforeLast = $last;
                $last = $literal;
            }
            $written += $insertLength;
            if ($written >= $end) {
                break;
            }
            $distanceCode = 0;
            if ($command >= self::IMPLICIT_DISTANCE_COMMANDS) {
                if ($distanceBlocks->remaining-- === 0) {
                    $distanceBlocks->advance();
                    $distanceBlocks->remaining--;
                }
                $context = $distanceBlocks->type << 2 | min(3, $copyLength - 2);
                $distanceCode = $bits->decode($distanceCodes[$distanceMap->trees[$context]]);
            }
            $written += $this->copy($this->distance($distanceCode, $postfixBits, $directCount), $copyLength, $distanceCode === 0, $written);
        }
    }

    /** @return list<PrefixCode> */
    private function readCodes(int $count, int $alphabetSize): array
    {
        $codes = [];
        for ($index = 0; $index < $count; $index++) {
            $codes[] = PrefixCode::read($this->bits, $alphabetSize);
        }

        return $codes;
    }

    private function distance(int $code, int $postfixBits, int $directCount): int
    {
        if ($code < 16) {
            return $this->recentDistances[self::RECENT_INDICES[$code]] + self::RECENT_ADJUSTMENTS[$code];
        }
        $code -= 16;
        if ($code < $directCount) {
            return $code + 1;
        }
        $code -= $directCount;
        $extraBits = 1 + ($code >> $postfixBits + 1);
        $offset = (2 + ($code >> $postfixBits & 1) << $extraBits) - 4;

        return ($offset + $this->bits->read($extraBits) << $postfixBits) + ($code & (1 << $postfixBits) - 1) + $directCount + 1;
    }

    private function copy(int $distance, int $length, bool $isLastDistance, int $written): int
    {
        $farthest = min($this->windowSize, $written);
        if ($distance > $farthest) {
            $word = BrotliDictionary::word($length, $distance - $farthest - 1);
            $this->output .= $word;
            return strlen($word);
        }
        if ($distance <= 0) {
            throw new RuntimeException('Invalid brotli distance');
        }
        if (!$isLastDistance) {
            $this->recentDistances = [$distance, $this->recentDistances[0], $this->recentDistances[1], $this->recentDistances[2]];
        }
        if ($distance >= $length) {
            $this->output .= substr($this->output, $written - $distance, $length);
        } else {
            $pattern = substr($this->output, $written - $distance);
            $this->output .= substr(str_repeat($pattern, intdiv($length, $distance) + 1), 0, $length);
        }

        return $length;
    }
}
