<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

enum ElementType: string
{
    case Int8 = 'Int8';
    case Uint8 = 'Uint8';
    case Uint8Clamped = 'Uint8Clamped';
    case Int16 = 'Int16';
    case Uint16 = 'Uint16';
    case Int32 = 'Int32';
    case Uint32 = 'Uint32';
    case Float32 = 'Float32';
    case Float64 = 'Float64';
    case BigInt64 = 'BigInt64';
    case BigUint64 = 'BigUint64';

    public function size(): int
    {
        return match ($this) {
            self::Int8, self::Uint8, self::Uint8Clamped => 1,
            self::Int16, self::Uint16 => 2,
            self::Int32, self::Uint32, self::Float32 => 4,
            default => 8,
        };
    }

    public function isBigInt(): bool
    {
        return $this === self::BigInt64 || $this === self::BigUint64;
    }

    private function code(): string
    {
        return match ($this) {
            self::Int8 => 'c',
            self::Uint8, self::Uint8Clamped => 'C',
            self::Int16 => 's',
            self::Uint16 => 'v',
            self::Int32 => 'l',
            self::Uint32 => 'V',
            self::Float32 => 'g',
            self::Float64 => 'e',
            default => 'q',
        };
    }

    public function read(string $bytes, int $offset): int|float|JsBigInt
    {
        if ($this->size() === 1) {
            $byte = ord($bytes[$offset]);
            return $this === self::Int8 && $byte > 127 ? $byte - 256 : $byte;
        }

        return $this->fromPacked(unpack($this->code(), $bytes, $offset)[1]);
    }

    /** @return list<int|float|JsBigInt> */
    public function readAll(string $bytes, int $offset, int $count): array
    {
        if ($count === 0) {
            return [];
        }
        $values = array_values(unpack($this->code() . $count, $bytes, $offset));

        return $this->isBigInt() || $this === self::Float32 || $this === self::Float64 ? array_map($this->fromPacked(...), $values) : $values;
    }

    private function fromPacked(int|float $value): int|float|JsBigInt
    {
        return match (true) {
            is_float($value) => Conversions::normalize($value),
            $this === self::BigInt64 => JsBigInt::fromInteger($value),
            $this === self::BigUint64 => JsBigInt::fromInteger($value)->asUnsigned(64),
            default => $value,
        };
    }

    public function pack(int|float|JsBigInt $value): string
    {
        return match ($this) {
            self::Float32, self::Float64 => pack($this->code(), (float) $value),
            self::BigInt64, self::BigUint64 => pack('q', $value->asSigned(64)->toInteger()),
            self::Uint8Clamped => chr(is_float($value) && is_nan($value) ? 0 : (int) round(max(0, min(255, $value)), 0, PHP_ROUND_HALF_EVEN)),
            self::Int8, self::Uint8 => chr(Conversions::toInt32($value) & 0xFF),
            self::Int16, self::Uint16 => pack('v', Conversions::toInt32($value) & 0xFFFF),
            default => pack('V', Conversions::toInt32($value) & 0xFFFFFFFF),
        };
    }
}
