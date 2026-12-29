<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsPrimitiveWrapper extends JsObject
{
    public function __construct(?JsObject $prototype, public readonly string|int|float|bool|JsSymbol|JsBigInt $value)
    {
        parent::__construct($prototype);
        if (is_string($value)) {
            $this->define('length', Strings::length($value), self::HIDDEN | self::READ_ONLY | self::LOCKED);
        }
    }

    public function className(): string
    {
        return match (true) {
            is_string($this->value) => 'String',
            is_bool($this->value) => 'Boolean',
            $this->value instanceof JsSymbol => 'Symbol',
            $this->value instanceof JsBigInt => 'BigInt',
            default => 'Number',
        };
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        return $this->character($key) ?? parent::get($key, $receiver);
    }

    public function character(string|int $key): ?string
    {
        if (!is_string($this->value)) {
            return null;
        }
        $index = is_int($key) ? $key : array_key_first([$key => true]);

        return is_int($index) ? Strings::at($this->value, $index) : null;
    }

    public function hasOwn(string|int $key): bool
    {
        return $this->character($key) !== null || parent::hasOwn($key);
    }

    public function set(string|int $key, mixed $value): bool
    {
        return $this->character($key) === null && parent::set($key, $value);
    }

    public function delete(string|int $key): bool
    {
        return $this->character($key) === null && parent::delete($key);
    }

    public function ownKeys(): array
    {
        $length = is_string($this->value) ? Strings::length($this->value) : 0;

        return $length === 0 ? parent::ownKeys() : [...range(0, $length - 1), ...parent::ownKeys()];
    }
}
