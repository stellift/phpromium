<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

class JsObject
{
    public const HIDDEN = 1;
    public const READ_ONLY = 2;
    public const LOCKED = 4;

    /** @var array<string|int,mixed> */
    public array $properties = [];
    /** @var array<string|int,Accessor> */
    public array $accessors = [];
    /** @var array<string|int,int> */
    public array $flags = [];
    public bool $extensible = true;

    public function __construct(public ?JsObject $prototype) {}

    public function className(): string
    {
        return 'Object';
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if (array_key_exists($key, $this->properties)) {
            return $this->properties[$key];
        }
        if (isset($this->accessors[$key])) {
            return $this->accessors[$key]->getter?->call($receiver ?? $this, []);
        }

        return $this->prototype?->get($key, $receiver ?? $this);
    }

    public function set(string|int $key, mixed $value): bool
    {
        if (array_key_exists($key, $this->properties)) {
            if ($this->isReadOnly($key)) {
                return false;
            }
            $this->properties[$key] = $value;
            return true;
        }
        $accessor = $this->findAccessor($key);
        if ($accessor !== null) {
            $accessor->setter?->call($this, [$value]);
            return $accessor->setter !== null;
        }
        if ($this->extensible) {
            $this->properties[$key] = $value;
        }

        return $this->extensible;
    }

    private function isReadOnly(string|int $key): bool
    {
        return (($this->flags[$key] ?? 0) & self::READ_ONLY) !== 0;
    }

    private function findAccessor(string|int $key): ?Accessor
    {
        for ($object = $this; $object !== null; $object = $object->prototype) {
            if (isset($object->accessors[$key])) {
                return $object->accessors[$key];
            }
            if (array_key_exists($key, $object->properties)) {
                return null;
            }
        }

        return null;
    }

    public function hasOwn(string|int $key): bool
    {
        return array_key_exists($key, $this->properties) || isset($this->accessors[$key]);
    }

    public function has(string|int $key): bool
    {
        return $this->hasOwn($key) || ($this->prototype?->has($key) ?? false);
    }

    public function delete(string|int $key): bool
    {
        if ((($this->flags[$key] ?? 0) & self::LOCKED) !== 0) {
            return false;
        }
        unset($this->properties[$key], $this->accessors[$key], $this->flags[$key]);

        return true;
    }

    public function define(string|int $key, mixed $value, int $flags = 0): void
    {
        unset($this->accessors[$key]);
        $this->properties[$key] = $value;
        $this->setFlags($key, $flags);
    }

    public function defineAccessor(string|int $key, ?JsFunction $getter, ?JsFunction $setter, int $flags = self::HIDDEN): void
    {
        $existing = $this->accessors[$key] ?? null;
        unset($this->properties[$key]);
        $this->accessors[$key] = new Accessor($getter ?? $existing?->getter, $setter ?? $existing?->setter);
        $this->setFlags($key, $flags);
    }

    private function setFlags(string|int $key, int $flags): void
    {
        if ($flags === 0) {
            unset($this->flags[$key]);
        } else {
            $this->flags[$key] = $flags;
        }
    }

    /** @return list<string|int> */
    public function ownKeys(): array
    {
        $keys = array_keys($this->accessors === [] ? $this->properties : $this->properties + $this->accessors);
        $indices = array_filter($keys, 'is_int');
        if ($indices === []) {
            return $keys;
        }
        sort($indices);

        return [...$indices, ...array_filter($keys, 'is_string')];
    }

    /** @return list<string> */
    public function enumerableKeys(): array
    {
        $keys = [];
        foreach ($this->ownKeys() as $key) {
            $isInternal = is_string($key) && $key !== '' && $key[0] === "\0";
            if (!$isInternal && (($this->flags[$key] ?? 0) & self::HIDDEN) === 0) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    public function freeze(): void
    {
        $this->extensible = false;
        foreach ($this->ownKeys() as $key) {
            $this->flags[$key] = ($this->flags[$key] ?? 0) | self::READ_ONLY | self::LOCKED;
        }
    }

    public function isFrozen(): bool
    {
        if ($this->extensible) {
            return false;
        }
        foreach (array_keys($this->properties) as $key) {
            if (!$this->isReadOnly($key)) {
                return false;
            }
        }

        return true;
    }
}
