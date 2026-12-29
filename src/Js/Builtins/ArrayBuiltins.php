<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Closure;
use Generator;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\JsTypedArray;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Js\Runtime\ProxyObject;
use Phpromium\Js\Runtime\Strings;

final class ArrayBuiltins extends BuiltinSet
{
    private const MAX_LENGTH = 50_000_000;

    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->arrayPrototype;
        $array = $this->constructor($global, 'Array', 1, $prototype, $this->create(...));
        $this->method($array, 'isArray', 1, static fn(mixed $self, array $arguments) => self::isArray($arguments[0] ?? null));
        $this->species($array);
        $this->method($array, 'of', 0, fn(mixed $self, array $arguments) => $this->fill($self, $arguments));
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
            return $value->values();
        }
        if (is_string($value)) {
            return Strings::characters($value);
        }
        if ($value instanceof JsTypedArray) {
            return $value->toList();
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
        return $value instanceof JsArray ? $value->values() : self::listFrom($this->engine, $this->engine->conversions->toObject($value));
    }

    /** @return list<mixed> */
    private function elements(mixed $value): array
    {
        if ($value instanceof JsArray) {
            return $value->elements();
        }
        $object = $this->engine->conversions->toObject($value);
        $items = self::listFrom($this->engine, $object);
        foreach (is_string($value) || $object instanceof JsTypedArray ? [] : array_keys($items, null, true) as $index) {
            if (!$object->has($index)) {
                $items[$index] = Hole::Absent;
            }
        }

        return $items;
    }

    /**
     * @param list<mixed> $elements
     * @return array<int,mixed>
     */
    private static function present(array $elements): array
    {
        return in_array(Hole::Absent, $elements, true) ? array_filter($elements, static fn(mixed $element) => $element !== Hole::Absent) : $elements;
    }

    private function create(mixed $self, array $arguments, ?JsObject $newTarget): JsArray
    {
        $array = new JsArray($this->engine->prototypeFor($newTarget, $this->engine->realm->arrayPrototype));
        if (count($arguments) === 1 && (is_int($arguments[0]) || is_float($arguments[0]))) {
            if (!is_int($arguments[0]) || $arguments[0] < 0 || $arguments[0] > self::MAX_LENGTH) {
                $this->fail('RangeError', 'Invalid array length');
            }
            $array->appendHoles($arguments[0]);
        } else {
            $array->items = $arguments;
        }

        return $array;
    }

    private function from(mixed $self, array $arguments): JsObject
    {
        $source = $arguments[0] ?? null;
        $isIterable = is_string($source) || ($source instanceof JsObject && $source->get(JsSymbol::ITERATOR) !== null);
        $items = $isIterable ? $this->engine->iteration->toList($source) : $this->items($source);
        if (($arguments[1] ?? null) !== null) {
            $callback = $this->requireFunction($arguments[1]);
            $mapItems = $this->engine->realm->mapItems;
            if ($mapItems !== null && count($arguments) === 2 && NativeFunction::isWorthReplacing($callback, count($items))) {
                return $this->fill($self, $mapItems->call($this->arrayOf($items), [$callback])->items);
            }
            foreach ($items as $index => $item) {
                $items[$index] = $callback->call($arguments[2] ?? null, [$item, $index]);
            }
        }

        return $this->fill($self, $items);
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
        $this->mutator($prototype, 'pop', 0, static function (array &$items): mixed {
            return array_pop($items);
        });
        $this->mutator($prototype, 'shift', 0, static function (array &$items): mixed {
            return array_shift($items);
        });
        $this->mutator($prototype, 'unshift', 1, static function (array &$items, array $arguments): int {
            return array_unshift($items, ...$arguments);
        });
        $this->mutator($prototype, 'splice', 2, function (array &$items, array $arguments, JsObject $self): JsObject {
            return $this->alike($self, $this->splice($items, $arguments));
        });
        $this->mutator($prototype, 'reverse', 0, static function (array &$items, array $arguments, JsObject $self): JsObject {
            $items = array_reverse($items);
            return $self;
        });
        $this->mutator($prototype, 'sort', 1, function (array &$items, array $arguments, JsObject $self): JsObject {
            $items = $this->sort($items, $arguments[0] ?? null);
            return $self;
        });
        $fillRange = $this->mutator($prototype, 'fill', 1, function (array &$items, array $arguments, JsObject $self): JsObject {
            $length = count($items);
            $end = $this->relativeIndex($arguments[2] ?? null, $length, $length);
            for ($index = $this->relativeIndex($arguments[1] ?? null, $length, 0); $index < $end; $index++) {
                $items[$index] = $arguments[0] ?? null;
            }
            return $self;
        });
        $this->method($prototype, 'fill', 1, function (mixed $self, array $arguments) use ($fillRange): JsObject {
            if (!$self instanceof JsArray || count($arguments) > 1 || $self->items === []) {
                return $fillRange->call($self, $arguments);
            }
            $this->requireMutable($self);
            $self->replaceElements(array_fill(0, count($self->items), $arguments[0] ?? null));
            return $self;
        });
        $this->mutator($prototype, 'copyWithin', 2, function (array &$items, array $arguments, JsObject $self): JsObject {
            $length = count($items);
            $target = $this->relativeIndex($arguments[0] ?? null, $length, 0);
            $start = $this->relativeIndex($arguments[1] ?? null, $length, 0);
            $count = max(0, min($this->relativeIndex($arguments[2] ?? null, $length, $length) - $start, $length - $target));
            array_splice($items, $target, $count, array_slice($items, $start, $count));
            return $self;
        });
    }

    private function mutator(JsObject $prototype, string $name, int $arity, Closure $change): JsFunction
    {
        return $this->method($prototype, $name, $arity, function (mixed $self, array $arguments) use ($change): mixed {
            if ($self instanceof JsArray) {
                $this->requireMutable($self);
                if (!$self->isHoley()) {
                    return $change($self->items, $arguments, $self);
                }
            }
            $object = $this->engine->conversions->toObject($self);
            $elements = $previous = $this->elements($object);
            $result = $change($elements, $arguments, $object);
            if ($object instanceof JsArray) {
                $object->replaceElements($elements);
            } else {
                $this->store($object, $elements, $previous);
            }
            return $result === Hole::Absent ? null : $result;
        });
    }

    /**
     * @param list<mixed> $items
     * @param list<mixed> $previous
     */
    private function store(JsObject $object, array $items, array $previous): void
    {
        foreach ($items as $index => $item) {
            if ($item === Hole::Absent) {
                $object->delete($index);
            } elseif (!array_key_exists($index, $previous) || $previous[$index] !== $item) {
                $object->set($index, $item);
            }
        }
        for ($index = count($previous) - 1; $index >= count($items); $index--) {
            $object->delete($index);
        }
        $object->set('length', count($items));
    }

    /** @param list<mixed> $items */
    private function alike(mixed $source, array $items): JsObject
    {
        $realm = $this->engine->realm;
        if (!self::isArray($source) || $source->prototype === $realm->arrayPrototype) {
            return $this->arrayOf($items);
        }
        $constructor = $source->get('constructor');

        return $this->fill($constructor instanceof JsObject ? $constructor->get(JsSymbol::SPECIES) : null, $items);
    }

    /** @param list<mixed> $items */
    private function fill(mixed $constructor, array $items): JsObject
    {
        if (!$constructor instanceof JsFunction || !$constructor->isConstructor() || $constructor === $this->engine->realm->arrayPrototype->get('constructor')) {
            return $this->arrayOf($items);
        }
        $created = $this->engine->construct($constructor, []);
        if ($created instanceof JsArray) {
            $created->replaceElements($items);
        } else {
            $this->store($created, $items, []);
        }

        return $created;
    }

    /** @param list<mixed> $elements */
    private function arrayOf(array $elements): JsArray
    {
        $array = $this->engine->newArray($elements);
        if (in_array(Hole::Absent, $elements, true)) {
            $array->replaceElements($elements);
        }

        return $array;
    }

    public static function isArray(mixed $value): bool
    {
        while ($value instanceof ProxyObject) {
            $value = $value->target();
        }

        return $value instanceof JsArray && $value->className() === 'Array';
    }

    private function isSpreadable(mixed $value): bool
    {
        if (!$value instanceof JsObject) {
            return false;
        }
        $choice = $value->get(JsSymbol::IS_CONCAT_SPREADABLE);

        return $choice === null ? self::isArray($value) : Conversions::truthy($choice);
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
        $present = self::present($items);
        $defined = array_values(array_filter($present, static fn(mixed $item) => $item !== null));
        if ($comparator !== null) {
            $compare = $this->requireFunction($comparator);
            usort($defined, function (mixed $left, mixed $right) use ($compare): int {
                $order = $this->number($compare->call(null, [$left, $right]));
                return $order > 0 ? 1 : ($order < 0 ? -1 : 0);
            });
        } else {
            $keys = array_map($this->string(...), $defined);
            asort($keys, SORT_STRING);
            $defined = array_map(static fn(int $index) => $defined[$index], array_keys($keys));
        }

        return array_pad(array_pad($defined, count($present), null), count($items), Hole::Absent);
    }

    private function installAccessors(JsObject $prototype): void
    {
        $engine = $this->engine;
        $this->method($prototype, 'slice', 2, function (mixed $self, array $arguments): JsObject {
            $items = $this->elements($self);
            $start = $this->relativeIndex($arguments[0] ?? null, count($items), 0);
            return $this->alike($self, array_slice($items, $start, max(0, $this->relativeIndex($arguments[1] ?? null, count($items), count($items)) - $start)));
        });
        $this->method($prototype, 'concat', 1, function (mixed $self, array $arguments): JsObject {
            $result = $this->isSpreadable($self) ? $this->elements($self) : [$self];
            foreach ($arguments as $argument) {
                $this->isSpreadable($argument) ? array_push($result, ...$this->elements($argument)) : $result[] = $argument;
            }
            return $this->alike($self, $result);
        });
        $this->method($prototype, 'join', 1, fn(mixed $self, array $arguments) => $this->join($self, ($arguments[0] ?? null) === null ? ',' : $this->string($arguments[0])));
        $this->method($prototype, 'toString', 0, fn(mixed $self) => $this->join($self, ','));
        $this->method($prototype, 'at', 1, function (mixed $self, array $arguments): mixed {
            $items = $this->items($self);
            $index = $this->integer($arguments[0] ?? null);
            return $items[$index < 0 ? count($items) + $index : $index] ?? null;
        });
        $this->method($prototype, 'flat', 0, fn(mixed $self, array $arguments) => $engine->newArray($this->flatten($this->elements($self), $this->integer($arguments[0] ?? null, 1))));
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
        foreach (self::present($items) as $item) {
            if ($depth > 0 && self::isArray($item)) {
                array_push($result, ...$this->flatten($this->elements($item), $depth - 1));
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
            $elements = $this->elements($self);
            $start = $this->relativeIndex($arguments[1] ?? null, count($elements), 0);
            foreach ($start === 0 ? $elements : array_slice($elements, $start, null, true) as $index => $element) {
                if ($operators->strictEquals($element, $arguments[0] ?? null)) {
                    return $index;
                }
            }
            return -1;
        });
        $this->method($prototype, 'lastIndexOf', 1, function (mixed $self, array $arguments) use ($operators): int {
            foreach (array_reverse($this->elements($self), true) as $index => $item) {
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

    private static function lengthOf(Engine $engine, JsObject $object): int
    {
        return $object instanceof JsArray ? count($object->items) : min(self::MAX_LENGTH, max(0, $engine->conversions->toInteger($object->get('length'))));
    }

    private static function elementAt(JsObject $object, int $index): mixed
    {
        return $object->has($index) ? $object->get($index) : Hole::Absent;
    }

    /** @return array{int,mixed} */
    private function search(mixed $self, array $arguments, bool $isReversed): array
    {
        $object = $this->engine->conversions->toObject($self);
        $length = self::lengthOf($this->engine, $object);
        $callback = $this->requireFunction($arguments[0] ?? null);
        $receiver = $arguments[1] ?? null;
        for ($step = 0; $step < $length; $step++) {
            $index = $isReversed ? $length - 1 - $step : $step;
            $item = $object->get($index);
            if (Conversions::truthy($callback->call($receiver, [$item, $index, $object]))) {
                return [$index, $item];
            }
        }

        return [-1, null];
    }

    private function installCallbacks(JsObject $prototype): void
    {
        $this->method($prototype, 'forEach', 1, function (mixed $self, array $arguments): void {
            $object = $this->engine->conversions->toObject($self);
            $length = self::lengthOf($this->engine, $object);
            $callback = $this->requireFunction($arguments[0] ?? null);
            $receiver = $arguments[1] ?? null;
            for ($index = 0; $index < $length; $index++) {
                $item = $object->items[$index] ?? self::elementAt($object, $index);
                if ($item !== Hole::Absent) {
                    $callback->call($receiver, [$item, $index, $object]);
                }
            }
        });
        $this->method($prototype, 'map', 1, function (mixed $self, array $arguments): JsObject {
            $object = $this->engine->conversions->toObject($self);
            $length = self::lengthOf($this->engine, $object);
            $callback = $this->requireFunction($arguments[0] ?? null);
            $receiver = $arguments[1] ?? null;
            $results = [];
            for ($index = 0; $index < $length; $index++) {
                $item = $object->items[$index] ?? self::elementAt($object, $index);
                $results[] = $item === Hole::Absent ? $item : $callback->call($receiver, [$item, $index, $object]);
            }
            return $this->alike($object, $results);
        });
        $this->method($prototype, 'filter', 1, function (mixed $self, array $arguments): JsObject {
            $object = $this->engine->conversions->toObject($self);
            $length = self::lengthOf($this->engine, $object);
            $callback = $this->requireFunction($arguments[0] ?? null);
            $receiver = $arguments[1] ?? null;
            $kept = [];
            for ($index = 0; $index < $length; $index++) {
                $item = $object->items[$index] ?? self::elementAt($object, $index);
                if ($item !== Hole::Absent && Conversions::truthy($callback->call($receiver, [$item, $index, $object]))) {
                    $kept[] = $item;
                }
            }
            return $this->alike($object, $kept);
        });
        $this->method($prototype, 'flatMap', 1, function (mixed $self, array $arguments): JsObject {
            $object = $this->engine->conversions->toObject($self);
            $length = self::lengthOf($this->engine, $object);
            $callback = $this->requireFunction($arguments[0] ?? null);
            $receiver = $arguments[1] ?? null;
            $results = [];
            for ($index = 0; $index < $length; $index++) {
                $item = $object->items[$index] ?? self::elementAt($object, $index);
                if ($item !== Hole::Absent) {
                    $results[] = $callback->call($receiver, [$item, $index, $object]);
                }
            }
            return $this->alike($object, $this->flatten($results, 1));
        });
        foreach (['some' => true, 'every' => false] as $name => $decisive) {
            $this->method($prototype, $name, 1, function (mixed $self, array $arguments) use ($decisive): bool {
                $object = $this->engine->conversions->toObject($self);
                $length = self::lengthOf($this->engine, $object);
                $callback = $this->requireFunction($arguments[0] ?? null);
                $receiver = $arguments[1] ?? null;
                for ($index = 0; $index < $length; $index++) {
                    $item = $object->items[$index] ?? self::elementAt($object, $index);
                    if ($item !== Hole::Absent && Conversions::truthy($callback->call($receiver, [$item, $index, $object])) === $decisive) {
                        return $decisive;
                    }
                }
                return !$decisive;
            });
        }
        foreach (['reduce' => false, 'reduceRight' => true] as $name => $isReversed) {
            $this->method($prototype, $name, 1, fn(mixed $self, array $arguments) => $this->reduce($self, $arguments, $isReversed));
        }
    }

    private function reduce(mixed $self, array $arguments, bool $isReversed): mixed
    {
        $object = $this->engine->conversions->toObject($self);
        $length = self::lengthOf($this->engine, $object);
        $callback = $this->requireFunction($arguments[0] ?? null);
        $hasAccumulator = count($arguments) > 1;
        $accumulator = $arguments[1] ?? null;
        for ($step = 0; $step < $length; $step++) {
            $index = $isReversed ? $length - 1 - $step : $step;
            $item = $object->items[$index] ?? self::elementAt($object, $index);
            if ($item === Hole::Absent) {
                continue;
            }
            $accumulator = $hasAccumulator ? $callback->call(null, [$accumulator, $item, $index, $object]) : $item;
            $hasAccumulator = true;
        }
        if (!$hasAccumulator) {
            $this->fail('TypeError', 'Reduce of empty array with no initial value');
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
            yield $project($index, $self->items[$index] ?? $self->get($index));
        }
    }
}
