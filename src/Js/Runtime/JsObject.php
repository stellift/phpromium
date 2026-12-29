<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

class JsObject
{
    public const HIDDEN = 1;
    public const READ_ONLY = 2;
    public const LOCKED = 4;

    /** @var array<string|int,true> */
    public private(set) static array $guardedKeys = ['name' => true, 'length' => true];
    public protected(set) static bool $hasProxies = false;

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
        $object = $this;
        do {
            if (isset($object->properties[$key])) {
                return $object->properties[$key];
            }
            if (isset($object->accessors[$key])) {
                return $object->accessors[$key]->getter?->call($receiver ?? $this, []);
            }
            if (array_key_exists($key, $object->properties)) {
                return null;
            }
            $object = $object->prototype;
        } while ($object !== null && $object::class === self::class);

        return $object?->get($key, $receiver ?? $this);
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
        $inherited = self::$hasProxies || isset(self::$guardedKeys[$key]) ? $this->findInherited($key) : true;
        if ($inherited instanceof Accessor) {
            $inherited->setter?->call($this, [$value]);
            return $inherited->setter !== null;
        }
        if ($inherited instanceof ProxyObject) {
            return $inherited->setFor($key, $value, $this);
        }
        if ($inherited && $this->extensible) {
            $this->properties[$key] = $value;
        }

        return $inherited && $this->extensible;
    }

    public function setFor(string|int $key, mixed $value, JsObject $receiver): bool
    {
        if ($receiver === $this) {
            return $this->set($key, $value);
        }
        $inherited = $this->findInherited($key);
        if ($inherited instanceof Accessor) {
            $inherited->setter?->call($receiver, [$value]);
            return $inherited->setter !== null;
        }
        if ($inherited instanceof ProxyObject) {
            return $inherited->setFor($key, $value, $receiver);
        }
        if (!$inherited) {
            return false;
        }
        if (!$receiver instanceof ProxyObject) {
            return $receiver->storeOwn($key, $value);
        }
        if ($receiver->target() === $this) {
            return $receiver->storeOwn($key, $value);
        }
        $receiver->define($key, $value);

        return true;
    }

    public function storeOwn(string|int $key, mixed $value): bool
    {
        $isStorable = array_key_exists($key, $this->properties) ? !$this->isReadOnly($key) : $this->extensible && !isset($this->accessors[$key]);
        if ($isStorable) {
            $this->properties[$key] = $value;
        }

        return $isStorable;
    }

    public function assignmentObstacle(string|int $key): ?string
    {
        $inherited = $this->findInherited($key);

        return match (true) {
            $inherited instanceof Accessor => $inherited->getter instanceof ScriptFunction ? 'Cannot set property %s of %s which has only a getter' : null,
            $inherited instanceof ProxyObject, $this instanceof ProxyObject => "'set' on proxy: trap returned falsish for property '%s'",
            $inherited && !$this->hasOwn($key) && !$this->extensible => 'Cannot add property %s, object is not extensible',
            default => "Cannot assign to read only property '%s' of object '%s'",
        };
    }

    private function isReadOnly(string|int $key): bool
    {
        return (($this->flags[$key] ?? 0) & self::READ_ONLY) !== 0;
    }

    private function findInherited(string|int $key): Accessor|ProxyObject|bool
    {
        for ($object = $this; $object !== null; $object = $object->prototype) {
            if (isset($object->accessors[$key])) {
                return $object->accessors[$key];
            }
            if (array_key_exists($key, $object->properties)) {
                return !$object->isReadOnly($key);
            }
            if ($object instanceof ProxyObject && $object !== $this && !str_starts_with((string) $key, "\0#")) {
                return $object;
            }
        }

        return true;
    }

    public function getPrototype(): ?JsObject
    {
        return $this->prototype;
    }

    public function setPrototype(?JsObject $prototype): bool
    {
        if ($prototype === $this->prototype) {
            return true;
        }
        for ($object = $prototype; $object !== null; $object = $object->prototype) {
            if ($object === $this) {
                return false;
            }
        }
        if ($this->extensible) {
            $this->prototype = $prototype;
        }

        return $this->extensible;
    }

    public function isExtensible(): bool
    {
        return $this->extensible;
    }

    public function preventExtensions(): bool
    {
        $this->extensible = false;

        return true;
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
        self::$guardedKeys[$key] = true;
        $this->accessors[$key] = new Accessor($getter ?? $existing?->getter, $setter ?? $existing?->setter);
        $this->setFlags($key, $flags);
    }

    private function setFlags(string|int $key, int $flags): void
    {
        if ($flags === 0) {
            unset($this->flags[$key]);
        } else {
            $this->flags[$key] = $flags;
            if (($flags & self::READ_ONLY) !== 0) {
                self::$guardedKeys[$key] = true;
            }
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

    /** @return list<string> */
    public function copyableKeys(): array
    {
        $keys = $this->enumerableKeys();
        foreach ($this->properties + $this->accessors as $key => $value) {
            if (is_string($key) && str_starts_with($key, "\0@") && (($this->flags[$key] ?? 0) & self::HIDDEN) === 0) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public function seal(): void
    {
        $this->extensible = false;
        foreach ($this->ownKeys() as $key) {
            $this->flags[$key] = ($this->flags[$key] ?? 0) | self::LOCKED;
        }
    }

    public function isSealed(): bool
    {
        return !$this->extensible && array_all(array_keys($this->properties + $this->accessors), fn(string|int $key) => (($this->flags[$key] ?? 0) & self::LOCKED) !== 0);
    }

    public function freeze(): void
    {
        $this->extensible = false;
        foreach ($this->ownKeys() as $key) {
            $this->flags[$key] = ($this->flags[$key] ?? 0) | self::READ_ONLY | self::LOCKED;
            self::$guardedKeys[$key] = true;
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
