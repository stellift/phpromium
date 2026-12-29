<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Cff;

use Phpromium\Graphics\BinaryReader;

final class CffIndex
{
    public readonly int $count;
    public readonly int $end;
    private readonly BinaryReader $reader;
    private readonly int $offsets;
    private readonly int $offsetSize;
    private readonly int $base;

    public function __construct(private readonly string $data, int $start, bool $hasLongCount = false)
    {
        $this->reader = new BinaryReader($data);
        $countSize = $hasLongCount ? 4 : 2;
        $this->count = $hasLongCount ? $this->reader->uint32At($start) : $this->reader->uint16At($start);
        if ($this->count === 0) {
            $this->offsets = $this->offsetSize = $this->base = 0;
            $this->end = $start + $countSize;
            return;
        }
        $this->offsetSize = ord($data[$start + $countSize]);
        $this->offsets = $start + $countSize + 1;
        $this->base = $this->offsets + ($this->count + 1) * $this->offsetSize - 1;
        $this->end = $this->base + $this->offsetAt($this->count);
    }

    public function get(int $index): string
    {
        if ($index < 0 || $index >= $this->count) {
            return '';
        }
        $start = $this->offsetAt($index);

        return substr($this->data, $this->base + $start, $this->offsetAt($index + 1) - $start);
    }

    private function offsetAt(int $index): int
    {
        $offset = 0;
        for ($position = $this->offsets + $index * $this->offsetSize, $end = $position + $this->offsetSize; $position < $end; $position++) {
            $offset = $offset << 8 | ord($this->data[$position]);
        }

        return $offset;
    }
}
