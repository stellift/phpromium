<?php

declare(strict_types=1);

namespace Phpromium\Compression;

use RuntimeException;

final class BitStream
{
    private int $position = 0;
    private int $buffer = 0;
    private int $available = 0;
    private readonly int $length;

    public function __construct(private readonly string $data)
    {
        $this->length = strlen($data);
    }

    public function read(int $count): int
    {
        if ($this->available < $count) {
            $this->fill();
        }
        $value = $this->buffer & (1 << $count) - 1;
        $this->buffer >>= $count;
        $this->available -= $count;

        return $value;
    }

    private function fill(): void
    {
        if ($this->position > $this->length + 8) {
            throw new RuntimeException('Truncated brotli data');
        }
        while ($this->available <= 48) {
            $this->buffer |= ($this->position < $this->length ? ord($this->data[$this->position]) : 0) << $this->available;
            $this->position++;
            $this->available += 8;
        }
    }

    public function decode(PrefixCode $code): int
    {
        if ($this->available < 15) {
            $this->fill();
        }
        $entry = $code->root[$this->buffer & $code->rootMask];
        if ($entry < 0) {
            $length = PrefixCode::ROOT_BITS;
            do {
                $length++;
                if ($length > 15) {
                    throw new RuntimeException('Invalid brotli prefix code');
                }
                $entry = $code->long[$length << 16 | $this->buffer & (1 << $length) - 1] ?? -1;
            } while ($entry < 0);
        }
        $length = $entry >> 16;
        $this->buffer >>= $length;
        $this->available -= $length;

        return $entry & 0xffff;
    }

    public function align(): void
    {
        $this->read($this->available & 7);
    }

    public function readBytes(int $count): string
    {
        $start = $this->position - ($this->available >> 3);
        if ($start + $count > $this->length) {
            throw new RuntimeException('Truncated brotli data');
        }
        $this->position = $start + $count;
        $this->buffer = $this->available = 0;

        return substr($this->data, $start, $count);
    }
}
