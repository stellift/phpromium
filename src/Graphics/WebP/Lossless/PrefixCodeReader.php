<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

use RuntimeException;

final class PrefixCodeReader
{
    private const LENGTH_ORDER = [17, 18, 0, 1, 2, 3, 4, 5, 16, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15];
    private const REPEAT_PREVIOUS = 16;
    private const SHORT_ZERO_RUN = 17;
    private const DEFAULT_LENGTH = 8;

    public function __construct(private readonly BitReader $reader) {}

    public function read(int $alphabetSize): PrefixCode
    {
        $lengths = $this->reader->read(1) === 1 ? $this->readSimpleLengths() : $this->readLengths($alphabetSize);
        if (array_key_last($lengths) >= $alphabetSize) {
            throw new RuntimeException('Corrupt WebP');
        }

        return new PrefixCode($lengths);
    }

    /** @return array<int,int> */
    private function readSimpleLengths(): array
    {
        $hasTwoSymbols = $this->reader->read(1) === 1;
        $lengths = [$this->reader->read($this->reader->read(1) === 1 ? 8 : 1) => 1];
        if ($hasTwoSymbols) {
            $lengths[$this->reader->read(8)] = 1;
            ksort($lengths);
        }

        return $lengths;
    }

    /** @return array<int,int> */
    private function readLengths(int $alphabetSize): array
    {
        $codeLengths = array_fill(0, count(self::LENGTH_ORDER), 0);
        for ($index = 0, $count = 4 + $this->reader->read(4); $index < $count; $index++) {
            $codeLengths[self::LENGTH_ORDER[$index]] = $this->reader->read(3);
        }
        $remainingCodes = $this->reader->read(1) === 1 ? 2 + $this->reader->read(2 + 2 * $this->reader->read(3)) : $alphabetSize;
        $lengthCode = new PrefixCode($codeLengths);
        $lengths = [];
        $previous = self::DEFAULT_LENGTH;
        for ($symbol = 0; $symbol < $alphabetSize && $remainingCodes-- > 0;) {
            $code = $this->reader->decode($lengthCode);
            if ($code < self::REPEAT_PREVIOUS) {
                $lengths[$symbol++] = $code;
                $previous = $code ?: $previous;
                continue;
            }
            $repeat = match ($code) {
                self::REPEAT_PREVIOUS => 3 + $this->reader->read(2),
                self::SHORT_ZERO_RUN => 3 + $this->reader->read(3),
                default => 11 + $this->reader->read(7),
            };
            for ($end = $symbol + $repeat; $symbol < $end; $symbol++) {
                $lengths[$symbol] = $code === self::REPEAT_PREVIOUS ? $previous : 0;
            }
        }
        if ($this->reader->isExhausted()) {
            throw new RuntimeException('Corrupt WebP');
        }

        return $lengths;
    }
}
