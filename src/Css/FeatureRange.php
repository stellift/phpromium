<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class FeatureRange
{
    private const PREFIXED = '/^(-webkit-)?(min|max)-([\w-]+)\s*:\s*(.+)$/';
    private const EXACT = '/^([\w-]+)\s*:\s*(.+)$/';
    private const COMPARISON = '/^([^<>=]+?)\s*([<>]=?|=)\s*([^<>=]+?)(?:\s*([<>]=?)\s*([^<>=]+))?$/';
    private const FONT_SIZE = 16.0;
    private const DOTS_PER_INCH = 96;
    private const MIRRORED = ['<' => '>', '<=' => '>=', '>' => '<', '>=' => '<=', '=' => '='];
    private const TOLERANCE = 1e-6;

    /** @param array<string,float> $measures */
    public function __construct(private readonly array $measures) {}

    public function test(string $feature): ?bool
    {
        $feature = strtolower(trim($feature));
        if (isset($this->measures[$feature])) {
            return $this->measures[$feature] > 0;
        }
        if (preg_match(self::PREFIXED, $feature, $match)) {
            return $this->compare("$match[1]$match[3]", $match[2] === 'min' ? '>=' : '<=', $match[4]);
        }
        if (preg_match(self::EXACT, $feature, $match)) {
            return $this->compare($match[1], '=', $match[2]);
        }
        if (!preg_match(self::COMPARISON, $feature, $match)) {
            return null;
        }
        if (isset($match[5])) {
            return $this->testInterval($match);
        }

        return isset($this->measures[$match[1]])
            ? $this->compare($match[1], $match[2], $match[3])
            : $this->compare($match[3], self::MIRRORED[$match[2]], $match[1]);
    }

    /** @param array<int,string> $match */
    private function testInterval(array $match): ?bool
    {
        $lower = $this->compare($match[3], self::MIRRORED[$match[2]], $match[1]);
        $upper = $this->compare($match[3], $match[4], $match[5]);

        return $lower === null || $upper === null ? null : $lower && $upper;
    }

    private function compare(string $name, string $operator, string $limit): ?bool
    {
        $actual = $this->measures[$name] ?? null;
        $expected = self::parseLimit($limit);
        if ($actual === null || $expected === null) {
            return null;
        }

        return match ($operator) {
            '>=' => $actual >= $expected - self::TOLERANCE,
            '<=' => $actual <= $expected + self::TOLERANCE,
            '>' => $actual > $expected + self::TOLERANCE,
            '<' => $actual < $expected - self::TOLERANCE,
            default => abs($actual - $expected) < self::TOLERANCE,
        };
    }

    private static function parseLimit(string $limit): ?float
    {
        $limit = trim($limit);
        if (is_numeric($limit)) {
            return (float) $limit;
        }
        if (preg_match('~^([\d.]+)\s*/\s*([\d.]+)$~', $limit, $match)) {
            return (float) $match[2] > 0 ? (float) $match[1] / (float) $match[2] : INF;
        }
        if (preg_match('/^([\d.]+)(dppx|x|dpi|dpcm)$/', $limit, $match)) {
            return (float) $match[1] / match ($match[2]) {
                'dpi' => self::DOTS_PER_INCH,
                'dpcm' => self::DOTS_PER_INCH / 2.54,
                default => 1,
            };
        }

        return Length::resolveIndependently($limit, self::FONT_SIZE);
    }
}
