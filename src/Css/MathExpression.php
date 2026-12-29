<?php

declare(strict_types=1);

namespace Phpromium\Css;

use DivisionByZeroError;
use RuntimeException;

final class MathExpression
{
    private const TOKEN = '/[a-z][a-z-]*(?=\()|(?<![\w%).])[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?[a-z%]*|[-+*\/(),]|[a-z][a-z-]*/i';
    private const FUNCTIONS = ['calc', 'min', 'max', 'clamp', 'round', 'mod', 'rem', 'abs', 'sign', 'hypot', 'sqrt', 'pow'];
    private const ROUNDING_STRATEGIES = ['nearest', 'up', 'down', 'to-zero'];
    private const CONSTANTS = ['pi' => M_PI, 'e' => M_E, 'infinity' => INF];

    private int $position = 0;

    /** @param list<string> $tokens */
    private function __construct(
        private readonly array $tokens,
        private readonly float $fontSize,
        private readonly ?float $percentageBase,
    ) {}

    public static function evaluate(string $source, float $fontSize, ?float $percentageBase): ?float
    {
        preg_match_all(self::TOKEN, preg_replace('/\s+([+-])\s+/', ' $1 ', $source), $matches);
        try {
            return (new self($matches[0], $fontSize, $percentageBase))->evaluateSum();
        } catch (RuntimeException|DivisionByZeroError) {
            return null;
        }
    }

    private function evaluateSum(): float
    {
        $sum = $this->evaluateProduct();
        while (($operator = $this->consumeOperator('+', '-')) !== null) {
            $term = $this->evaluateProduct();
            $sum += $operator === '+' ? $term : -$term;
        }

        return $sum;
    }

    private function evaluateProduct(): float
    {
        $product = $this->evaluateOperand();
        while (($operator = $this->consumeOperator('*', '/')) !== null) {
            $factor = $this->evaluateOperand();
            $product = $operator === '*' ? $product * $factor : $product / $factor;
        }

        return $product;
    }

    private function evaluateOperand(): float
    {
        $token = $this->tokens[$this->position++] ?? throw new RuntimeException('Unexpected end of expression');
        if (is_numeric($token)) {
            return (float) $token;
        }
        if ($token === '(') {
            return $this->evaluateArguments()[0];
        }
        $name = strtolower($token);
        if (in_array($name, self::FUNCTIONS, true)) {
            $this->position++;
            return $this->call($name);
        }

        return self::CONSTANTS[$name]
            ?? Length::resolve($token, $this->fontSize, $this->percentageBase)
            ?? throw new RuntimeException("Invalid operand: $token");
    }

    /** @return non-empty-list<float> */
    private function evaluateArguments(): array
    {
        $arguments = [$this->evaluateSum()];
        while ($this->consumeOperator(',') !== null) {
            $arguments[] = $this->evaluateSum();
        }
        $this->position++;

        return $arguments;
    }

    private function call(string $function): float
    {
        $strategy = $function === 'round' ? $this->consumeOperator(...self::ROUNDING_STRATEGIES) : null;
        if ($strategy !== null) {
            $this->consumeOperator(',');
        }
        $arguments = $this->evaluateArguments();
        $first = $arguments[0];
        $second = $arguments[1] ?? 1.0;

        return match ($function) {
            'min' => min($arguments),
            'max' => max($arguments),
            'clamp' => max($first, min($arguments[1] ?? INF, $arguments[2] ?? INF)),
            'round' => self::round($first, $second, $strategy ?? 'nearest'),
            'mod' => $first - $second * floor($first / $second),
            'rem' => fmod($first, $second),
            'abs' => abs($first),
            'sign' => (float) ($first <=> 0.0),
            'hypot' => sqrt(array_sum(array_map(static fn(float $side) => $side * $side, $arguments))),
            'sqrt' => sqrt($first),
            'pow' => $first ** $second,
            default => $first,
        };
    }

    private static function round(float $value, float $step, string $strategy): float
    {
        $steps = $value / $step;

        return $step * match ($strategy) {
            'up' => ceil($steps),
            'down' => floor($steps),
            'to-zero' => $steps < 0 ? ceil($steps) : floor($steps),
            default => floor($steps + .5),
        };
    }

    private function consumeOperator(string ...$operators): ?string
    {
        $token = $this->tokens[$this->position] ?? null;
        if (!in_array($token, $operators, true)) {
            return null;
        }
        $this->position++;

        return $token;
    }
}
