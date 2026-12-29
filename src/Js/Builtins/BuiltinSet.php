<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Closure;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsIterator;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\NativeFunction;

abstract class BuiltinSet
{
    public function __construct(protected readonly Engine $engine) {}

    abstract public function install(JsObject $global): void;

    protected function method(JsObject $target, string $name, int $arity, Closure $body, ?string $key = null): NativeFunction
    {
        $function = $this->engine->nativeFunction($name, $arity, $body);
        $target->define($key ?? $name, $function, JsObject::HIDDEN);

        return $function;
    }

    protected function getter(JsObject $target, string $name, Closure $read, ?Closure $write = null, ?string $key = null): void
    {
        $getter = $this->engine->nativeFunction("get $name", 0, static fn(mixed $self) => $read($self));
        $setter = $write === null ? null : $this->engine->nativeFunction("set $name", 1, static fn(mixed $self, array $arguments) => $write($self, $arguments[0] ?? null));
        $target->defineAccessor($key ?? $name, $getter, $setter);
    }

    protected function constructor(JsObject $global, string $name, int $arity, JsObject $prototype, Closure $body): NativeFunction
    {
        $constructor = new NativeFunction($this->engine, $name, $arity, $body, true);
        $constructor->define('prototype', $prototype, JsObject::HIDDEN | JsObject::READ_ONLY | JsObject::LOCKED);
        $prototype->define('constructor', $constructor, JsObject::HIDDEN);
        $global->define($name, $constructor, JsObject::HIDDEN);

        return $constructor;
    }

    protected function species(JsObject $constructor): void
    {
        $this->getter($constructor, '[Symbol.species]', static fn(mixed $self) => $self, null, JsSymbol::SPECIES);
    }

    protected function constants(JsObject $target, array $values): void
    {
        foreach ($values as $name => $value) {
            $target->define($name, $value, JsObject::HIDDEN | JsObject::READ_ONLY | JsObject::LOCKED);
        }
    }

    protected function requireFunction(mixed $value): JsFunction
    {
        if (!$value instanceof JsFunction) {
            $this->fail('TypeError', Inspector::summary($value) . ' is not a function');
        }

        return $value;
    }

    protected function requireNew(?JsObject $newTarget, string $name): JsObject
    {
        return $newTarget ?? $this->fail('TypeError', "Constructor $name requires 'new'");
    }

    protected function fail(string $type, string $message): never
    {
        $this->engine->throwError($type, $message);
    }

    protected function iterator(\Iterator $source): JsIterator
    {
        return new JsIterator($this->engine->realm->iteratorPrototype, $source);
    }

    protected function string(mixed $value): string
    {
        return $this->engine->conversions->toString($value);
    }

    protected function number(mixed $value): int|float
    {
        return $this->engine->conversions->toNumber($value);
    }

    protected function integer(mixed $value, int $default = 0): int
    {
        return $this->engine->conversions->toInteger($value, $default);
    }

    protected function relativeIndex(mixed $value, int $length, int $default): int
    {
        $index = $this->integer($value, $default);

        return $index < 0 ? max(0, $length + $index) : min($index, $length);
    }
}
