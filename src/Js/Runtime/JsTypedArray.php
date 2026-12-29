<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsTypedArray extends JsObject
{
    private readonly int $size;

    public function __construct(
        ?JsObject $prototype,
        private readonly Conversions $conversions,
        public readonly ElementType $type,
        public readonly JsArrayBuffer $buffer,
        public readonly int $byteOffset,
        public readonly int $length,
    ) {
        parent::__construct($prototype);
        $this->size = $type->size();
    }

    public function className(): string
    {
        return "{$this->type->value}Array";
    }

    public function byteLength(): int
    {
        return $this->length * $this->size;
    }

    public function bytes(): string
    {
        return substr($this->buffer->bytes, $this->byteOffset, $this->byteLength());
    }

    /** @return list<mixed> */
    public function toList(): array
    {
        return $this->type->readAll($this->buffer->bytes, $this->byteOffset, $this->length);
    }

    /** @param list<mixed> $values */
    public function writeAll(array $values, int $position = 0): void
    {
        $packed = '';
        foreach ($values as $value) {
            $packed .= $this->type->pack($this->toElement($value));
        }
        $this->writeBytes($packed, $position);
    }

    public function writeBytes(string $bytes, int $position = 0): void
    {
        $offset = $this->byteOffset + $position * $this->size;
        if (strlen($bytes) === strlen($this->buffer->bytes)) {
            $this->buffer->bytes = $bytes;
        } elseif ($bytes !== '') {
            $this->buffer->bytes = substr_replace($this->buffer->bytes, $bytes, $offset, strlen($bytes));
        }
    }

    private function toElement(mixed $value): int|float|JsBigInt
    {
        return $this->type->isBigInt() ? $this->conversions->toBigInt($value) : $this->conversions->toNumber($value);
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if (is_int($key)) {
            return $key >= 0 && $key < $this->length ? $this->type->read($this->buffer->bytes, $this->byteOffset + $key * $this->size) : null;
        }

        if ($key === 'length') {
            return $this->length;
        }

        return self::isIndex($key) ? $this->get((int) $key) : parent::get($key, $receiver);
    }

    public function set(string|int $key, mixed $value): bool
    {
        if (is_string($key) && !self::isIndex($key)) {
            return parent::set($key, $value);
        }
        $key = (int) $key;
        $packed = $this->type->pack($this->toElement($value));
        if ($key < 0 || $key >= $this->length) {
            return true;
        }
        $offset = $this->byteOffset + $key * $this->size;
        for ($index = 0; $index < $this->size; $index++) {
            $this->buffer->bytes[$offset + $index] = $packed[$index];
        }

        return true;
    }

    public function storeOwn(string|int $key, mixed $value): bool
    {
        return self::isIndex($key) ? $this->set($key, $value) : parent::storeOwn($key, $value);
    }

    private static function isIndex(string|int $key): bool
    {
        return is_int($key) || (string) (int) $key === $key;
    }

    public function hasOwn(string|int $key): bool
    {
        return self::isIndex($key) ? $key >= 0 && $key < $this->length : parent::hasOwn($key);
    }

    public function define(string|int $key, mixed $value, int $flags = 0): void
    {
        self::isIndex($key) ? $this->set($key, $value) : parent::define($key, $value, $flags);
    }

    public function ownKeys(): array
    {
        return [...($this->length > 0 ? range(0, $this->length - 1) : []), ...parent::ownKeys()];
    }
}
