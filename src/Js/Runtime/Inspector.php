<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class Inspector
{
    private const MAX_DEPTH = 3;
    private const MAX_ITEMS = 100;

    public static function format(mixed $value, int $depth = 0): string
    {
        return match (true) {
            is_string($value) => $depth === 0 ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            $value instanceof JsObject => self::formatObject($value, $depth),
            is_float($value) && $value == 0 && fdiv(1, $value) < 0 => '-0',
            default => self::formatPrimitive($value),
        };
    }

    public static function summary(mixed $value): string
    {
        return match (true) {
            is_string($value) => "\"$value\"",
            $value instanceof JsFunction => '[Function: ' . ($value->displayName() ?: '(anonymous)') . ']',
            $value instanceof JsObject => "#<{$value->className()}>",
            default => self::formatPrimitive($value),
        };
    }

    private static function formatPrimitive(mixed $value): string
    {
        return match (true) {
            $value === null => 'undefined',
            $value === JsNull::Null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_float($value) => Conversions::floatToString($value),
            $value instanceof JsSymbol => $value->describe(),
            is_int($value) => (string) $value,
            default => '<uninitialized>',
        };
    }

    private static function formatObject(JsObject $object, int $depth): string
    {
        if ($object instanceof JsError) {
            return self::formatError($object);
        }
        if ($object instanceof JsFunction || $depth > self::MAX_DEPTH) {
            return $object instanceof JsArray ? '[Array]' : self::summary($object);
        }

        return match (true) {
            $object instanceof JsArray => self::wrap('[', self::formatItems($object->items, $depth), ']'),
            $object instanceof JsCollection => "{$object->className()}(" . count($object->entries) . ') ' . self::wrap('{', self::formatEntries($object, $depth), '}'),
            $object instanceof JsPromise => "Promise { {$object->describe()} }",
            $object instanceof JsRegExp => $object->source(),
            $object instanceof JsDate => is_nan($object->time) ? 'Invalid Date' : gmdate('Y-m-d\TH:i:s', (int) floor($object->time / 1000)) . sprintf('.%03dZ', $object->time % 1000),
            default => self::constructorPrefix($object) . self::wrap('{', self::formatProperties($object, $depth), '}'),
        };
    }

    public static function formatError(JsObject $error): string
    {
        $name = $error->get('name');
        $message = $error->get('message');

        return (is_string($name) ? $name : 'Error') . (is_string($message) && $message !== '' ? ": $message" : '');
    }

    /** @return list<string> */
    private static function formatItems(array $items, int $depth): array
    {
        $formatted = array_map(static fn(mixed $item) => self::format($item, $depth + 1), array_slice($items, 0, self::MAX_ITEMS));
        $hidden = count($items) - self::MAX_ITEMS;

        return $hidden > 0 ? [...$formatted, "... mais $hidden"] : $formatted;
    }

    /** @return list<string> */
    private static function formatEntries(JsCollection $collection, int $depth): array
    {
        $isMap = str_ends_with($collection->className(), 'Map');

        return array_map(
            static fn(array $entry) => self::format($entry[0], $depth + 1) . ($isMap ? ' => ' . self::format($entry[1], $depth + 1) : ''),
            array_values($collection->entries),
        );
    }

    /** @return list<string> */
    private static function formatProperties(JsObject $object, int $depth): array
    {
        $formatted = [];
        foreach (array_slice($object->enumerableKeys(), 0, self::MAX_ITEMS) as $key) {
            $label = preg_match('/^[\w$]+$/', $key) ? $key : json_encode($key, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $value = isset($object->accessors[$key]) ? '[Getter]' : self::format($object->properties[$key] ?? null, $depth + 1);
            $formatted[] = "$label: $value";
        }

        return $formatted;
    }

    private static function constructorPrefix(JsObject $object): string
    {
        $constructor = $object->prototype?->get('constructor');
        $name = $constructor instanceof JsFunction ? $constructor->displayName() : '';

        return $name === '' || $name === 'Object' ? '' : "$name ";
    }

    private static function wrap(string $open, array $parts, string $close): string
    {
        return match (true) {
            $parts === [] => $open . $close,
            $open === '[' => '[ ' . implode(', ', $parts) . ' ]',
            default => '{ ' . implode(', ', $parts) . ' }',
        };
    }
}
