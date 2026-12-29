<?php

declare(strict_types=1);

namespace Phpromium\Shell\Tabs;

final class Snapshot
{
    private const FASTEST = 1;

    private function __construct(private readonly string $data, private readonly int $rowLength) {}

    /** @param list<string> $rows */
    public static function of(array $rows): ?self
    {
        $data = $rows === [] ? false : gzdeflate(implode('', $rows), self::FASTEST);

        return $data === false ? null : new self($data, strlen($rows[0]));
    }

    /** @return list<string> */
    public function rows(int $width, int $height): array
    {
        if ($this->rowLength !== $width * 4) {
            return [];
        }
        $rows = str_split((string) gzinflate($this->data), $this->rowLength);

        return count($rows) === $height ? $rows : [];
    }

    public function size(): int
    {
        return strlen($this->data);
    }
}
