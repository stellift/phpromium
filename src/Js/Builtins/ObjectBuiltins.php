<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsArray;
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
    }

    private function installPrototype(JsObject $prototype): void
    {
        $engine = $this->engine;
        $this->method($prototype, 'hasOwnProperty', 1, fn(mixed $self, array $arguments) => $this->hasOwn($self, $arguments[0] ?? null));
        $this->method($prototype, 'propertyIsEnumerable', 1, fn(mixed $self, array $arguments) => $self instanceof JsObject
            && in_array($this->string($arguments[0] ?? null), $self->enumerableKeys(), true));
        $this->method($prototype, 'isPrototypeOf', 1, static function (mixed $self, array $arguments): bool {
            for ($object = ($arguments[0] ?? null) instanceof JsObject ? $arguments[0]->getPrototype() : null; $object !== null; $object = $object->getPrototype()) {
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
            fn(mixed $self) => $engine->conversions->toObject($self)->getPrototype() ?? JsNull::Null,
            function (mixed $self, mixed $value): void {
                if ($self instanceof JsObject && ($value instanceof JsObject || $value === JsNull::Null)) {
                    $this->changePrototype($self, $value);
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
                $source = is_string($source) ? $engine->newArray(Strings::characters($source)) : $source;
                foreach ($source instanceof JsObject ? $source->copyableKeys() : [] as $key) {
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
        $this->method($object, 'is', 2, static fn(mixed $self, array $arguments) => $engine->operators->sameValue($arguments[0] ?? null, $arguments[1] ?? null));
    }

    private function installDescriptors(JsObject $object): void
    {
        $engine = $this->engine;
        $this->method($object, 'create', 2, function (mixed $self, array $arguments) use ($engine): JsObject {
            if (!($arguments[0] ?? null) instanceof JsObject && ($arguments[0] ?? null) !== JsNull::Null) {
                $this->fail('TypeError', 'Object prototype may only be an Object or null: ' . Inspector::summary($arguments[0] ?? null));
            }
            $created = new JsObject($arguments[0] instanceof JsObject ? $arguments[0] : null);
            return ($arguments[1] ?? null) instanceof JsObject ? $this->defineAll($created, $arguments[1]) : $created;
        });
        $this->method($object, 'getPrototypeOf', 1, static fn(mixed $self, array $arguments) => $engine->conversions->toObject($arguments[0] ?? null)->getPrototype() ?? JsNull::Null);
        $this->method($object, 'setPrototypeOf', 2, function (mixed $self, array $arguments): mixed {
            if ($arguments[0] instanceof JsObject) {
                $this->changePrototype($arguments[0], $arguments[1] ?? null);
            }
            return $arguments[0];
        });
        $this->method($object, 'defineProperty', 3, function (mixed $self, array $arguments): JsObject {
            [$target, $key, $descriptor] = $arguments + [null, null, null];
            if (!$target instanceof JsObject) {
                $this->fail('TypeError', 'Object.defineProperty called on non-object');
            }
            $this->define($target, $this->engine->conversions->toPropertyKey($key), $descriptor);
            return $target;
        });
        $this->method($object, 'defineProperties', 2, fn(mixed $self, array $arguments) => $this->defineAll($arguments[0], $arguments[1]));
        $this->method($object, 'getOwnPropertyDescriptor', 2, static fn(mixed $self, array $arguments) => $engine->descriptors->describe(
            $engine->conversions->toObject($arguments[0] ?? null),
            $engine->conversions->toPropertyKey($arguments[1] ?? null),
        ));
        $this->method($object, 'getOwnPropertyDescriptors', 1, function (mixed $self, array $arguments) use ($engine): JsObject {
            $result = $engine->newObject();
            foreach ($arguments[0]->ownKeys() as $key) {
                $result->define($key, $engine->descriptors->describe($arguments[0], $key));
            }
            return $result;
        });
        $this->method($object, 'getOwnPropertyNames', 1, fn(mixed $self, array $arguments) => $engine->newArray(self::ownNames($engine->conversions->toObject($arguments[0] ?? null))));
        $this->method($object, 'getOwnPropertySymbols', 1, fn(mixed $self, array $arguments) => $engine->newArray(self::ownSymbols($arguments[0])));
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
            $this->method($object, $name, 1, static function (mixed $self, array $arguments) use ($name): mixed {
                if (($arguments[0] ?? null) instanceof JsObject) {
                    $arguments[0]->$name();
                }
                return $arguments[0] ?? null;
            });
        }
        $this->method($object, 'isExtensible', 1, static fn(mixed $self, array $arguments) => ($arguments[0] ?? null) instanceof JsObject && $arguments[0]->isExtensible());
        $this->method($object, 'isSealed', 1, static fn(mixed $self, array $arguments) => !($arguments[0] ?? null) instanceof JsObject || $arguments[0]->isSealed());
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
    public static function ownNames(JsObject $object): array
    {
        $names = array_map(strval(...), $object->ownKeys());
        if ($object instanceof JsArray) {
            $names[] = 'length';
        }

        return array_values(array_filter($names, static fn(string $name) => $name === '' || $name[0] !== "\0"));
    }

    /** @return list<JsSymbol> */
    public static function ownSymbols(JsObject $object): array
    {
        return array_values(array_filter(array_map(static fn(string|int $key) => JsSymbol::fromKey((string) $key), $object->ownKeys())));
    }

    private function defineAll(JsObject $target, JsObject $descriptors): JsObject
    {
        foreach ($descriptors->copyableKeys() as $key) {
            $this->define($target, $key, $descriptors->get($key));
        }

        return $target;
    }

    private function define(JsObject $target, string|int $key, mixed $descriptor): void
    {
        if (!$descriptor instanceof JsObject) {
            $this->fail('TypeError', 'Property description must be an object: ' . Inspector::summary($descriptor));
        }
        if (!$this->engine->descriptors->define($target, $key, $descriptor)) {
            $name = JsSymbol::fromKey((string) $key)?->describe() ?? $key;
            $this->fail('TypeError', $target->hasOwn($key) ? "Cannot redefine property: $name" : "Cannot define property $name, object is not extensible");
        }
    }

    private function changePrototype(JsObject $target, mixed $prototype): void
    {
        if (!$target->setPrototype($prototype instanceof JsObject ? $prototype : null)) {
            $this->fail('TypeError', $target->isExtensible() ? 'Cyclic __proto__ value' : "#<{$target->className()}> is not extensible");
        }
    }
}
