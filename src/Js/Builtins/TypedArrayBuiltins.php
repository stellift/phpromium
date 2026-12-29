<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\ElementType;
use Phpromium\Js\Runtime\JsArrayBuffer;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\JsTypedArray;
use Phpromium\Js\Runtime\NativeFunction;

final class TypedArrayBuiltins extends BuiltinSet
{
    private const SHARED_WITH_ARRAY = [
        'at', 'entries', 'every', 'find', 'findIndex', 'findLast', 'findLastIndex', 'forEach', 'includes', 'indexOf', 'join', 'keys',
        'lastIndexOf', 'reduce', 'reduceRight', 'some', 'toString', 'values', JsSymbol::ITERATOR,
    ];
    private const MAX_LENGTH = 200_000_000;

    public function install(JsObject $global): void
    {
        $prototype = $this->engine->newObject();
        $base = new NativeFunction($this->engine, 'TypedArray', 0, fn() => $this->fail('TypeError', 'Abstract class TypedArray not directly constructable'), true);
        $base->define('prototype', $prototype, JsObject::HIDDEN | JsObject::READ_ONLY | JsObject::LOCKED);
        $prototype->define('constructor', $base, JsObject::HIDDEN);
        $this->installFactories($base);
        foreach (self::SHARED_WITH_ARRAY as $name) {
            $prototype->define($name, $this->engine->realm->arrayPrototype->get($name), JsObject::HIDDEN);
        }
        $this->installProperties($prototype);
        $this->installCopies($prototype);
        $this->installMutators($prototype);
        foreach (ElementType::cases() as $type) {
            $this->installType($global, $type, $base, $prototype);
        }
    }

    private function installType(JsObject $global, ElementType $type, JsObject $base, JsObject $basePrototype): void
    {
        $prototype = $this->engine->newObject([], $basePrototype);
        $this->engine->realm->typedArrayPrototypes[$type->value] = $prototype;
        $name = "{$type->value}Array";
        $constructor = $this->constructor($global, $name, 3, $prototype, fn(mixed $self, array $arguments, ?JsObject $newTarget) => $this->create(
            $type,
            $this->engine->prototypeFor($this->requireNew($newTarget, $name), $prototype),
            $arguments,
        ));
        $constructor->prototype = $base;
        foreach ([$constructor, $prototype] as $target) {
            $this->constants($target, ['BYTES_PER_ELEMENT' => $type->size()]);
        }
    }

    private function create(ElementType $type, JsObject $prototype, array $arguments): JsTypedArray
    {
        $source = $arguments[0] ?? null;
        if ($source instanceof JsArrayBuffer) {
            return $this->view($type, $prototype, $source, $this->integer($arguments[1] ?? null), $arguments[2] ?? null);
        }
        if (!$source instanceof JsObject) {
            return $this->allocate($type, $prototype, $this->integer($source));
        }
        $items = match (true) {
            $source instanceof JsTypedArray => $source->toList(),
            $source->get(JsSymbol::ITERATOR) !== null => $this->engine->iteration->toList($source),
            default => ArrayBuiltins::listFrom($this->engine, $source),
        };

        return $this->fromList($type, $prototype, $items);
    }

    private function view(ElementType $type, JsObject $prototype, JsArrayBuffer $buffer, int $offset, mixed $length): JsTypedArray
    {
        $available = strlen($buffer->bytes) - $offset;
        if ($offset % $type->size() !== 0) {
            $this->fail('RangeError', "start offset of {$type->value}Array should be a multiple of {$type->size()}");
        }
        if ($length === null && $available % $type->size() !== 0) {
            $this->fail('RangeError', "byte length of {$type->value}Array should be a multiple of {$type->size()}");
        }
        $count = $length === null ? intdiv($available, $type->size()) : $this->integer($length);
        if ($available < 0 || $count < 0 || $count * $type->size() > $available) {
            $this->fail('RangeError', "Invalid typed array length: $count");
        }

        return new JsTypedArray($prototype, $this->engine->conversions, $type, $buffer, $offset, $count);
    }

    private function allocate(ElementType $type, JsObject $prototype, int $length): JsTypedArray
    {
        if ($length < 0 || $length * $type->size() > self::MAX_LENGTH) {
            $this->fail('RangeError', "Invalid typed array length: $length");
        }
        $buffer = new JsArrayBuffer($this->engine->realm->arrayBufferPrototype, str_repeat("\0", $length * $type->size()));

        return new JsTypedArray($prototype, $this->engine->conversions, $type, $buffer, 0, $length);
    }

    /** @param list<mixed> $items */
    private function fromList(ElementType $type, JsObject $prototype, array $items): JsTypedArray
    {
        $array = $this->allocate($type, $prototype, count($items));
        $array->writeAll($items);

        return $array;
    }

    /** @param list<mixed> $items */
    private function sameType(JsTypedArray $array, array $items): JsTypedArray
    {
        return $this->fromList($array->type, $this->engine->realm->typedArrayPrototypes[$array->type->value], $items);
    }

    private function installFactories(JsObject $base): void
    {
        $this->method($base, 'from', 1, function (JsObject $self, array $arguments): JsObject {
            $items = $this->engine->realm->global->get('Array')->get('from')->call(null, $arguments);
            return $this->engine->construct($self, [$items]);
        });
        $this->method($base, 'of', 0, fn(JsObject $self, array $arguments) => $this->engine->construct($self, [$this->engine->newArray($arguments)]));
        $this->species($base);
    }

