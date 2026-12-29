<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Closure;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Engine;
use Phpromium\Js\Jit\Codegen\ClassTable;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\GeneratorReturn;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\IteratorRecord;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsBigInt;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\Operators;
use Phpromium\Js\Runtime\PropertyAccess;
use Phpromium\Js\Runtime\RuntimeFunctions;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class MaglevRuntime
{
    private readonly RuntimeFunctions $runtime;
    private readonly Operators $operators;
    private readonly PropertyAccess $properties;
    private readonly JsObject $global;

    /** @param Closure(): string $calleeName */
    public function __construct(private readonly Engine $engine, private readonly ClassTable $classes, private readonly Closure $calleeName)
    {
        $this->runtime = $engine->runtime;
        $this->operators = $engine->operators;
        $this->properties = $engine->properties;
        $this->global = $engine->realm->global;
    }

    public function getNamed(mixed $target, string|int $key): mixed
    {
        if (!$target instanceof JsObject) {
            return $this->properties->getNamed($target, $key);
        }
        $this->classes->learn($target);
        for ($prototype = $target->prototype; $prototype !== null; $prototype = $prototype->prototype) {
            $this->classes->learn($prototype);
        }

        return $target->properties[$key] ?? $target->get($key);
    }

    public function setNamed(mixed $target, string|int $key, mixed $value, bool $isStrict): void
    {
        if ($target instanceof JsObject) {
            $this->classes->learn($target);
        }
        $this->properties->setNamed($target, $key, $value, $isStrict);
    }

    public function getKeyed(mixed $target, mixed $key): mixed
    {
        if ($target instanceof JsObject) {
            $this->classes->learn($target);
        }

        return $this->properties->getKeyed($target, $key);
    }

    public function setKeyed(mixed $target, mixed $key, mixed $value, bool $isStrict): void
    {
        if ($target instanceof JsObject) {
            $this->classes->learn($target);
        }
        $this->properties->setKeyed($target, $key, $value, $isStrict);
    }

    public function deleteKeyed(mixed $target, mixed $key): bool
    {
        return $this->properties->delete($target, $key);
    }

    public function loadGlobal(JsObject $global, string $name): mixed
    {
        $this->classes->learn($global);

        return $global->properties[$name] ?? $this->runtime->loadGlobal($name);
    }

    public function storeGlobal(string $name, mixed $value, bool $mustExist): void
    {
        $this->runtime->storeGlobal($name, $value, $mustExist);
    }

    public function typeofGlobal(string $name): string
    {
        return $this->runtime->typeofGlobal($name);
    }

    public function storeScopeSlot(Scope $scope, int $slot, mixed $value): void
    {
        $scope->slots[$slot] = $value;
    }

    public function call(mixed $function, mixed $self, mixed ...$arguments): mixed
    {
        return $function instanceof JsFunction
            ? $function->call($self, $arguments)
            : $this->engine->call($function, $self, $arguments, ($this->calleeName)());
    }

    public function callSpread(mixed $function, mixed $self, JsArray $arguments): mixed
    {
        return $this->engine->call($function, $self, $arguments->items, ($this->calleeName)());
    }

    public function construct(mixed $constructor, mixed ...$arguments): JsObject
    {
        return $constructor instanceof JsFunction && $constructor->isConstructor()
            ? $constructor->construct($arguments, $constructor)
            : $this->engine->construct($constructor, $arguments, ($this->calleeName)());
    }

    public function superCall(JsArray $arguments, JsObject $home, mixed $newTarget): JsObject
    {
        return $this->engine->runtime->superCall($arguments->items, $home, $newTarget);
    }

    public function superConstruct(ScriptFunction $class, mixed $newTarget, mixed ...$arguments): JsObject
    {
        return $this->engine->runtime->superConstruct($class, $newTarget, $arguments);
    }

    public function initializeFields(ScriptFunction $class, JsObject $self): JsObject
    {
        return $class->initialize($self);
    }

    public function constructResult(mixed $returned, mixed $self): JsObject
    {
        return $this->engine->runtime->constructResult($returned, $self);
    }

    public function constructSpread(mixed $constructor, JsArray $arguments): JsObject
    {
        return $this->engine->construct($constructor, $arguments->items, ($this->calleeName)());
    }

    public function toBoolean(mixed $value): bool
    {
        if (is_object($value)) {
            $this->classes->learn($value);
        }

        return Conversions::truthy($value);
    }

    public function add(mixed $left, mixed $right): mixed
    {
        return is_string($left) && is_string($right) ? $left . $right : $this->operators->add($left, $right);
    }

    public function subtract(mixed $left, mixed $right): int|float|JsBigInt
    {
        return $this->operators->subtract($left, $right);
    }

    public function multiply(mixed $left, mixed $right): int|float|JsBigInt
    {
        return $this->operators->multiply($left, $right);
    }

    public function divide(mixed $left, mixed $right): int|float|JsBigInt
    {
        return $this->operators->divide($left, $right);
    }

    public function modulo(mixed $left, mixed $right): int|float|JsBigInt
    {
        return $this->operators->modulo($left, $right);
    }

    public function power(mixed $left, mixed $right): int|float|JsBigInt
    {
        return $this->operators->power($left, $right);
    }

    public function bitAnd(mixed $left, mixed $right): int|JsBigInt
    {
        return $this->operators->bitAnd($left, $right);
    }

    public function bitOr(mixed $left, mixed $right): int|JsBigInt
    {
        return $this->operators->bitOr($left, $right);
    }

    public function bitXor(mixed $left, mixed $right): int|JsBigInt
    {
        return $this->operators->bitXor($left, $right);
    }

    public function bitNot(mixed $value): int|JsBigInt
    {
        return $this->operators->bitNot($value);
    }

    public function shiftLeft(mixed $left, mixed $right): int|JsBigInt
    {
        return $this->operators->shiftLeft($left, $right);
    }

    public function shiftRight(mixed $left, mixed $right): int|JsBigInt
    {
        return $this->operators->shiftRight($left, $right);
    }

    public function shiftRightUnsigned(mixed $left, mixed $right): int|JsBigInt
    {
        return $this->operators->shiftRightUnsigned($left, $right);
    }

    public function negate(mixed $value): int|float|JsBigInt
    {
        return $this->operators->negate($value);
    }

    public function increment(mixed $value): int|float|JsBigInt
    {
        return $this->operators->increment($value);
    }

    public function decrement(mixed $value): int|float|JsBigInt
    {
        return $this->operators->decrement($value);
    }

    public function toNumeric(mixed $value): int|float|JsBigInt
    {
        return $this->engine->conversions->toNumeric($value);
    }

    public function strictEquals(mixed $left, mixed $right): bool
    {
        return $this->operators->strictEquals($left, $right);
    }

    public function looseEquals(mixed $left, mixed $right): bool
    {
        foreach ([$left, $right] as $value) {
            if (is_object($value)) {
                $this->classes->learn($value);
            }
        }

        return $this->operators->looseEquals($left, $right);
    }

    public function less(mixed $left, mixed $right): bool
    {
        return $this->operators->less($left, $right);
    }

    public function lessOrEqual(mixed $left, mixed $right): bool
    {
        return $this->operators->lessOrEqual($left, $right);
    }

    public function greater(mixed $left, mixed $right): bool
    {
        return $this->operators->less($right, $left);
    }

    public function greaterOrEqual(mixed $left, mixed $right): bool
    {
        return $this->operators->lessOrEqual($right, $left);
    }

    public function instanceOf(mixed $value, mixed $constructor): bool
    {
        return $this->operators->instanceOf($value, $constructor);
    }

    public function in(mixed $object, mixed $key): bool
    {
        return $this->operators->in($key, $object);
    }

    public function typeOf(mixed $value): string
    {
        return $this->operators->typeOf($value);
    }

    public function newLiteral(OperandList $keys, mixed ...$values): JsObject
    {
        $fields = [];
        foreach ($keys->values as $index => $key) {
            $fields[$key] = $values[$index];
        }

        return $this->engine->newObject($fields);
    }

    public function instantiateTemplate(CodeObject $code, int $index): JsObject
    {
        $code->ensureBytecode();

        return $code->literals[$index]->instantiate($this->engine);
    }

    public function templateObject(CodeObject $code, int $index): JsArray
    {
        $code->ensureBytecode();

        return $this->runtime->templateObject($code, $index);
    }

    public function arrayPush(JsArray $array, mixed $value): void
    {
        $array->items[] = $value;
    }

    public function appendHole(JsArray $array): void
    {
        $array->appendHoles(1);
    }

    public function arraySpread(JsArray $array, mixed $iterable): void
    {
        $this->runtime->spreadInto($array, $iterable);
    }

    public function defineField(JsObject $object, mixed $key, mixed $value): void
    {
        $this->runtime->defineField($object, $key, $value);
    }

    public function defineMethod(JsObject $object, mixed $key, mixed $value): void
    {
        $this->runtime->defineMethod($object, $key, $value);
    }

    public function defineGetter(JsObject $object, mixed $key, JsFunction $getter, bool $isEnumerable): void
    {
        $this->runtime->defineGetter($object, $key, $getter, $isEnumerable);
    }

    public function defineSetter(JsObject $object, mixed $key, JsFunction $setter, bool $isEnumerable): void
    {
        $this->runtime->defineSetter($object, $key, $setter, $isEnumerable);
    }

    public function copyProperties(JsObject $target, mixed $source, mixed ...$excludedKeys): void
    {
        $this->runtime->copyProperties($target, $source, $excludedKeys);
    }

    public function newRegExp(string $pattern, string $flags): JsObject
    {
        return $this->runtime->newRegExp($pattern, $flags);
    }

    public function newFunction(CodeObject $code, ?Scope $scope, ?JsObject $home): ScriptFunction
    {
        return $this->runtime->newFunction($code, $scope, $home);
    }

    public function newClass(CodeObject $parent, int $index, ?Scope $scope, bool $hasSuperclass, mixed $superclass, OperandList $fields): ScriptFunction
    {
        $parent->ensureBytecode();

        return $this->runtime->newClass($parent, $index, $scope, $hasSuperclass, $superclass, $fields->values);
    }

    public function concat(mixed ...$parts): string
    {
        return $this->runtime->concat($parts);
    }

    public function getSuper(JsObject $home, mixed $key, mixed $self): mixed
    {
        return $this->runtime->getSuper($home, $key, $self);
    }

    public function requireObject(mixed $value): void
    {
        $this->runtime->requireObject($value);
    }

    public function toObject(mixed $value): JsObject
    {
        return $this->engine->conversions->toObject($value);
    }

    public function hasBinding(JsObject $object, string $name): bool
    {
        return $this->runtime->hasBinding($object, $name);
    }

    public function newBigInt(string $digits): JsBigInt
    {
        return JsBigInt::parse($digits);
    }

    public function getIterator(mixed $iterable): IteratorRecord
    {
        return $this->engine->iteration->open($iterable);
    }

    public function getKeysIterator(mixed $object): IteratorRecord
    {
        return $this->engine->iteration->keys($object);
    }

    public function iteratorNext(IteratorRecord $iterator): mixed
    {
        return $iterator->advance() ? $iterator->value : Hole::Uninitialized;
    }

    public function iteratorClose(IteratorRecord $iterator): void
    {
        $iterator->close();
    }

    public function throwValue(mixed $value): never
    {
        throw $value instanceof GeneratorReturn ? $value : new JsThrow($value);
    }

    public function throwConstAssign(): never
    {
        $this->runtime->throwConstAssign();
    }
}
