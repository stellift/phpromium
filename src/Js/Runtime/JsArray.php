<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

class JsArray extends JsObject
{
    private const MAX_GAP = 5_000_000;

    public bool $frozen = false;

    /** @var array<int,true> */
    private array $holes = [];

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
        if (isset($this->items[$key])) {
            return $this->items[$key];
        }
        if ($key === 'length') {
            return count($this->items);
        }

        return $this->hasElement($key) ? null : parent::get($key, $receiver);
    }

    public function isHoley(): bool
    {
        return $this->holes !== [];
    }

    private function hasElement(string|int $key): bool
    {
        return array_key_exists($key, $this->items) && !isset($this->holes[$key]);
    }

    /** @return list<mixed> */
    public function elements(): array
    {
        return $this->holes === [] ? $this->items : array_replace($this->items, array_fill_keys(array_keys($this->holes), Hole::Absent), $this->inheritedElements());
    }

    /** @return list<mixed> */
    public function values(): array
    {
        return $this->holes === [] ? $this->items : array_replace($this->items, $this->inheritedElements());
    }

    /** @return array<int,mixed> */
    private function inheritedElements(): array
    {
        $inherited = [];
        for ($object = $this->prototype; $object !== null; $object = $object->getPrototype()) {
            foreach (array_filter($object->ownKeys(), 'is_int') as $index) {
                if (isset($this->holes[$index])) {
                    $inherited[$index] = $this->get($index);
                }
            }
        }

        return $inherited;
    }

    /** @param list<mixed> $elements */
    public function replaceElements(array $elements): void
    {
        $absent = array_keys($elements, Hole::Absent, true);
        $this->holes = $absent === [] ? [] : array_fill_keys($absent, true);
        $this->items = $absent === [] ? $elements : array_replace($elements, array_fill_keys($absent, null));
    }

    public function appendHoles(int $count): void
    {
        if ($count > 0) {
            $length = count($this->items);
            $this->holes += array_fill($length, $count, true);
            $this->items = $length === 0 ? array_fill(0, $count, null) : array_pad($this->items, $length + $count, null);
        }
    }

    public function set(string|int $key, mixed $value): bool
    {
        $index = self::toIndex($key);
        if ($index === null) {
            return $key === 'length' ? $this->setLength((int) $value) : parent::set($key, $value);
        }
        $length = count($this->items);
        $isHole = isset($this->holes[$index]);
        if ($this->frozen || (!$this->extensible && ($isHole || $index >= $length))) {
            return false;
        }
        if ($index > $length + self::MAX_GAP) {
            return parent::set($key, $value);
        }
        if ($isHole) {
            unset($this->holes[$index]);
        } elseif ($index > $length) {
            $this->appendHoles($index - $length);
        }
        $this->items[$index] = $value;

        return true;
    }

    public function storeOwn(string|int $key, mixed $value): bool
    {
        return $key === 'length' || self::toIndex($key) !== null ? $this->set($key, $value) : parent::storeOwn($key, $value);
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
        if ($length > $current) {
            $this->appendHoles(min($length - $current, self::MAX_GAP));
        } else {
            $this->items = array_slice($this->items, 0, $length);
            $this->holes = array_intersect_key($this->holes, $this->items);
        }

        return true;
    }

    public function hasOwn(string|int $key): bool
    {
        return $key === 'length' || $this->hasElement($key) || parent::hasOwn($key);
    }

    public function delete(string|int $key): bool
    {
        if (!$this->hasElement($key)) {
            return parent::delete($key);
        }
        if (!$this->frozen) {
            $this->items[$key] = null;
            $this->holes[(int) $key] = true;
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
        return [...array_keys($this->holes === [] ? $this->items : array_diff_key($this->items, $this->holes)), ...parent::ownKeys()];
    }

    public function freeze(): void
    {
        parent::freeze();
        $this->flags = array_diff_key($this->flags, $this->items);
        $this->frozen = true;
    }

    public function seal(): void
    {
        parent::seal();
        $this->flags = array_diff_key($this->flags, $this->items);
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }
}
