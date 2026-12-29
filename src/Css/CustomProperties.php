<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class CustomProperties
{
    private const REFERENCE = 'var(';
    private const MAX_SUBSTITUTIONS = 20;
    private const MAX_LENGTH = 10000;

    public static function isCustom(string $property): bool
    {
        return str_starts_with($property, '--');
    }

    /** @param array<string,mixed> $style */
    public static function substitute(string $value, array $style): ?string
    {
        for ($count = 0; $count < self::MAX_SUBSTITUTIONS; $count++) {
            $start = strrpos($value, self::REFERENCE);
            if ($start === false) {
                return $value;
            }
            $argumentsStart = $start + strlen(self::REFERENCE);
            $end = self::findClosingParenthesis($value, $argumentsStart);
            $arguments = explode(',', substr($value, $argumentsStart, $end - $argumentsStart), 2);
            $replacement = $style[trim($arguments[0])] ?? (isset($arguments[1]) ? trim($arguments[1]) : null);
            if ($replacement === null) {
                return null;
            }
            $value = substr($value, 0, $start) . $replacement . substr($value, $end + 1);
            if (strlen($value) > self::MAX_LENGTH) {
                return null;
            }
        }

        return null;
    }

    private static function findClosingParenthesis(string $value, int $offset): int
    {
        $length = strlen($value);
        for ($depth = 1; $offset < $length; $offset++) {
            if ($value[$offset] === '(') {
                $depth++;
            } elseif ($value[$offset] === ')' && --$depth === 0) {
                break;
            }
        }

        return $offset;
    }
}
