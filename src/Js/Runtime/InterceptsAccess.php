<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

trait InterceptsAccess
{
    private ?JsObject $handler;

    public function __construct(private readonly Engine $engine, private readonly JsObject $target, JsObject $handler)
    {
        parent::__construct($target->prototype);
        $this->handler = $handler;
        self::$hasProxies = true;
    }

    public function target(): JsObject
    {
        return $this->target;
    }

    public function revoke(): void
    {
        $this->handler = null;
    }

    public function className(): string
    {
        return $this->target instanceof JsArray || $this->target instanceof JsFunction ? $this->target->className() : 'Object';
    }

    private function trap(string $name): ?JsFunction
    {
        if ($this->handler === null) {
            $this->engine->throwError('TypeError', "Cannot perform '$name' on a proxy that has been revoked");
        }
        $trap = $this->handler->get($name);
        if ($trap === null || $trap === JsNull::Null) {
            return null;
        }

        return $trap instanceof JsFunction ? $trap : $this->engine->throwError('TypeError', Inspector::summary($trap) . " returned for property '$name' of a proxy handler is not a function");
    }

    /** @param list<mixed> $arguments */
    private function run(JsFunction $trap, array $arguments): mixed
    {
        return $trap->call($this->handler, [$this->target, ...$arguments]);
    }

    private static function isPrivate(string|int $key): bool
    {
        return is_string($key) && str_starts_with($key, "\0#");
    }

    private static function export(string|int $key): string|JsSymbol
    {
        return JsSymbol::fromKey((string) $key) ?? (string) $key;
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if (self::isPrivate($key)) {
            return $this->properties[$key] ?? null;
        }
        $trap = $this->trap('get');

        return $trap === null ? $this->target->get($key, $receiver ?? $this) : $this->run($trap, [self::export($key), $receiver ?? $this]);
    }

    public function set(string|int $key, mixed $value): bool
    {
        if (self::isPrivate($key)) {
            return parent::set($key, $value);
        }

        return $this->setFor($key, $value, $this);
    }

    public function setFor(string|int $key, mixed $value, JsObject $receiver): bool
    {
        $trap = $this->trap('set');

        return $trap === null ? $this->target->setFor($key, $value, $receiver) : Conversions::truthy($this->run($trap, [self::export($key), $value, $receiver]));
    }

    public function storeOwn(string|int $key, mixed $value): bool
    {
        return $this->trap('defineProperty') === null ? $this->target->set($key, $value) : $this->defineOwn($key, $this->engine->newObject(['value' => $value]));
    }

    public function hasOwn(string|int $key): bool
    {
        if (self::isPrivate($key)) {
            return parent::hasOwn($key);
        }

        return $this->trap('getOwnPropertyDescriptor') === null ? $this->target->hasOwn($key) : $this->describeOwn($key) !== null;
    }

    public function has(string|int $key): bool
    {
        if (self::isPrivate($key)) {
            return parent::hasOwn($key);
        }
        $trap = $this->trap('has');

        return $trap === null ? $this->target->has($key) : Conversions::truthy($this->run($trap, [self::export($key)]));
    }

    public function delete(string|int $key): bool
    {
        $trap = $this->trap('deleteProperty');

        return $trap === null ? $this->target->delete($key) : Conversions::truthy($this->run($trap, [self::export($key)]));
    }

    public function describeOwn(string|int $key): ?JsObject
    {
        $trap = $this->trap('getOwnPropertyDescriptor');
        $descriptor = $trap === null ? $this->engine->descriptors->describe($this->target, $key) : $this->run($trap, [self::export($key)]);

        return $descriptor instanceof JsObject ? $descriptor : null;
    }

    public function defineOwn(string|int $key, JsObject $descriptor): bool
    {
        $trap = $this->trap('defineProperty');

        return $trap === null
            ? $this->engine->descriptors->define($this->target, $key, $descriptor)
            : Conversions::truthy($this->run($trap, [self::export($key), $descriptor]));
    }

    public function define(string|int $key, mixed $value, int $flags = 0): void
    {
        self::isPrivate($key) ? parent::define($key, $value, $flags) : $this->defineOwn($key, $this->engine->newObject([
            'value' => $value,
            'writable' => ($flags & self::READ_ONLY) === 0,
            'enumerable' => ($flags & self::HIDDEN) === 0,
            'configurable' => ($flags & self::LOCKED) === 0,
        ]));
    }

    public function ownKeys(): array
    {
        $trap = $this->trap('ownKeys');
        if ($trap === null) {
            return [...$this->target->ownKeys(), ...($this->target instanceof JsArray ? ['length'] : [])];
        }

        return array_map($this->engine->conversions->toPropertyKey(...), $this->engine->iteration->toList($this->run($trap, [])));
    }

    public function enumerableKeys(): array
    {
        return array_values(array_filter($this->copyableKeys(), static fn(string $key) => $key === '' || $key[0] !== "\0"));
    }

    public function copyableKeys(): array
    {
        $isEnumerable = fn(string|int $key) => Conversions::truthy($this->describeOwn($key)?->get('enumerable'));

        return array_map(strval(...), array_values(array_filter($this->ownKeys(), $isEnumerable)));
    }

    public function getPrototype(): ?JsObject
    {
        $trap = $this->trap('getPrototypeOf');
        $prototype = $trap === null ? $this->target->getPrototype() : $this->run($trap, []);

        return $prototype instanceof JsObject ? $prototype : null;
    }

    public function setPrototype(?JsObject $prototype): bool
    {
        $trap = $this->trap('setPrototypeOf');
        $isChanged = $trap === null ? $this->target->setPrototype($prototype) : Conversions::truthy($this->run($trap, [$prototype ?? JsNull::Null]));
        $this->prototype = $this->target->prototype;

        return $isChanged;
    }

    public function isExtensible(): bool
    {
        $trap = $this->trap('isExtensible');

        return $trap === null ? $this->target->isExtensible() : Conversions::truthy($this->run($trap, []));
    }

    public function preventExtensions(): bool
    {
        $trap = $this->trap('preventExtensions');

        return $trap === null ? $this->target->preventExtensions() : Conversions::truthy($this->run($trap, []));
    }

    public function freeze(): void
    {
        $this->target->freeze();
    }

    public function isFrozen(): bool
    {
        return $this->target->isFrozen();
    }

    public function seal(): void
    {
        $this->target->seal();
    }

    public function isSealed(): bool
    {
        return $this->target->isSealed();
    }
}
