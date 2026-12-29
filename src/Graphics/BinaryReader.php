<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class BinaryReader
{
    public function __construct(private readonly string $data, private int $offset = 0) {}

    public function uint16At(int $offset): int
    {
        return isset($this->data[$offset + 1]) ? ord($this->data[$offset]) << 8 | ord($this->data[$offset + 1]) : 0;
    }

    public function uint8At(int $offset): int
    {
        return ord($this->data[$offset] ?? "\0");
    }

    public function int8At(int $offset): int
    {
        $value = $this->uint8At($offset);

        return $value > 0x7f ? $value - 0x100 : $value;
    }

    public function int16At(int $offset): int
    {
        $value = $this->uint16At($offset);

        return $value > 0x7fff ? $value - 0x10000 : $value;
    }

    public function uint32At(int $offset): int
    {
        return $this->uint16At($offset) << 16 | $this->uint16At($offset + 2);
    }

    public function int32At(int $offset): int
    {
        $value = $this->uint32At($offset);

        return $value > 0x7fffffff ? $value - 0x100000000 : $value;
    }

    public function uint8(): int
    {
        return ord($this->data[$this->offset++] ?? "\0");
    }

    public function int8(): int
    {
        $value = $this->uint8();

        return $value > 0x7f ? $value - 0x100 : $value;
    }

    public function uint16(): int
    {
        $value = $this->uint16At($this->offset);
        $this->offset += 2;

        return $value;
    }

    public function int16(): int
    {
        $value = $this->int16At($this->offset);
        $this->offset += 2;

        return $value;
    }

    public function bytes(int $count): string
    {
        $bytes = substr($this->data, $this->offset, $count);
        $this->offset += $count;

        return $bytes;
    }

    public function offset(): int
    {
        return $this->offset;
    }

    public function skip(int $bytes): void
    {
        $this->offset += $bytes;
    }
}