    private function installProperties(JsObject $prototype): void
    {
        $this->getter($prototype, 'buffer', static fn(JsTypedArray $self) => $self->buffer);
        $this->getter($prototype, 'byteOffset', static fn(JsTypedArray $self) => $self->byteOffset);
        $this->getter($prototype, 'byteLength', static fn(JsTypedArray $self) => $self->byteLength());
        $this->getter($prototype, 'length', static fn(JsTypedArray $self) => $self->length);
        $this->getter($prototype, '[Symbol.toStringTag]', static fn(mixed $self) => $self instanceof JsTypedArray ? $self->className() : null, null, JsSymbol::TO_STRING_TAG);
    }

    private function installCopies(JsObject $prototype): void
    {
        $this->method($prototype, 'subarray', 2, function (JsTypedArray $self, array $arguments): JsTypedArray {
            $start = $this->relativeIndex($arguments[0] ?? null, $self->length, 0);
            $end = $this->relativeIndex($arguments[1] ?? null, $self->length, $self->length);
            return new JsTypedArray($self->prototype, $this->engine->conversions, $self->type, $self->buffer, $self->byteOffset + $start * $self->type->size(), max(0, $end - $start));
        });
        $this->method($prototype, 'slice', 2, function (JsTypedArray $self, array $arguments): JsTypedArray {
            $start = $this->relativeIndex($arguments[0] ?? null, $self->length, 0);
            $count = max(0, $this->relativeIndex($arguments[1] ?? null, $self->length, $self->length) - $start);
            $copy = $this->allocate($self->type, $this->engine->realm->typedArrayPrototypes[$self->type->value], $count);
            $copy->writeBytes(substr($self->buffer->bytes, $self->byteOffset + $start * $self->type->size(), $copy->byteLength()));
            return $copy;
        });
        foreach (['map', 'filter', 'toSorted', 'toReversed', 'with'] as $name) {
            $generic = $this->engine->realm->arrayPrototype->get($name);
            $this->method($prototype, $name, 1, function (JsTypedArray $self, array $arguments) use ($generic, $name): JsTypedArray {
                if ($name === 'toSorted' && ($arguments[0] ?? null) === null) {
                    return $this->sameType($self, self::sorted($self->toList()));
                }
                return $this->sameType($self, $generic->call($self, $arguments)->items);
            });
        }
    }

    /**
     * @param list<mixed> $items
     * @return list<mixed>
     */
    private static function sorted(array $items): array
    {
        is_object($items[0] ?? null) ? usort($items, static fn($left, $right) => $left->compare($right)) : sort($items, SORT_NUMERIC);

        return $items;
    }

    private function installMutators(JsObject $prototype): void
    {
        $this->method($prototype, 'set', 1, function (JsTypedArray $self, array $arguments): void {
            $source = $arguments[0] ?? null;
            $position = $this->integer($arguments[1] ?? null);
            $isSameType = $source instanceof JsTypedArray && $source->type === $self->type;
            $items = $isSameType ? [] : ($source instanceof JsTypedArray ? $source->toList() : ArrayBuiltins::listFrom($this->engine, $this->engine->conversions->toObject($source)));
            if ($position < 0 || $position + ($isSameType ? $source->length : count($items)) > $self->length) {
                $this->fail('RangeError', 'offset is out of bounds');
            }
            $isSameType ? $self->writeBytes($source->bytes(), $position) : $self->writeAll($items, $position);
        });
        $this->method($prototype, 'fill', 1, function (JsTypedArray $self, array $arguments): JsTypedArray {
            $start = $this->relativeIndex($arguments[1] ?? null, $self->length, 0);
            $count = max(0, $this->relativeIndex($arguments[2] ?? null, $self->length, $self->length) - $start);
            if ($count > 0) {
                $value = $arguments[0] ?? null;
                $element = $self->type->pack($self->type->isBigInt() ? $this->engine->conversions->toBigInt($value) : $this->number($value));
                $self->writeBytes(str_repeat($element, $count), $start);
            }
            return $self;
        });
        $this->method($prototype, 'reverse', 0, static function (JsTypedArray $self): JsTypedArray {
            $self->writeAll(array_reverse($self->toList()));
            return $self;
        });
        $this->method($prototype, 'copyWithin', 2, function (JsTypedArray $self, array $arguments): JsTypedArray {
            $target = $this->relativeIndex($arguments[0] ?? null, $self->length, 0);
            $start = $this->relativeIndex($arguments[1] ?? null, $self->length, 0);
            $count = min($this->relativeIndex($arguments[2] ?? null, $self->length, $self->length) - $start, $self->length - $target);
            $self->writeBytes(substr($self->bytes(), $start * $self->type->size(), max(0, $count) * $self->type->size()), $target);
            return $self;
        });
        $this->method($prototype, 'sort', 1, function (JsTypedArray $self, array $arguments): JsTypedArray {
            $items = $self->toList();
            if (($arguments[0] ?? null) === null) {
                $items = self::sorted($items);
            } else {
                $compare = $this->requireFunction($arguments[0]);
                usort($items, fn(mixed $left, mixed $right) => $this->number($compare->call(null, [$left, $right])) <=> 0);
            }
            $self->writeAll($items);
            return $self;
        });
        $this->method($prototype, 'toLocaleString', 0, static fn(JsTypedArray $self) => implode(',', array_map(Conversions::floatToString(...), array_map(floatval(...), $self->toList()))));
    }
}
