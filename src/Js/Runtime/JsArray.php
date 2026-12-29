<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

class JsArray extends JsObject
{
    private const MAX_GAP = 5_000_000;

    public bool $frozen = false;

    /** @param list<mixed> $items */
    public function __construct(?JsObject $prototype, public array $items = [], private readonly string $className = 'Array')
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return $this->className;
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        return $this->items[$key] ?? ($key === 'length' ? count($this->items) : parent::get($key, $receiver));
    }

    public function set(string|int $key, mixed $value): bool
    {
        $index = self::toIndex($key);
        if ($index === null) {
            return $key === 'length' ? $this->setLength((int) $value) : parent::set($key, $value);
        }
        $length = count($this->items);
        if ($this->frozen || ($index >= $length && !$this->extensible)) {
            return false;
        }
        if ($index > $length + self::MAX_GAP) {
            return parent::set($key, $value);
        }
        for (; $length < $index; $length++) {
            $this->items[] = null;
        }
        $this->items[$index] = $value;

        return true;
    }

    private static function toIndex(string|int $key): ?int
    {
        if (is_string($key)) {
            $index = (int) $key;
            return (string) $index === $key && $index >= 0 ? $index : null;
        }

        return $key >= 0 ? $key : null;
    }

    private function setLength(int $length): bool
    {
        if ($this->frozen || $length < 0) {
            return false;
        }
        $current = count($this->items);
        $this->items = $length <= $current
            ? array_slice($this->items, 0, $length)
            : array_pad($this->items, min($length, $current + self::MAX_GAP), null);

        return true;
    }

    public function hasOwn(string|int $key): bool
    {
        return $key === 'length' || array_key_exists($key, $this->items) || parent::hasOwn($key);
    }

    public function delete(string|int $key): bool
    {
        if (!array_key_exists($key, $this->items)) {
            return parent::delete($key);
        }
        if (!$this->frozen) {
            $this->items[$key] = null;
        }

        return !$this->frozen;
    }

    public function define(string|int $key, mixed $value, int $flags = 0): void
    {
        if (self::toIndex($key) !== null || $key === 'length') {
            $this->set($key, $value);
        } else {
            parent::define($key, $value, $flags);
        }
    }

    public function ownKeys(): array
    {
        return [...array_keys($this->items), ...parent::ownKeys()];
    }

    public function freeze(): void
    {
        parent::freeze();
        $this->flags = array_diff_key($this->flags, $this->items);
        $this->frozen = true;
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }
}
