<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsNull;

final class ConstantFolder
{
    public static function evaluate(?array $node): mixed
    {
        return match ($node['type'] ?? null) {
            'Literal' => $node['value'],
            'NullLiteral' => JsNull::Null,
            'UnaryExpression' => self::unary($node),
            'ArrayExpression' => self::composite(true, $node['elements']),
            'ObjectExpression' => self::object($node['properties']),
            default => Hole::Absent,
        };
    }

    private static function unary(array $node): mixed
    {
        if (($node['argument']['type'] ?? null) !== 'Literal') {
            return Hole::Absent;
        }
        $value = $node['argument']['value'];

        return match (true) {
            $node['operator'] === '!' => !Conversions::truthy($value),
            $node['operator'] === 'void' => null,
            $node['operator'] === '-' && $value === 0 => -0.0,
            $node['operator'] === '-' && (is_int($value) || is_float($value)) => -$value,
            default => Hole::Absent,
        };
    }

    /** @param list<array> $properties */
    private static function object(array $properties): mixed
    {
        $values = [];
        foreach ($properties as $property) {
            if (!self::isPlain($property)) {
                return Hole::Absent;
            }
            $values[] = $property['value'];
        }

        return self::composite(false, $values, array_map(static fn(array $property) => $property['key']['value'], $properties));
    }

    public static function isPlain(array $property): bool
    {
        $key = $property['key'] ?? null;

        return $property['kind'] === 'init' && $key['type'] === 'Literal' && $key['value'] !== '__proto__' && !is_float($key['value']);
    }

    /**
     * @param list<?array> $nodes
     * @param ?list<string|int> $keys
     */
    private static function composite(bool $isArray, array $nodes, ?array $keys = null): mixed
    {
        $values = [];
        $isNested = false;
        foreach ($nodes as $index => $node) {
            $value = self::evaluate($node);
            if ($value === Hole::Absent) {
                return Hole::Absent;
            }
            $values[$keys[$index] ?? $index] = $value;
            $isNested = $isNested || $value instanceof LiteralTemplate;
        }

        return new LiteralTemplate($isArray, $values, $isNested);
    }
}
