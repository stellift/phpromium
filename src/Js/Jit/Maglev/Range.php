<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Runtime\Conversions;

final readonly class Range
{
    private const MAX_SAFE = Conversions::MAX_SAFE_INTEGER;

    public function __construct(public int $min, public int $max) {}

    public static function int32(): self
    {
        return new self(TaggedValue::MIN_INT32, TaggedValue::MAX_INT32);
    }

    public static function uint32(): self
    {
        return new self(0, 0xFFFF_FFFF);
    }

    public function isSafeInteger(): bool
    {
        return $this->min >= -self::MAX_SAFE && $this->max <= self::MAX_SAFE;
    }

    public function add(self $other): self
    {
        return new self($this->min + $other->min, $this->max + $other->max);
    }

    public function subtract(self $other): self
    {
        return new self($this->min - $other->max, $this->max - $other->min);
    }

    public function multiply(self $other): ?self
    {
        $products = [$this->min * $other->min, $this->min * $other->max, $this->max * $other->min, $this->max * $other->max];

        return array_all($products, static fn(int|float $product) => is_int($product)) ? new self(min($products), max($products)) : null;
    }
}
