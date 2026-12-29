<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class BigMagnitude
{
    private const BITS = 24;
    private const MASK = 0xFFFFFF;
    private const DIGIT_GROUP = 7;
    private const DIGIT_BASE = 10_000_000;

    /** @return list<int> */
    public static function fromInteger(int $value): array
    {
        $limbs = [];
        for (; $value > 0; $value >>= self::BITS) {
            $limbs[] = $value & self::MASK;
        }

        return $limbs;
    }

    /** @return list<int> */
    public static function fromDigits(string $digits, int $radix): array
    {
        $group = $radix === 10 ? self::DIGIT_GROUP : 4;
        $limbs = [];
        $digits = str_pad($digits, (int) ceil(strlen($digits) / $group) * $group, '0', STR_PAD_LEFT);
        foreach (str_split($digits, $group) as $chunk) {
            $limbs = self::multiplyAdd($limbs, $radix ** $group, intval($chunk, $radix));
        }

        return $limbs;
    }

    /**
     * @param list<int> $limbs
     * @return list<int>
     */
    private static function multiplyAdd(array $limbs, int $factor, int $carry): array
    {
        foreach ($limbs as $index => $limb) {
            $carry += $limb * $factor;
            $limbs[$index] = $carry & self::MASK;
            $carry >>= self::BITS;
        }
        for (; $carry > 0; $carry >>= self::BITS) {
            $limbs[] = $carry & self::MASK;
        }

        return $limbs;
    }

    /** @param list<int> $limbs */
    public static function toDigits(array $limbs, int $radix): string
    {
        if ($limbs === []) {
            return '0';
        }
        $group = $radix === 10 ? self::DIGIT_GROUP : 4;
        $base = $radix ** $group;
        $chunks = [];
        while ($limbs !== []) {
            [$limbs, $remainder] = self::divideSmall($limbs, $base);
            $chunks[] = str_pad(base_convert((string) $remainder, 10, $radix), $group, '0', STR_PAD_LEFT);
        }

        return ltrim(implode('', array_reverse($chunks)), '0');
    }

    /**
     * @param list<int> $limbs
     * @return array{list<int>,int}
     */
    private static function divideSmall(array $limbs, int $divisor): array
    {
        $remainder = 0;
        for ($index = count($limbs) - 1; $index >= 0; $index--) {
            $current = $remainder << self::BITS | $limbs[$index];
            $limbs[$index] = intdiv($current, $divisor);
            $remainder = $current % $divisor;
        }

        return [self::trim($limbs), $remainder];
    }

    /**
     * @param list<int> $limbs
     * @return list<int>
     */
    private static function trim(array $limbs): array
    {
        for ($last = count($limbs) - 1; $last >= 0 && $limbs[$last] === 0; $last--) {
            unset($limbs[$last]);
        }

        return array_values($limbs);
    }

    /**
     * @param list<int> $left
     * @param list<int> $right
     */
    public static function compare(array $left, array $right): int
    {
        if (count($left) !== count($right)) {
            return count($left) <=> count($right);
        }
        for ($index = count($left) - 1; $index >= 0; $index--) {
            if ($left[$index] !== $right[$index]) {
                return $left[$index] <=> $right[$index];
            }
        }

        return 0;
    }

    /**
     * @param list<int> $left
     * @param list<int> $right
     * @return list<int>
     */
    public static function add(array $left, array $right): array
    {
        $result = [];
        $carry = 0;
        for ($index = 0, $count = max(count($left), count($right)); $index < $count; $index++) {
            $carry += ($left[$index] ?? 0) + ($right[$index] ?? 0);
            $result[] = $carry & self::MASK;
            $carry >>= self::BITS;
        }
        if ($carry > 0) {
            $result[] = $carry;
        }

        return $result;
    }

    /**
     * @param list<int> $left
     * @param list<int> $right
     * @return list<int>
     */
    public static function subtract(array $left, array $right): array
    {
        $borrow = 0;
        foreach ($left as $index => $limb) {
            $difference = $limb - ($right[$index] ?? 0) - $borrow;
            $borrow = $difference < 0 ? 1 : 0;
            $left[$index] = $difference & self::MASK;
        }

        return self::trim($left);
    }

    /**
     * @param list<int> $left
     * @param list<int> $right
     * @return list<int>
     */
    public static function multiply(array $left, array $right): array
    {
        if ($left === [] || $right === []) {
            return [];
        }
        $result = array_fill(0, count($left) + count($right), 0);
        foreach ($left as $row => $factor) {
            $carry = 0;
            foreach ($right as $column => $limb) {
                $carry += $result[$row + $column] + $factor * $limb;
                $result[$row + $column] = $carry & self::MASK;
                $carry >>= self::BITS;
            }
            $result[$row + count($right)] = $carry;
        }

        return self::trim($result);
    }

    /**
     * @param list<int> $left
     * @param list<int> $right
     * @return array{list<int>,list<int>}
     */
    public static function divide(array $left, array $right): array
    {
        if (count($right) === 1) {
            [$quotient, $remainder] = self::divideSmall($left, $right[0]);
            return [$quotient, self::fromInteger($remainder)];
        }
        $quotient = $remainder = [];
        for ($bit = self::bitLength($left) - 1; $bit >= 0; $bit--) {
            $remainder = self::shiftLeft($remainder, 1);
            if (self::hasBit($left, $bit)) {
                $remainder = self::add($remainder, [1]);
            }
            $quotient[$bit] = '0';
            if (self::compare($remainder, $right) >= 0) {
                $remainder = self::subtract($remainder, $right);
                $quotient[$bit] = '1';
            }
        }

        return [self::fromBits(implode('', $quotient)), $remainder];
    }

    /** @return list<int> */
    private static function fromBits(string $bits): array
    {
        $limbs = array_map(bindec(...), array_map(strrev(...), str_split(strrev($bits), self::BITS)));

        return self::trim($limbs);
    }

    /** @param list<int> $limbs */
    public static function bitLength(array $limbs): int
    {
        return $limbs === [] ? 0 : (count($limbs) - 1) * self::BITS + strlen(decbin($limbs[count($limbs) - 1]));
    }

    /** @param list<int> $limbs */
    private static function hasBit(array $limbs, int $bit): bool
    {
        return (($limbs[intdiv($bit, self::BITS)] ?? 0) >> $bit % self::BITS & 1) === 1;
    }

    /**
     * @param list<int> $limbs
     * @return list<int>
     */
    public static function shiftLeft(array $limbs, int $bits): array
    {
        if ($limbs === []) {
            return [];
        }
        $shifted = self::multiplyAdd($limbs, 1 << $bits % self::BITS, 0);
        $padding = intdiv($bits, self::BITS);

        return $padding === 0 ? $shifted : [...array_fill(0, $padding, 0), ...$shifted];
    }

    /**
     * @param list<int> $limbs
     * @return list<int>
     */
    public static function shiftRight(array $limbs, int $bits): array
    {
        $limbs = array_slice($limbs, intdiv($bits, self::BITS));

        return $limbs === [] ? [] : self::divideSmall($limbs, 1 << $bits % self::BITS)[0];
    }

    /**
     * @param list<int> $limbs
     * @return list<int>
     */
    public static function twosComplement(array $limbs, int $count): array
    {
        $result = [];
        $carry = 1;
        for ($index = 0; $index < $count; $index++) {
            $carry += ~($limbs[$index] ?? 0) & self::MASK;
            $result[] = $carry & self::MASK;
            $carry >>= self::BITS;
        }

        return $result;
    }

    /**
     * @param list<int> $limbs
     * @return list<int>
     */
    public static function normalize(array $limbs): array
    {
        return self::trim($limbs);
    }

    /** @param list<int> $limbs */
    public static function toFloat(array $limbs): float
    {
        $dropped = max(0, self::bitLength($limbs) - 62);
        $top = self::shiftRight($limbs, $dropped);
        $value = 0;
        for ($index = count($top) - 1; $index >= 0; $index--) {
            $value = $value << self::BITS | $top[$index];
        }
        if ($dropped > 0 && self::compare(self::shiftLeft($top, $dropped), $limbs) !== 0) {
            $value |= 1;
        }

        return (float) $value * 2.0 ** $dropped;
    }
}
