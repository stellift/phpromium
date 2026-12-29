<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class BoolDecoder
{
    /** @var list<int> */
    private readonly array $words;
    private int $position = 0;
    private int $value = 0;
    private int $range = 255;
    private int $extraBits = -8;

    public function __construct(string $data)
    {
        $this->words = array_values(unpack('N*', $data . str_repeat("\0", 8 - strlen($data) % 4)));
    }

    public function read(int $probability): int
    {
        $extraBits = $this->extraBits;
        if ($extraBits < 0) {
            $this->value = $this->value << 32 | ($this->words[$this->position++] ?? 0);
            $extraBits += 32;
        }
        $range = $this->range;
        $split = 1 + (($range - 1) * $probability >> 8);
        $threshold = $split << $extraBits;
        if ($this->value >= $threshold) {
            $this->value -= $threshold;
            $range -= $split;
            $bit = 1;
        } else {
            $range = $split;
            $bit = 0;
        }
        while ($range < 128) {
            $range <<= 1;
            $extraBits--;
        }
        $this->range = $range;
        $this->extraBits = $extraBits;

        return $bit;
    }

    public function readFlag(): bool
    {
        return $this->read(128) === 1;
    }

    public function readLiteral(int $bits): int
    {
        $value = 0;
        while ($bits-- > 0) {
            $value = $value << 1 | $this->read(128);
        }

        return $value;
    }

    public function readSigned(int $bits): int
    {
        $magnitude = $this->readLiteral($bits);

        return $this->readFlag() ? -$magnitude : $magnitude;
    }

    public function readOptionalSigned(int $bits): int
    {
        return $this->readFlag() ? $this->readSigned($bits) : 0;
    }
}
