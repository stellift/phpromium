<?php

declare(strict_types=1);

namespace Phpromium\Css;

use DivisionByZeroError;
use RuntimeException;

final class MathExpression
{
    private const TOKEN = '/calc|min|max|clamp|(?<![\w%).])[+-]?[\d.]+[a-z%]*|[\d.]+[a-z%]*|[-+*\/(),]/i';
    private const FUNCTIONS = ['calc', 'min', 'max', 'clamp'];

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
        if (in_array($token, self::FUNCTIONS, true)) {
            $this->position++;
            return self::call($token, $this->evaluateArguments());
        }

        return Length::resolve($token, $this->fontSize, $this->percentageBase)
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

    /** @param non-empty-list<float> $arguments */
    private static function call(string $function, array $arguments): float
    {
        return match ($function) {
            'min' => min($arguments),
            'max' => max($arguments),
            'clamp' => max($arguments[0], min($arguments[1] ?? INF, $arguments[2] ?? INF)),
            default => $arguments[0],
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
