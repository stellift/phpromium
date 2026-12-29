<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;

final class Shadow
{
    private const MAX_CACHED = 2000;

    /** @var array<string,list<Shadow>> */
    private static array $parsed = [];

    /** @param array{int,int,int,float} $color */
    private function __construct(
        public readonly float $offsetX,
        public readonly float $offsetY,
        public readonly float $blur,
        public readonly float $spread,
        public readonly array $color,
        public readonly bool $isInset,
    ) {}

    public float $deviation {
        get => $this->blur / 2;
    }

    public float $reach {
        get => $this->isInset ? 0.0 : $this->blur * 1.5 + max(0.0, $this->spread) + max(abs($this->offsetX), abs($this->offsetY));
    }

    /** @return list<Shadow> */
    public static function parseList(string $value, float $fontSize, string $currentColor): array
    {
        if ($value === 'none' || $value === '') {
            return [];
        }
        if (count(self::$parsed) >= self::MAX_CACHED) {
            self::$parsed = [];
        }

        return self::$parsed["$value|$fontSize|$currentColor"] ??= array_values(array_filter(array_map(
            static fn(string $source) => self::parse($source, $fontSize, $currentColor),
            Splitter::split($value, ','),
        )));
    }

    private static function parse(string $source, float $fontSize, string $currentColor): ?self
    {
        $lengths = [];
        $color = null;
        $isInset = false;
        foreach (Splitter::split($source, ' ') as $part) {
            $length = Length::resolve($part, $fontSize, 0);
            if ($length !== null) {
                $lengths[] = $length;
            } elseif (strtolower($part) === 'inset') {
                $isInset = true;
            } else {
                $color = StyleColor::parse($part, $currentColor);
            }
        }
        $color ??= StyleColor::parse('currentcolor', $currentColor);

        return count($lengths) < 2 || $color[3] <= 0
            ? null
            : new self($lengths[0], $lengths[1], max(0.0, $lengths[2] ?? 0.0), $lengths[3] ?? 0.0, $color, $isInset);
    }
}
