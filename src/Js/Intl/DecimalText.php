<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

final class DecimalText
{
    private function __construct(public readonly bool $isNegative, public readonly string $whole, public readonly string $fraction) {}

    public static function parse(string $number): self
    {
        preg_match('/^(-?)(\d*)(?:\.(\d*))?(?:e([+-]?\d+))?$/iD', $number, $match);
        $decimal = new self($match[1] === '-', ltrim($match[2], '0'), rtrim($match[3] ?? '', '0'));

        return $decimal->shift((int) ($match[4] ?? 0));
    }

    public function shift(int $places): self
    {
        if ($places === 0) {
            return $this;
        }
        $digits = $places > 0
            ? $this->whole . str_pad($this->fraction, $places, '0')
            : str_pad($this->whole, -$places, '0', STR_PAD_LEFT) . $this->fraction;
        $position = $places > 0 ? strlen($this->whole) + $places : max(0, strlen($this->whole) + $places);

        return new self($this->isNegative, ltrim(substr($digits, 0, $position), '0'), rtrim(substr($digits, $position), '0'));
    }

    public function isZero(): bool
    {
        return $this->whole === '' && $this->fraction === '';
    }

    public function roundFraction(int $places): self
    {
        if (strlen($this->fraction) <= $places) {
            return $this;
        }
        $kept = $this->whole . substr($this->fraction, 0, $places);
        if ($this->fraction[$places] >= '5') {
            $kept = self::increment($kept);
        }
        $kept = str_pad($kept, $places, '0', STR_PAD_LEFT);

        return new self($this->isNegative, ltrim(substr($kept, 0, strlen($kept) - $places), '0'), rtrim(substr($kept, strlen($kept) - $places), '0'));
    }

    public function roundSignificant(int $digits): self
    {
        $leadingZeros = $this->whole === '' ? strspn($this->fraction, '0') : -strlen($this->whole);
        $places = $digits + $leadingZeros;

        return $places >= 0 ? $this->roundFraction($places) : $this->shift($places)->roundFraction(0)->shift(-$places);
    }

    private static function increment(string $digits): string
    {
        for ($index = strlen($digits) - 1; $index >= 0; $index--) {
            if ($digits[$index] !== '9') {
                $digits[$index] = (string) ((int) $digits[$index] + 1);
                return $digits;
            }
            $digits[$index] = '0';
        }

        return "1$digits";
    }
}
