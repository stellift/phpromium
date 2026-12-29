<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

final class BitReader
{
    /** @var list<int> */
    private readonly array $words;
    private int $position = 0;
    private int $buffer = 0;
    private int $available = 0;

    public function __construct(string $data)
    {
        $this->words = array_values(unpack('V*', $data . str_repeat("\0", 8 - strlen($data) % 4)));
    }

    public function read(int $count): int
    {
        if ($this->available < $count) {
            $this->refill();
        }
        $value = $this->buffer & (1 << $count) - 1;
        $this->buffer >>= $count;
        $this->available -= $count;

        return $value;
    }

    public function decode(PrefixCode $code): int
    {
        if ($this->available < PrefixCode::MAX_LENGTH) {
            $this->refill();
        }
        $entry = $code->lookup[$this->buffer & PrefixCode::LOOKUP_MASK];
        if ($entry < 0) {
            $entry = $code->findLong($this->buffer & (1 << PrefixCode::MAX_LENGTH) - 1);
        }
        $length = $entry & 15;
        $this->buffer >>= $length;
        $this->available -= $length;

        return $entry >> 4;
    }

    public function isExhausted(): bool
    {
        return $this->position > count($this->words) + 1;
    }

    private function refill(): void
    {
        $this->buffer |= ($this->words[$this->position++] ?? 0) << $this->available;
        $this->available += 32;
    }
}
