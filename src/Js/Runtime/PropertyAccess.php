<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class PropertyAccess
{
    public function __construct(private readonly Engine $engine) {}

    public function getNamed(mixed $target, string|int $key): mixed
    {
        if ($target instanceof JsObject) {
            return $target->get($key);
        }
        if (is_string($target)) {
            if ($key === 'length') {
                return Strings::length($target);
            }
            if (is_int($key)) {
                return Strings::at($target, $key);
            }
        }

        return $this->prototypeOf($target, $key)->get($key, $target);
    }

    public function getKeyed(mixed $target, mixed $key): mixed
    {
        if (is_int($key) && $target instanceof JsArray) {
            return $target->items[$key] ?? $target->get($key);
        }
        if ($target instanceof JsTypedArray && is_int($key)) {
            return $target->get($key);
        }
        if ($target === null || $target === JsNull::Null) {
            $this->failNullish($target, 'read', $this->engine->conversions->toPropertyKey($key));
        }

        return $this->getNamed($target, self::normalizeKey($this->engine->conversions->toPropertyKey($key)));
    }

    public function setNamed(mixed $target, string|int $key, mixed $value, ?bool $isStrict = false): void
    {
        if ($target instanceof JsObject) {
            if (!$target->set($key, $value) && $isStrict) {
                $this->failAssignment($target, $key);
            }
        } elseif ($target === null || $target === JsNull::Null) {
            $this->failNullish($target, 'set', $key);
        }
    }

    public function setKeyed(mixed $target, mixed $key, mixed $value, ?bool $isStrict = false): void
    {
        $this->setNamed($target, $this->engine->conversions->toPropertyKey($key), $value, $isStrict);
    }

    public function delete(mixed $target, mixed $key): bool
    {
        return !$target instanceof JsObject || $target->delete($this->engine->conversions->toPropertyKey($key));
    }

    private static function normalizeKey(string|int $key): string|int
    {
        return array_key_first([$key => true]);
    }

    public function prototypeOf(mixed $value, string|int $key = ''): JsObject
    {
        $realm = $this->engine->realm;

        return match (true) {
            is_string($value) => $realm->stringPrototype,
            is_int($value), is_float($value) => $realm->numberPrototype,
            is_bool($value) => $realm->booleanPrototype,
            $value instanceof JsSymbol => $realm->symbolPrototype,
            $value instanceof JsBigInt => $realm->bigIntPrototype,
            $value instanceof JsObject => $value,
            default => $this->failNullish($value, 'read', $key),
        };
    }

    private function failAssignment(JsObject $target, string|int $key): void
    {
        $reason = $target->assignmentObstacle($key);
        if ($reason !== null) {
            $this->engine->throwError('TypeError', sprintf($reason, $key, $target instanceof JsArray ? '[object Array]' : "#<{$target->className()}>"));
        }
    }

    private function failNullish(mixed $target, string $action, string|int $key): never
    {
        if ($target === Hole::Uninitialized) {
            $this->engine->throwError('ReferenceError', 'Cannot access variable before initialization');
        }
        $name = $target === null ? 'undefined' : 'null';
        $verb = $action === 'read' ? 'reading' : 'setting';
        $this->engine->throwError('TypeError', "Cannot $action properties of $name ($verb '$key')");
    }
}
