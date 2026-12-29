<?php

declare(strict_types=1);

namespace Phpromium\Web\Storage;

final class StorageArea
{
    private const CAPACITY = 5 * 1024 * 1024;

    /** @var array<string|int,string> */
    public array $items = [];
    private int $size = 0;

    public function put(string $key, string $value): bool
    {
        $size = $this->size + strlen($value) - strlen($this->items[$key] ?? '') + (isset($this->items[$key]) ? 0 : strlen($key));
        if ($size > self::CAPACITY) {
            return false;
        }
        $this->size = $size;
        $this->items[$key] = $value;

        return true;
    }

    public function remove(string $key): void
    {
        if (isset($this->items[$key])) {
            $this->size -= strlen($key) + strlen($this->items[$key]);
            unset($this->items[$key]);
        }
    }

    public function clear(): void
    {
        $this->items = [];
        $this->size = 0;
    }
}
