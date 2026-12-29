<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class UnitOffsets
{
    private const LONE_SURROGATE_LENGTH = 3;

    private int $bytes = 0;
    private int $units = 0;
    private ?int $length = null;

    public function __construct(private readonly string $text) {}

    public function length(): int
    {
        return $this->length ??= self::count($this->text);
    }

    public function toUnits(int $bytes): int
    {
        if ($bytes < $this->bytes >> 1) {
            $this->bytes = $this->units = 0;
        }
        $this->units += $bytes >= $this->bytes
            ? self::count(substr($this->text, $this->bytes, $bytes - $this->bytes))
            : -self::count(substr($this->text, $bytes, $this->bytes - $bytes));
        $this->bytes = $bytes;

        return $this->units;
    }

    public function toBytes(int $units): int
    {
        if ($units < $this->units) {
            $this->toUnits($this->characterStart(max(0, $this->bytes - 3 * ($this->units - $units))));
        }
        $size = strlen($this->text);
        while ($this->units < $units && $this->bytes < $size) {
            $end = $this->characterStart(min($size, $this->bytes + $units - $this->units));
            if ($end === $this->bytes) {
                $end = $this->characterEnd($end);
                if ($end - $this->bytes === 4 && $units - $this->units === 1) {
                    return $this->bytes + self::LONE_SURROGATE_LENGTH;
                }
            }
            $this->toUnits($end);
        }

        return $this->units < $units ? $size + $units - $this->units : $this->bytes;
    }

    private function characterStart(int $offset): int
    {
        while (isset($this->text[$offset]) && (ord($this->text[$offset]) & 0xC0) === 0x80 && $offset > 0) {
            $offset--;
        }

        return $offset;
    }

    private function characterEnd(int $offset): int
    {
        do {
            $offset++;
        } while (isset($this->text[$offset]) && (ord($this->text[$offset]) & 0xC0) === 0x80);

        return $offset;
    }

    private static function count(string $text): int
    {
        $units = 0;
        foreach (count_chars($text, 1) as $byte => $count) {
            $units += match (true) {
                $byte < 0x80 => $count,
                $byte < 0xC0 => 0,
                $byte < 0xF0 => $count,
                default => 2 * $count,
            };
        }

        return $units;
    }
}
