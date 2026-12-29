<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Variation;

use Phpromium\Graphics\BinaryReader;

final class VariationAxes
{
    private const FIXED_ONE = 65536;
    private const NORMALIZED_ONE = 16384;

    /**
     * @param list<array{tag:string,minimum:float,default:float,maximum:float}> $axes
     * @param list<list<array{float,float}>> $segments
     */
    private function __construct(private readonly array $axes, private readonly array $segments) {}

    public static function parse(string $axisTable, ?string $segmentTable): self
    {
        $reader = new BinaryReader($axisTable);
        $position = $reader->uint16At(4);
        $size = $reader->uint16At(10);
        $axes = [];
        for ($index = 0, $count = $reader->uint16At(8); $index < $count; $index++, $position += $size) {
            $axes[] = [
                'tag' => substr($axisTable, $position, 4),
                'minimum' => $reader->int32At($position + 4) / self::FIXED_ONE,
                'default' => $reader->int32At($position + 8) / self::FIXED_ONE,
                'maximum' => $reader->int32At($position + 12) / self::FIXED_ONE,
            ];
        }

        return new self($axes, $segmentTable === null ? [] : self::parseSegments($segmentTable, count($axes)));
    }

    /** @return list<list<array{float,float}>> */
    private static function parseSegments(string $table, int $axisCount): array
    {
        $reader = new BinaryReader($table, 8);
        $segments = [];
        for ($axis = 0; $axis < $axisCount; $axis++) {
            $points = [];
            for ($left = $reader->uint16(); $left > 0; $left--) {
                $points[] = [$reader->int16() / self::NORMALIZED_ONE, $reader->int16() / self::NORMALIZED_ONE];
            }
            $segments[] = $points;
        }

        return $segments;
    }

    public function has(string $tag): bool
    {
        return in_array($tag, array_column($this->axes, 'tag'), true);
    }

    /**
     * @param array<string,float> $settings
     * @return list<float>
     */
    public function normalize(array $settings): array
    {
        $coordinates = [];
        foreach ($this->axes as $index => $axis) {
            $value = max($axis['minimum'], min($axis['maximum'], $settings[$axis['tag']] ?? $axis['default']));
            $range = $value < $axis['default'] ? $axis['default'] - $axis['minimum'] : $axis['maximum'] - $axis['default'];
            $position = $range > 0 ? ($value - $axis['default']) / $range : 0.0;
            $coordinates[] = round(self::mapSegment($this->segments[$index] ?? [], $position) * self::NORMALIZED_ONE) / self::NORMALIZED_ONE;
        }

        return $coordinates;
    }

    /** @param list<array{float,float}> $points */
    private static function mapSegment(array $points, float $position): float
    {
        foreach ($points as $index => [$from, $to]) {
            if ($position > $from) {
                continue;
            }
            if ($position === $from || $index === 0) {
                return $to;
            }
            [$previousFrom, $previousTo] = $points[$index - 1];

            return $previousTo + ($position - $previousFrom) * ($to - $previousTo) / ($from - $previousFrom);
        }

        return $position;
    }
}
