<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class NthPattern
{
    private function __construct(private int $step, private int $offset) {}

    public static function parse(string $source): ?self
    {
        $source = str_replace([' ', 'even', 'odd'], ['', '2n', '2n+1'], strtolower($source));
        if (!preg_match('/^(?:([+-]?\d*)n)?([+-]?\d+)?$/', $source, $match, PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        return new self(self::parseStep($match[1] ?? null), (int) ($match[2] ?? 0));
    }

    private static function parseStep(?string $coefficient): int
    {
        if ($coefficient === null) {
            return 0;
        }

        return (int) (is_numeric($coefficient) ? $coefficient : $coefficient . '1');
    }

    public function matches(int $position): bool
    {
        $distance = $position - $this->offset;
        if ($this->step === 0) {
            return $distance === 0;
        }

        return $distance % $this->step === 0 && intdiv($distance, $this->step) >= 0;
    }
}
