<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Counters
{
    private const ROMAN = ['m' => 1000, 'cm' => 900, 'd' => 500, 'cd' => 400, 'c' => 100, 'xc' => 90, 'l' => 50, 'xl' => 40, 'x' => 10, 'ix' => 9, 'v' => 5, 'iv' => 4, 'i' => 1];

    /** @var array<string,list<array{int,int}>> pairs of depth and value */
    private array $scopes = [];
    public private(set) bool $isUsed = false;

    /** @param array<string,mixed> $style */
    public function update(array $style, int $depth): void
    {
        foreach (self::parse($style['counter-reset'] ?? 'none', 0) as $name => $value) {
            $this->closeDeeper($name, $depth);
            $this->scopes[$name][] = [$depth, $value];
            $this->isUsed = true;
        }
        foreach (self::parse($style['counter-increment'] ?? 'none', 1) as $name => $value) {
            $this->assign($name, $depth, $this->last($name) + $value);
        }
        foreach (self::parse($style['counter-set'] ?? 'none', 0) as $name => $value) {
            $this->assign($name, $depth, $value);
        }
    }

    public function leave(int $depth): void
    {
        foreach ($this->scopes as $name => $scopes) {
            $this->closeDeeper((string) $name, $depth + 1);
        }
    }

    private function closeDeeper(string $name, int $depth): void
    {
        while (($this->scopes[$name] ?? []) !== [] && array_last($this->scopes[$name])[0] >= $depth) {
            array_pop($this->scopes[$name]);
        }
    }

    private function assign(string $name, int $depth, int $value): void
    {
        $this->isUsed = true;
        if (($this->scopes[$name] ?? []) === []) {
            $this->scopes[$name] = [[$depth, 0]];
        }
        $this->scopes[$name][count($this->scopes[$name]) - 1][1] = $value;
    }

    private function last(string $name): int
    {
        return array_last($this->scopes[$name] ?? [])[1] ?? 0;
    }

    public function format(string $name, string $style): string
    {
        $this->isUsed = true;

        return self::represent($this->last($name), $style);
    }

    public function formatAll(string $name, string $separator, string $style): string
    {
        $this->isUsed = true;
        $values = array_column($this->scopes[$name] ?? [[0, 0]], 1);

        return implode($separator, array_map(static fn(int $value) => self::represent($value, $style), $values));
    }

    /** @return array<string,int> */
    private static function parse(string $source, int $default): array
    {
        $counters = [];
        $name = null;
        foreach ($source === 'none' ? [] : Splitter::split($source, ' ') as $part) {
            if (is_numeric($part) && $name !== null) {
                $counters[$name] = (int) $part;
            } else {
                $name = $part;
                $counters[$name] = $default;
            }
        }

        return $counters;
    }

    public static function represent(int $value, string $style): string
    {
        return match ($style) {
            'none' => '',
            'disc' => "\u{2022}",
            'circle' => "\u{25e6}",
            'square' => "\u{25aa}",
            'decimal-leading-zero' => sprintf('%02d', $value),
            'lower-alpha', 'lower-latin' => self::alphabetic($value),
            'upper-alpha', 'upper-latin' => strtoupper(self::alphabetic($value)),
            'lower-roman' => self::roman($value),
            'upper-roman' => strtoupper(self::roman($value)),
            default => (string) $value,
        };
    }

    private static function alphabetic(int $value): string
    {
        $text = $value > 0 ? '' : (string) $value;
        for (; $value > 0; $value = intdiv($value - 1, 26)) {
            $text = chr(97 + ($value - 1) % 26) . $text;
        }

        return $text;
    }

    private static function roman(int $value): string
    {
        if ($value <= 0 || $value > 3999) {
            return (string) $value;
        }
        $text = '';
        foreach (self::ROMAN as $numeral => $amount) {
            $text .= str_repeat($numeral, intdiv($value, $amount));
            $value %= $amount;
        }

        return $text;
    }
}
