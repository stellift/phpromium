<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\Strings;

final class ObjectBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $engine = $this->engine;
        $prototype = $engine->realm->objectPrototype;
        $object = $this->constructor($global, 'Object', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($engine, $prototype) {
            $value = $arguments[0] ?? null;
            if ($value === null || $value === JsNull::Null) {
                return $engine->newObject([], $engine->prototypeFor($newTarget, $prototype));
            }
            return $engine->conversions->toObject($value);
        });
        $this->installPrototype($prototype);
        $this->installEnumeration($object);
        $this->installDescriptors($object);
        $this->installIntegrity($object);
        $this->installReflect($global);
    }

    private function installPrototype(JsObject $prototype): void
    {
        $this->method($prototype, 'hasOwnProperty', 1, fn(mixed $self, array $arguments) => $this->hasOwn($self, $arguments[0] ?? null));
        $this->method($prototype, 'propertyIsEnumerable', 1, fn(mixed $self, array $arguments) => $self instanceof JsObject
            && in_array($this->string($arguments[0] ?? null), $self->enumerableKeys(), true));
        $this->method($prototype, 'isPrototypeOf', 1, static function (mixed $self, array $arguments): bool {
            for ($object = ($arguments[0] ?? null) instanceof JsObject ? $arguments[0]->prototype : null; $object !== null; $object = $object->prototype) {
                if ($object === $self) {
                    return true;
                }
            }
            return false;
        });
        $this->method($prototype, 'valueOf', 0, static fn(mixed $self) => $self);
        $this->method($prototype, 'toLocaleString', 0, fn(mixed $self) => $this->string($self));
        $this->method($prototype, 'toString', 0, function (mixed $self): string {
            if ($self === null || $self === JsNull::Null) {
                return $self === null ? '[object Undefined]' : '[object Null]';
            }
            $object = $this->engine->conversions->toObject($self);
            $tag = $object->get(JsSymbol::TO_STRING_TAG);
            return '[object ' . (is_string($tag) ? $tag : $object->className()) . ']';
        });
        $this->getter(
            $prototype,
            '__proto__',
            static fn(JsObject $self) => $self->prototype ?? JsNull::Null,
            static function (JsObject $self, mixed $value): void {
                if ($value instanceof JsObject || $value === JsNull::Null) {
                    $self->prototype = $value instanceof JsObject ? $value : null;
                }
            },
        );
    }

    private function installEnumeration(JsObject $object): void
    {
        $engine = $this->engine;
        $this->method($object, 'keys', 1, fn(mixed $self, array $arguments) => $engine->newArray($this->enumerableKeys($arguments[0] ?? null)));
        $this->method($object, 'values', 1, fn(mixed $self, array $arguments) => $engine->newArray(array_map(
            static fn(string $key) => $engine->properties->getKeyed($arguments[0], $key),
            $this->enumerableKeys($arguments[0] ?? null),
        )));
        $this->method($object, 'entries', 1, fn(mixed $self, array $arguments) => $engine->newArray(array_map(
            static fn(string $key) => $engine->newArray([$key, $engine->properties->getKeyed($arguments[0], $key)]),
            $this->enumerableKeys($arguments[0] ?? null),
        )));
        $this->method($object, 'assign', 2, static function (mixed $self, array $arguments) use ($engine): JsObject {
            $target = $engine->conversions->toObject(array_shift($arguments));
            foreach ($arguments as $source) {
                foreach ($source instanceof JsObject ? $source->enumerableKeys() : [] as $key) {
                    $target->set($key, $source->get($key));
                }
            }
            return $target;
        });
        $this->method($object, 'fromEntries', 1, static function (mixed $self, array $arguments) use ($engine): JsObject {
            $result = $engine->newObject();
            foreach ($engine->iteration->toList($arguments[0] ?? null) as $entry) {
                $result->define($engine->conversions->toPropertyKey($entry->get(0)), $entry->get(1));
            }
            return $result;
        });
        $this->method($object, 'groupBy', 2, static function (mixed $self, array $arguments) use ($engine): JsObject {
            $groups = $engine->newObject();
            foreach ($engine->iteration->toList($arguments[0] ?? null) as $index => $item) {
                $key = $engine->conversions->toPropertyKey($engine->call($arguments[1] ?? null, null, [$item, $index]));
                $groups->properties[$key] ??= $engine->newArray();
                $groups->properties[$key]->items[] = $item;
            }
            return $groups;
        });
        $this->method($object, 'is', 2, static function (mixed $self, array $arguments) use ($engine): bool {
            [$left, $right] = $arguments + [null, null];
            if (is_float($left) && is_nan($left)) {
                return is_float($right) && is_nan($right);
            }
            return $engine->operators->strictEquals($left, $right) && ($left !== 0.0 && $right !== 0.0 || fdiv(1, $left) === fdiv(1, $right));
        });
    }

    private function installDescriptors(JsObject $object): void
    {
        $engine = $this->engine;
        $this->method($object, 'create', 2, function (mixed $self, array $arguments) use ($engine): JsObject {
            $created = new JsObject(($arguments[0] ?? null) instanceof JsObject ? $arguments[0] : null);
            return ($arguments[1] ?? null) instanceof JsObject ? $this->defineAll($created, $arguments[1]) : $created;
        });
        $this->method($object, 'getPrototypeOf', 1, static fn(mixed $self, array $arguments) => $engine->conversions->toObject($arguments[0] ?? null)->prototype ?? JsNull::Null);
        $this->method($object, 'setPrototypeOf', 2, static function (mixed $self, array $arguments): mixed {
            $arguments[0]->prototype = $arguments[1] instanceof JsObject ? $arguments[1] : null;
            return $arguments[0];
        });
        $this->method($object, 'defineProperty', 3, function (mixed $self, array $arguments): JsObject {
            [$target, $key, $descriptor] = $arguments + [null, null, null];
            if (!$target instanceof JsObject || !$descriptor instanceof JsObject) {
                $this->fail('TypeError', 'Object.defineProperty called on non-object');
            }
            $this->define($target, $this->engine->conversions->toPropertyKey($key), $descriptor);
            return $target;
        });
        $this->method($object, 'defineProperties', 2, fn(mixed $self, array $arguments) => $this->defineAll($arguments[0], $arguments[1]));
        $this->method($object, 'getOwnPropertyDescriptor', 2, fn(mixed $self, array $arguments) => $this->describe(
            $engine->conversions->toObject($arguments[0] ?? null),
            $engine->conversions->toPropertyKey($arguments[1] ?? null),
        ));
        $this->method($object, 'getOwnPropertyDescriptors', 1, function (mixed $self, array $arguments) use ($engine): JsObject {
            $result = $engine->newObject();
            foreach ($arguments[0]->ownKeys() as $key) {
                $result->define($key, $this->describe($arguments[0], $key));
            }
            return $result;
        });
        $this->method($object, 'getOwnPropertyNames', 1, fn(mixed $self, array $arguments) => $engine->newArray($this->ownNames($engine->conversions->toObject($arguments[0] ?? null))));
        $this->method($object, 'getOwnPropertySymbols', 1, fn(mixed $self, array $arguments) => $engine->newArray($this->ownSymbols($arguments[0])));
        $this->method($object, 'hasOwn', 2, fn(mixed $self, array $arguments) => $this->hasOwn($arguments[0] ?? null, $arguments[1] ?? null));
    }

    private function installIntegrity(JsObject $object): void
    {
        $this->method($object, 'freeze', 1, static function (mixed $self, array $arguments): mixed {
            $value = $arguments[0] ?? null;
            if ($value instanceof JsObject) {
                $value->freeze();
            }
            return $value;
        });
        $this->method($object, 'isFrozen', 1, static fn(mixed $self, array $arguments) => !($arguments[0] ?? null) instanceof JsObject || $arguments[0]->isFrozen());
        foreach (['preventExtensions', 'seal'] as $name) {
            $this->method($object, $name, 1, static function (mixed $self, array $arguments): mixed {
                if (($arguments[0] ?? null) instanceof JsObject) {
                    $arguments[0]->extensible = false;
                }
                return $arguments[0] ?? null;
            });
        }
        $this->method($object, 'isExtensible', 1, static fn(mixed $self, array $arguments) => ($arguments[0] ?? null) instanceof JsObject && $arguments[0]->extensible);
        $this->method($object, 'isSealed', 1, static fn(mixed $self, array $arguments) => !($arguments[0] ?? null) instanceof JsObject || !$arguments[0]->extensible);
    }

    private function installReflect(JsObject $global): void
    {
        $engine = $this->engine;
        $reflect = $engine->newObject();
        $global->define('Reflect', $reflect, JsObject::HIDDEN);
        $key = $engine->conversions->toPropertyKey(...);
        $this->method($reflect, 'get', 2, static fn(mixed $self, array $arguments) => $arguments[0]->get($key($arguments[1] ?? null), $arguments[2] ?? $arguments[0]));
        $this->method($reflect, 'set', 3, static fn(mixed $self, array $arguments) => $arguments[0]->set($key($arguments[1] ?? null), $arguments[2] ?? null));
        $this->method($reflect, 'has', 2, static fn(mixed $self, array $arguments) => $arguments[0]->has($key($arguments[1] ?? null)));
        $this->method($reflect, 'deleteProperty', 2, static fn(mixed $self, array $arguments) => $arguments[0]->delete($key($arguments[1] ?? null)));
        $this->method($reflect, 'ownKeys', 1, fn(mixed $self, array $arguments) => $engine->newArray([...$this->ownNames($arguments[0]), ...$this->ownSymbols($arguments[0])]));
        $this->method($reflect, 'getPrototypeOf', 1, static fn(mixed $self, array $arguments) => $arguments[0]->prototype ?? JsNull::Null);
        $this->method($reflect, 'defineProperty', 3, function (mixed $self, array $arguments) use ($key): bool {
            $this->define($arguments[0], $key($arguments[1]), $arguments[2]);
            return true;
        });
        $this->method($reflect, 'apply', 3, static fn(mixed $self, array $arguments) => $engine->call($arguments[0] ?? null, $arguments[1] ?? null, $engine->iteration->toList($arguments[2] ?? '')));
        $this->method($reflect, 'construct', 2, fn(mixed $self, array $arguments) => $this->requireFunction($arguments[0] ?? null)->construct($engine->iteration->toList($arguments[1] ?? ''), $arguments[2] ?? $arguments[0]));
    }

    private function hasOwn(mixed $object, mixed $key): bool
    {
        return $this->engine->conversions->toObject($object)->hasOwn($this->engine->conversions->toPropertyKey($key));
    }

    /** @return list<string> */
    private function enumerableKeys(mixed $value): array
    {
        if (is_string($value)) {
            return array_map(strval(...), array_keys(Strings::characters($value)));
        }

        return $this->engine->conversions->toObject($value)->enumerableKeys();
    }

    /** @return list<string> */
    private function ownNames(JsObject $object): array
    {
        $names = array_map(strval(...), $object->ownKeys());
        if ($object instanceof JsArray) {
            $names[] = 'length';
        }

        return array_values(array_filter($names, static fn(string $name) => $name === '' || $name[0] !== "\0"));
    }

    /** @return list<JsSymbol> */
    private function ownSymbols(JsObject $object): array
    {
        return array_values(array_filter(array_map(static fn(string|int $key) => JsSymbol::fromKey((string) $key), $object->ownKeys())));
    }

    private function defineAll(JsObject $target, JsObject $descriptors): JsObject
    {
        foreach ($descriptors->enumerableKeys() as $key) {
            $this->define($target, $key, $descriptors->get($key));
        }

        return $target;
    }

    private function define(JsObject $target, string|int $key, JsObject $descriptor): void
    {
        $exists = $target->hasOwn($key);
        $current = $target->flags[$key] ?? 0;
        if ($exists && ($current & JsObject::LOCKED) && ($current & JsObject::READ_ONLY)) {
            $this->fail('TypeError', "Cannot redefine property: $key");
        }
        if (!$exists && !$target->extensible) {
            $this->fail('TypeError', "Cannot define property $key, object is not extensible");
        }
        $flags = 0;
        foreach (['enumerable' => JsObject::HIDDEN, 'writable' => JsObject::READ_ONLY, 'configurable' => JsObject::LOCKED] as $name => $flag) {
            $isRestricted = $descriptor->has($name) ? !Conversions::truthy($descriptor->get($name)) : (!$exists || ($current & $flag) !== 0);
            $flags |= $isRestricted ? $flag : 0;
        }
        $getter = $descriptor->get('get');
        $setter = $descriptor->get('set');
        if ($getter instanceof JsFunction || $setter instanceof JsFunction) {
            $target->defineAccessor($key, $getter instanceof JsFunction ? $getter : null, $setter instanceof JsFunction ? $setter : null, $flags & ~JsObject::READ_ONLY);
            return;
        }
        $target->define($key, $descriptor->has('value') ? $descriptor->get('value') : ($target->properties[$key] ?? null), $flags);
    }

    private function describe(JsObject $object, string|int $key): ?JsObject
    {
        if (!$object->hasOwn($key)) {
            return null;
        }
        $flags = $object->flags[$key] ?? 0;
        $accessor = $object->accessors[$key] ?? null;
        $value = $accessor === null
            ? ['value' => $object->get($key), 'writable' => ($flags & JsObject::READ_ONLY) === 0]
            : ['get' => $accessor->getter, 'set' => $accessor->setter];

        return $this->engine->newObject($value + ['enumerable' => ($flags & JsObject::HIDDEN) === 0, 'configurable' => ($flags & JsObject::LOCKED) === 0]);
    }
}
