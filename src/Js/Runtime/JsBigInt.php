<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsBigInt
{
    private const LIMB_BITS = 24;

    /** @param list<int> $limbs */
    private function __construct(private readonly bool $isNegative, private readonly array $limbs) {}

    /** @param list<int> $limbs */
    private static function of(bool $isNegative, array $limbs): self
    {
        return new self($isNegative && $limbs !== [], $limbs);
    }

    public static function fromInteger(int $value): self
    {
        if ($value === PHP_INT_MIN) {
            return self::parse('-9223372036854775808');
        }

        return self::of($value < 0, BigMagnitude::fromInteger(abs($value)));
    }

    public static function fromFloat(float $value): self
    {
        $exponent = max(0, (int) floor(log(abs($value) ?: 1, 2)) - 61);

        return self::of($value < 0, BigMagnitude::shiftLeft(BigMagnitude::fromInteger((int) (abs($value) / 2 ** $exponent)), $exponent));
    }

    public static function parse(string $text): ?self
    {
        if (!preg_match('/^\s*(?:([+-]?)(\d+)|0x([\da-f]+)|0o([0-7]+)|0b([01]+))?\s*$/iD', $text, $match, PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        return match (true) {
            $match[3] !== null => self::of(false, BigMagnitude::fromDigits($match[3], 16)),
            $match[4] !== null => self::of(false, BigMagnitude::fromDigits($match[4], 8)),
            $match[5] !== null => self::of(false, BigMagnitude::fromDigits($match[5], 2)),
            default => self::of($match[1] === '-', BigMagnitude::fromDigits($match[2] ?? '0', 10)),
        };
    }

    public function isZero(): bool
    {
        return $this->limbs === [];
    }

    public function isNegative(): bool
    {
        return $this->isNegative;
    }

    public function toString(int $radix = 10): string
    {
        return ($this->isNegative ? '-' : '') . BigMagnitude::toDigits($this->limbs, $radix);
    }

    public function toNumber(): int|float
    {
        $value = BigMagnitude::toFloat($this->limbs);

        return Conversions::normalize($this->isNegative ? -$value : $value);
    }

    public function toInteger(): int
    {
        $value = 0;
        foreach (array_reverse($this->limbs) as $limb) {
            $value = $value << self::LIMB_BITS | $limb;
        }

        return $this->isNegative && $value !== PHP_INT_MIN ? -$value : $value;
    }

    public function compare(self $other): int
    {
        if ($this->isNegative !== $other->isNegative) {
            return $this->isNegative ? -1 : 1;
        }
        $order = BigMagnitude::compare($this->limbs, $other->limbs);

        return $this->isNegative ? -$order : $order;
    }

    public function negate(): self
    {
        return self::of(!$this->isNegative, $this->limbs);
    }

    public function add(self $other): self
    {
        if ($this->isNegative === $other->isNegative) {
            return self::of($this->isNegative, BigMagnitude::add($this->limbs, $other->limbs));
        }

        return BigMagnitude::compare($this->limbs, $other->limbs) >= 0
            ? self::of($this->isNegative, BigMagnitude::subtract($this->limbs, $other->limbs))
            : self::of($other->isNegative, BigMagnitude::subtract($other->limbs, $this->limbs));
    }

    public function subtract(self $other): self
    {
        return $this->add($other->negate());
    }

    public function multiply(self $other): self
    {
        return self::of($this->isNegative !== $other->isNegative, BigMagnitude::multiply($this->limbs, $other->limbs));
    }

    public function divide(self $other): self
    {
        return self::of($this->isNegative !== $other->isNegative, BigMagnitude::divide($this->limbs, $other->limbs)[0]);
    }

    public function modulo(self $other): self
    {
        return self::of($this->isNegative, BigMagnitude::divide($this->limbs, $other->limbs)[1]);
    }

    public function power(int $exponent): self
    {
        $result = self::fromInteger(1);
        for ($base = $this; $exponent > 0; $exponent >>= 1) {
            if (($exponent & 1) === 1) {
                $result = $result->multiply($base);
            }
            $base = $exponent > 1 ? $base->multiply($base) : $base;
        }

        return $result;
    }

    public function shiftLeft(int $bits): self
    {
        if ($bits >= 0) {
            return self::of($this->isNegative, BigMagnitude::shiftLeft($this->limbs, $bits));
        }
        $shifted = BigMagnitude::shiftRight($this->limbs, -$bits);
        $isExact = BigMagnitude::compare(BigMagnitude::shiftLeft($shifted, -$bits), $this->limbs) === 0;

        return self::of($this->isNegative, $this->isNegative && !$isExact ? BigMagnitude::add($shifted, [1]) : $shifted);
    }

    /** @param callable(int, int): int $operation */
    public function combine(self $other, callable $operation): self
    {
        $count = max(count($this->limbs), count($other->limbs)) + 1;
        $left = $this->twosComplement($count);
        $right = $other->twosComplement($count);
        $result = [];
        foreach ($left as $index => $limb) {
            $result[] = $operation($limb, $right[$index]);
        }
        $isNegative = ($result[$count - 1] >> self::LIMB_BITS - 1) === 1;

        return self::of($isNegative, BigMagnitude::normalize($isNegative ? BigMagnitude::twosComplement($result, $count) : $result));
    }

    /** @return list<int> */
    private function twosComplement(int $count): array
    {
        return $this->isNegative ? BigMagnitude::twosComplement($this->limbs, $count) : array_pad($this->limbs, $count, 0);
    }

    public function asUnsigned(int $bits): self
    {
        $modulus = self::fromInteger(1)->shiftLeft($bits);
        $remainder = $this->modulo($modulus);

        return $remainder->isNegative ? $remainder->add($modulus) : $remainder;
    }

    public function asSigned(int $bits): self
    {
        if ($bits === 0) {
            return self::fromInteger(0);
        }
        $value = $this->asUnsigned($bits);

        return BigMagnitude::bitLength($value->limbs) === $bits ? $value->subtract(self::fromInteger(1)->shiftLeft($bits)) : $value;
    }
}
