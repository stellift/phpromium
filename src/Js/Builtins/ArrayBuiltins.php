<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Generator;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\Strings;

final class ArrayBuiltins extends BuiltinSet
{
    private const MAX_LENGTH = 50_000_000;

    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->arrayPrototype;
        $array = $this->constructor($global, 'Array', 1, $prototype, $this->create(...));
        $this->method($array, 'isArray', 1, static fn(mixed $self, array $arguments) => ($arguments[0] ?? null) instanceof JsArray && $arguments[0]->className() === 'Array');
        $this->method($array, 'of', 0, fn(mixed $self, array $arguments) => $this->engine->newArray($arguments));
        $this->method($array, 'from', 1, $this->from(...));
        $this->installMutators($prototype);
        $this->installAccessors($prototype);
        $this->installSearch($prototype);
        $this->installCallbacks($prototype);
        $this->installIterators($prototype);
    }

    /** @return list<mixed> */
    public static function listFrom(Engine $engine, mixed $value): array
    {
        if ($value instanceof JsArray) {
            return $value->items;
        }
        if (is_string($value)) {
            return Strings::characters($value);
        }
        $items = [];
        $length = $value instanceof JsObject ? min(self::MAX_LENGTH, $engine->conversions->toInteger($value->get('length'))) : 0;
        for ($index = 0; $index < $length; $index++) {
            $items[] = $value->get($index);
        }

        return $items;
    }

    /** @return list<mixed> */
    private function items(mixed $value): array
    {
        return self::listFrom($this->engine, $this->engine->conversions->toObject($value));
    }

    private function create(mixed $self, array $arguments, ?JsObject $newTarget): JsArray
    {
        $items = $arguments;
        if (count($arguments) === 1 && (is_int($arguments[0]) || is_float($arguments[0]))) {
            if (!is_int($arguments[0]) || $arguments[0] < 0 || $arguments[0] > self::MAX_LENGTH) {
                $this->fail('RangeError', 'Invalid array length');
            }
            $items = $arguments[0] > 0 ? array_fill(0, $arguments[0], null) : [];
        }

        return new JsArray($this->engine->prototypeFor($newTarget, $this->engine->realm->arrayPrototype), $items);
    }

    private function from(mixed $self, array $arguments): JsArray
    {
        $source = $arguments[0] ?? null;
        $isIterable = is_string($source) || ($source instanceof JsObject && $source->get(JsSymbol::ITERATOR) !== null);
        $items = $isIterable ? $this->engine->iteration->toList($source) : $this->items($source);
        if (($arguments[1] ?? null) !== null) {
            $callback = $this->requireFunction($arguments[1]);
            foreach ($items as $index => $item) {
                $items[$index] = $callback->call($arguments[2] ?? null, [$item, $index]);
            }
        }

        return $this->engine->newArray($items);
    }

    private function requireMutable(JsArray $array): void
    {
        if ($array->frozen || !$array->extensible) {
            $this->fail('TypeError', 'Cannot add property, object is not extensible');
        }
    }

    private function installMutators(JsObject $prototype): void
    {
        $this->method($prototype, 'push', 1, function (mixed $self, array $arguments): int {
            if (!$self instanceof JsArray) {
                $length = $this->integer($self->get('length'));
                foreach ($arguments as $argument) {
                    $self->set($length++, $argument);
                }
                $self->set('length', $length);
                return $length;
            }
            $this->requireMutable($self);
            foreach ($arguments as $argument) {
                $self->items[] = $argument;
            }
            return count($self->items);
        });
        $this->method($prototype, 'pop', 0, function (JsArray $self): mixed {
            $this->requireMutable($self);
            return array_pop($self->items);
        });
        $this->method($prototype, 'shift', 0, function (JsArray $self): mixed {
            $this->requireMutable($self);
            return array_shift($self->items);
        });
        $this->method($prototype, 'unshift', 1, function (JsArray $self, array $arguments): int {
            $this->requireMutable($self);
            return array_unshift($self->items, ...$arguments);
        });
        $this->method($prototype, 'splice', 2, function (JsArray $self, array $arguments): JsArray {
            $this->requireMutable($self);
            return $this->engine->newArray($this->splice($self->items, $arguments));
        });
        $this->method($prototype, 'reverse', 0, function (JsArray $self): JsArray {
            $this->requireMutable($self);
            $self->items = array_reverse($self->items);
            return $self;
        });
        $this->method($prototype, 'sort', 1, function (JsArray $self, array $arguments): JsArray {
            $this->requireMutable($self);
            $self->items = $this->sort($self->items, $arguments[0] ?? null);
            return $self;
        });
        $this->method($prototype, 'fill', 1, function (JsArray $self, array $arguments): JsArray {
            $this->requireMutable($self);
            $length = count($self->items);
            $end = $this->relativeIndex($arguments[2] ?? null, $length, $length);
            for ($index = $this->relativeIndex($arguments[1] ?? null, $length, 0); $index < $end; $index++) {
                $self->items[$index] = $arguments[0] ?? null;
            }
            return $self;
        });
    }

    /** @return list<mixed> */
    private function splice(array &$items, array $arguments): array
    {
        $length = count($items);
        $start = $this->relativeIndex($arguments[0] ?? null, $length, 0);
        $count = array_key_exists(1, $arguments) ? max(0, $this->integer($arguments[1])) : ($arguments === [] ? 0 : $length);

        return array_splice($items, $start, $count, array_slice($arguments, 2));
    }

    /** @return list<mixed> */
    private function sort(array $items, mixed $comparator): array
    {
        $defined = array_values(array_filter($items, static fn(mixed $item) => $item !== null));
        if ($comparator !== null) {
            $compare = $this->requireFunction($comparator);
            usort($defined, fn(mixed $left, mixed $right) => $this->number($compare->call(null, [$left, $right])) <=> 0);
        } else {
            $keys = array_map($this->string(...), $defined);
            asort($keys, SORT_STRING);
            $defined = array_map(static fn(int $index) => $defined[$index], array_keys($keys));
        }

        return array_pad($defined, count($items), null);
    }

    private function installAccessors(JsObject $prototype): void
    {
        $engine = $this->engine;
        $this->method($prototype, 'slice', 2, function (mixed $self, array $arguments) use ($engine): JsArray {
            $items = $this->items($self);
            $start = $this->relativeIndex($arguments[0] ?? null, count($items), 0);
            return $engine->newArray(array_slice($items, $start, max(0, $this->relativeIndex($arguments[1] ?? null, count($items), count($items)) - $start)));
        });
        $this->method($prototype, 'concat', 1, function (mixed $self, array $arguments) use ($engine): JsArray {
            $result = $this->items($self);
            foreach ($arguments as $argument) {
                $argument instanceof JsArray ? array_push($result, ...$argument->items) : $result[] = $argument;
            }
            return $engine->newArray($result);
        });
        $this->method($prototype, 'join', 1, fn(mixed $self, array $arguments) => $this->join($self, ($arguments[0] ?? null) === null ? ',' : $this->string($arguments[0])));
        $this->method($prototype, 'toString', 0, fn(mixed $self) => $this->join($self, ','));
        $this->method($prototype, 'at', 1, function (mixed $self, array $arguments): mixed {
            $items = $this->items($self);
            $index = $this->integer($arguments[0] ?? null);
            return $items[$index < 0 ? count($items) + $index : $index] ?? null;
        });
        $this->method($prototype, 'flat', 0, fn(mixed $self, array $arguments) => $engine->newArray($this->flatten($this->items($self), $this->integer($arguments[0] ?? null, 1))));
        $this->method($prototype, 'toReversed', 0, fn(mixed $self) => $engine->newArray(array_reverse($this->items($self))));
        $this->method($prototype, 'toSorted', 1, fn(mixed $self, array $arguments) => $engine->newArray($this->sort($this->items($self), $arguments[0] ?? null)));
        $this->method($prototype, 'toSpliced', 2, function (mixed $self, array $arguments) use ($engine): JsArray {
            $items = $this->items($self);
            $this->splice($items, $arguments);
            return $engine->newArray($items);
        });
        $this->method($prototype, 'with', 2, function (mixed $self, array $arguments) use ($engine): JsArray {
            $items = $this->items($self);
            $index = $this->integer($arguments[0] ?? null);
            $index += $index < 0 ? count($items) : 0;
            if ($index < 0 || $index >= count($items)) {
                $this->fail('RangeError', 'Invalid index');
            }
            $items[$index] = $arguments[1] ?? null;
            return $engine->newArray($items);
        });
    }

    private function join(mixed $value, string $separator): string
    {
        static $visiting = [];
        $identity = is_object($value) ? spl_object_id($value) : 0;
        if (isset($visiting[$identity])) {
            return '';
        }
        $visiting[$identity] = true;
        try {
            return implode($separator, array_map(
                fn(mixed $item) => $item === null || $item === JsNull::Null ? '' : $this->string($item),
                $this->items($value),
            ));
        } finally {
            unset($visiting[$identity]);
        }
    }

    /** @return list<mixed> */
    private function flatten(array $items, int $depth): array
    {
        $result = [];
        foreach ($items as $item) {
            if ($item instanceof JsArray && $depth > 0) {
                array_push($result, ...$this->flatten($item->items, $depth - 1));
            } else {
                $result[] = $item;
            }
        }

        return $result;
    }

    private function installSearch(JsObject $prototype): void
    {
        $operators = $this->engine->operators;
        $this->method($prototype, 'indexOf', 1, function (mixed $self, array $arguments) use ($operators): int {
            $items = $this->items($self);
            for ($index = $this->relativeIndex($arguments[1] ?? null, count($items), 0); $index < count($items); $index++) {
                if ($operators->strictEquals($items[$index], $arguments[0] ?? null)) {
                    return $index;
                }
            }
            return -1;
        });
        $this->method($prototype, 'lastIndexOf', 1, function (mixed $self, array $arguments) use ($operators): int {
            foreach (array_reverse($this->items($self), true) as $index => $item) {
                if ($operators->strictEquals($item, $arguments[0] ?? null)) {
                    return $index;
                }
            }
            return -1;
        });
        $this->method($prototype, 'includes', 1, function (mixed $self, array $arguments) use ($operators): bool {
            $search = $arguments[0] ?? null;
            $isNan = is_float($search) && is_nan($search);
            foreach ($this->items($self) as $item) {
                if ($operators->strictEquals($item, $search) || ($isNan && is_float($item) && is_nan($item))) {
                    return true;
                }
            }
            return false;
        });
        foreach (['find' => false, 'findLast' => true] as $name => $isReversed) {
            $this->method($prototype, $name, 1, fn(mixed $self, array $arguments) => $this->search($self, $arguments, $isReversed)[1]);
            $this->method($prototype, "{$name}Index", 1, fn(mixed $self, array $arguments) => $this->search($self, $arguments, $isReversed)[0]);
        }
    }

    /** @return array{int,mixed} */
    private function search(mixed $self, array $arguments, bool $isReversed): array
    {
        $callback = $this->requireFunction($arguments[0] ?? null);
        $items = $this->items($self);
        foreach ($isReversed ? array_reverse($items, true) : $items as $index => $item) {
            if (Conversions::truthy($callback->call($arguments[1] ?? null, [$item, $index, $self]))) {
                return [$index, $item];
            }
        }

        return [-1, null];
    }

    /** @return Generator<int,array{mixed,mixed}> */
    private function visit(mixed $self, array $arguments): Generator
    {
        $callback = $this->requireFunction($arguments[0] ?? null);
        $receiver = $arguments[1] ?? null;
        foreach ($this->items($self) as $index => $item) {
            yield $index => [$item, $callback->call($receiver, [$item, $index, $self])];
        }
    }

    private function installCallbacks(JsObject $prototype): void
    {
        $engine = $this->engine;
        $this->method($prototype, 'forEach', 1, function (mixed $self, array $arguments): void {
            $callback = $this->requireFunction($arguments[0] ?? null);
            foreach ($this->items($self) as $index => $item) {
                $callback->call($arguments[1] ?? null, [$item, $index, $self]);
            }
        });
        $this->method($prototype, 'map', 1, function (mixed $self, array $arguments) use ($engine): JsArray {
            $callback = $this->requireFunction($arguments[0] ?? null);
            $items = $this->items($self);
            foreach ($items as $index => $item) {
                $items[$index] = $callback->call($arguments[1] ?? null, [$item, $index, $self]);
            }
            return $engine->newArray($items);
        });
        $this->method($prototype, 'filter', 1, function (mixed $self, array $arguments) use ($engine): JsArray {
            $kept = [];
            foreach ($this->visit($self, $arguments) as [$item, $result]) {
                if (Conversions::truthy($result)) {
                    $kept[] = $item;
                }
            }
            return $engine->newArray($kept);
        });
        $this->method($prototype, 'flatMap', 1, function (mixed $self, array $arguments) use ($engine): JsArray {
            $results = [];
            foreach ($this->visit($self, $arguments) as [, $result]) {
                $results[] = $result;
            }
            return $engine->newArray($this->flatten($results, 1));
        });
        $this->method($prototype, 'some', 1, function (mixed $self, array $arguments): bool {
            foreach ($this->visit($self, $arguments) as [, $result]) {
                if (Conversions::truthy($result)) {
                    return true;
                }
            }
            return false;
        });
        $this->method($prototype, 'every', 1, function (mixed $self, array $arguments): bool {
            foreach ($this->visit($self, $arguments) as [, $result]) {
                if (!Conversions::truthy($result)) {
                    return false;
                }
            }
            return true;
        });
        foreach (['reduce' => false, 'reduceRight' => true] as $name => $isReversed) {
            $this->method($prototype, $name, 1, fn(mixed $self, array $arguments) => $this->reduce($self, $arguments, $isReversed));
        }
    }

    private function reduce(mixed $self, array $arguments, bool $isReversed): mixed
    {
        $callback = $this->requireFunction($arguments[0] ?? null);
        $items = $this->items($self);
        $items = $isReversed ? array_reverse($items, true) : $items;
        if (count($arguments) > 1) {
            $accumulator = $arguments[1];
        } elseif ($items === []) {
            $this->fail('TypeError', 'Reduce of empty array with no initial value');
        } else {
            $first = array_key_first($items);
            $accumulator = $items[$first];
            unset($items[$first]);
        }
        foreach ($items as $index => $item) {
            $accumulator = $callback->call(null, [$accumulator, $item, $index, $self]);
        }

        return $accumulator;
    }

    private function installIterators(JsObject $prototype): void
    {
        $values = $this->method($prototype, 'values', 0, fn(mixed $self) => $this->iterator($this->iterate($self, static fn(int $index, mixed $item) => $item)));
        $prototype->define(JsSymbol::ITERATOR, $values, JsObject::HIDDEN);
        $this->engine->realm->argumentsPrototype->define(JsSymbol::ITERATOR, $values, JsObject::HIDDEN);
        $this->method($prototype, 'keys', 0, fn(mixed $self) => $this->iterator($this->iterate($self, static fn(int $index) => $index)));
        $this->method($prototype, 'entries', 0, fn(mixed $self) => $this->iterator($this->iterate($self, fn(int $index, mixed $item) => $this->engine->newArray([$index, $item]))));
    }

    private function iterate(mixed $self, callable $project): Generator
    {
        if (!$self instanceof JsArray) {
            foreach ($this->items($self) as $index => $item) {
                yield $project($index, $item);
            }
            return;
        }
        for ($index = 0; $index < count($self->items); $index++) {
            yield $project($index, $self->items[$index]);
        }
    }
}
