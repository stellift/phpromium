<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Closure;

final class Condition
{
    private const TOKEN = '/\G\s*(?:(?<operator>not|and|or)(?![\w-])|(?<function>-?[a-z_][\w-]*)?(?<group>\((?:[^()]++|(?&group))*+\))|(?<word>[\w-]+))/i';
    private const COMPOUND = '/^\s*(?:\(|not\b)/i';
    private const MAX_DEPTH = 12;

    /** @param Closure(string, string): ?bool $test */
    private function __construct(private readonly Closure $test) {}

    /** @param Closure(string, string): ?bool $test receives a feature and the name of the function around it */
    public static function evaluate(string $source, Closure $test): ?bool
    {
        return (new self($test))->evaluateSource($source, 0);
    }

    private function evaluateSource(string $source, int $depth): ?bool
    {
        if ($depth > self::MAX_DEPTH || !preg_match_all(self::TOKEN, $source, $tokens, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL)) {
            return null;
        }
        if (strlen(implode('', array_column($tokens, 0))) !== strlen(rtrim($source))) {
            return null;
        }
        $result = true;
        $operator = 'and';
        $isNegated = $isWhollyNegated = false;
        foreach ($tokens as $token) {
            if ($token['operator'] !== null) {
                $keyword = strtolower($token['operator']);
                $keyword === 'not' ? $isNegated = true : $operator = $keyword;
                continue;
            }
            $isWhollyNegated = $isWhollyNegated || ($isNegated && $token['word'] !== null);
            $value = $this->evaluateToken($token, $depth);
            $value = $isNegated && $token['word'] === null ? self::negate($value) : $value;
            $result = $operator === 'and' ? self::conjoin($result, $value) : self::disjoin($result, $value);
            $isNegated = false;
        }

        return $isWhollyNegated ? self::negate($result) : $result;
    }

    /** @param array<?string> $token */
    private function evaluateToken(array $token, int $depth): ?bool
    {
        if ($token['word'] !== null) {
            return ($this->test)(strtolower($token['word']), 'type');
        }
        $content = trim(substr($token['group'], 1, -1));
        $function = strtolower($token['function'] ?? '');

        return $function === '' && preg_match(self::COMPOUND, $content)
            ? $this->evaluateSource($content, $depth + 1)
            : ($this->test)($content, $function);
    }

    private static function negate(?bool $value): ?bool
    {
        return $value === null ? null : !$value;
    }

    private static function conjoin(?bool $left, ?bool $right): ?bool
    {
        return $left === false || $right === false ? false : ($left === null || $right === null ? null : true);
    }

    private static function disjoin(?bool $left, ?bool $right): ?bool
    {
        return $left === true || $right === true ? true : ($left === null || $right === null ? null : false);
    }
}
