<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class PathParser
{
    private const COMMAND = '/([MmZzLlHhVvCcSsQqTtAa])([^MmZzLlHhVvCcSsQqTtAa]*)/';
    private const NUMBER = '([+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)[\s,]*';
    private const ARC = '/' . self::NUMBER . self::NUMBER . self::NUMBER . '([01])[\s,]*([01])[\s,]*' . self::NUMBER . self::NUMBER . '/';
    private const ARGUMENTS = ['M' => 2, 'L' => 2, 'H' => 1, 'V' => 1, 'C' => 6, 'S' => 4, 'Q' => 4, 'T' => 2, 'A' => 7];
    private const CACHE_SIZE = 500;

    /** @var array<string,list<non-empty-list<string|float>>> */
    private static array $cache = [];

    /** @var list<non-empty-list<string|float>> */
    private array $segments = [];
    private float $x = 0.0;
    private float $y = 0.0;
    private float $startX = 0.0;
    private float $startY = 0.0;
    /** @var ?array{float,float} */
    private ?array $cubicControl = null;
    /** @var ?array{float,float} */
    private ?array $quadraticControl = null;

    public static function build(string $source, PathBuilder $builder): void
    {
        foreach (self::parse($source) as $segment) {
            match ($segment[0]) {
                'M' => $builder->moveTo($segment[1], $segment[2]),
                'L' => $builder->lineTo($segment[1], $segment[2]),
                'C' => $builder->cubicTo($segment[1], $segment[2], $segment[3], $segment[4], $segment[5], $segment[6]),
                'Q' => $builder->quadraticTo($segment[1], $segment[2], $segment[3], $segment[4]),
                'A' => $builder->arcTo($segment[1], $segment[2], $segment[3], $segment[4] === 1.0, $segment[5] === 1.0, $segment[6], $segment[7]),
                'Z' => $builder->close(),
            };
        }
    }

    /** @return list<non-empty-list<string|float>> */
    private static function parse(string $source): array
    {
        if (!isset(self::$cache[$source])) {
            if (count(self::$cache) >= self::CACHE_SIZE) {
                self::$cache = [];
            }
            $parser = new self();
            $parser->run($source);
            self::$cache[$source] = $parser->segments;
        }

        return self::$cache[$source];
    }

    private function run(string $source): void
    {
        preg_match_all(self::COMMAND, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $index => [, $letter, $arguments]) {
            $command = strtoupper($letter);
            if ($index === 0 && $command !== 'M') {
                return;
            }
            if ($command === 'Z') {
                $this->close();
                continue;
            }
            $values = $command === 'A' ? self::arcArguments($arguments) : Numbers::parseList($arguments);
            foreach (array_chunk($values, self::ARGUMENTS[$command]) as $chunk) {
                if (count($chunk) < self::ARGUMENTS[$command]) {
                    return;
                }
                $this->add($command, $letter !== $command, $chunk);
                $command = $command === 'M' ? 'L' : $command;
                $letter = $letter === 'M' || $letter === 'm' ? ($letter === 'M' ? 'L' : 'l') : $letter;
            }
        }
    }

    /** @return list<float> */
    private static function arcArguments(string $source): array
    {
        preg_match_all(self::ARC, $source, $matches, PREG_SET_ORDER);
        $values = [];
        foreach ($matches as $match) {
            array_push($values, ...array_map(floatval(...), array_slice($match, 1)));
        }

        return $values;
    }

    /** @param list<float> $values */
    private function add(string $command, bool $isRelative, array $values): void
    {
        $originX = $isRelative ? $this->x : 0.0;
        $originY = $isRelative ? $this->y : 0.0;
        if ($command === 'H') {
            $this->lineTo($originX + $values[0], $this->y);

            return;
        }
        if ($command === 'V') {
            $this->lineTo($this->x, $originY + $values[0]);

            return;
        }
        if ($command === 'A') {
            $this->segments[] = ['A', $values[0], $values[1], $values[2], $values[3], $values[4], $originX + $values[5], $originY + $values[6]];
            $this->finishSegment($originX + $values[5], $originY + $values[6]);

            return;
        }
        foreach ($values as $index => $value) {
            $values[$index] = $value + ($index % 2 === 0 ? $originX : $originY);
        }
        match ($command) {
            'M' => $this->moveTo($values[0], $values[1]),
            'L' => $this->lineTo($values[0], $values[1]),
            'C' => $this->cubicTo(...$values),
            'S' => $this->cubicTo(...self::reflect($this->cubicControl, $this->x, $this->y), ...$values),
            'Q' => $this->quadraticTo(...$values),
            'T' => $this->quadraticTo(...self::reflect($this->quadraticControl, $this->x, $this->y), ...$values),
        };
    }

    /**
     * @param ?array{float,float} $control
     * @return array{float,float}
     */
    private static function reflect(?array $control, float $x, float $y): array
    {
        return $control === null ? [$x, $y] : [2 * $x - $control[0], 2 * $y - $control[1]];
    }

    private function moveTo(float $x, float $y): void
    {
        $this->segments[] = ['M', $x, $y];
        $this->startX = $x;
        $this->startY = $y;
        $this->finishSegment($x, $y);
    }

    private function lineTo(float $x, float $y): void
    {
        $this->segments[] = ['L', $x, $y];
        $this->finishSegment($x, $y);
    }

    private function cubicTo(float $x1, float $y1, float $x2, float $y2, float $x, float $y): void
    {
        $this->segments[] = ['C', $x1, $y1, $x2, $y2, $x, $y];
        $this->finishSegment($x, $y);
        $this->cubicControl = [$x2, $y2];
    }

    private function quadraticTo(float $controlX, float $controlY, float $x, float $y): void
    {
        $this->segments[] = ['Q', $controlX, $controlY, $x, $y];
        $this->finishSegment($x, $y);
        $this->quadraticControl = [$controlX, $controlY];
    }

    private function close(): void
    {
        $this->segments[] = ['Z'];
        $this->finishSegment($this->startX, $this->startY);
    }

    private function finishSegment(float $x, float $y): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->cubicControl = $this->quadraticControl = null;
    }
}
