<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class EntropyReader
{
    /** @var list<int> */
    public array $words;
    public int $position = 0;
    public int $buffer = 0;
    public int $available = 0;

    public function __construct(string $segment)
    {
        $data = str_replace("\xff\x00", "\xff", $segment);
        $this->words = array_values(unpack('N*', $data . str_repeat("\0", 8 - strlen($data) % 4)));
    }

    public function isExhausted(): bool
    {
        return $this->position > count($this->words) + 1;
    }

    public function decode(HuffmanTable $table): int
    {
        $this->refill();
        $entry = $table->fast[$this->buffer >> ($this->available - HuffmanTable::FAST_BITS) & 1023]
            ?: $table->findLong($this->buffer >> ($this->available - 16) & 0xffff);
        $this->available -= $entry >> 8;

        return $entry & 255;
    }

    public function read(int $count): int
    {
        if ($count === 0) {
            return 0;
        }
        $this->refill();
        $this->available -= $count;

        return $this->buffer >> $this->available & (1 << $count) - 1;
    }

    public function readSigned(int $count): int
    {
        $value = $this->read($count);

        return $count === 0 || $value >> ($count - 1) ? $value : $value - (1 << $count) + 1;
    }

    private function refill(): void
    {
        if ($this->available < 32) {
            $this->buffer = $this->buffer << 32 | ($this->words[$this->position++] ?? 0);
            $this->available += 32;
        }
    }
}
