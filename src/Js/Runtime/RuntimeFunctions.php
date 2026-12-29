<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Fiber;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Engine;

final class RuntimeFunctions
{
    private readonly JsObject $global;

    public function __construct(private readonly Engine $engine)
    {
        $this->global = $engine->realm->global;
    }

    public function loadGlobal(string $name): mixed
    {
        if (!$this->global->has($name)) {
            $this->engine->throwError('ReferenceError', "$name is not defined");
        }

        return $this->global->get($name);
    }

    public function storeGlobal(string $name, mixed $value, bool $mustExist): void
    {
        if ($mustExist && !$this->global->has($name)) {
            $this->engine->throwError('ReferenceError', "$name is not defined");
        }
        $this->global->set($name, $value);
    }

    public function declareGlobal(string $name): void
    {
        for ($object = $this->global; $object !== null; $object = $object->prototype) {
            if ($object->hasOwn($name)) {
                return;
            }
        }
        $this->global->set($name, null);
    }

    public function typeofGlobal(string $name): string
    {
        return $this->engine->operators->typeOf($this->global->get($name));
    }

    public function hasBinding(JsObject $object, string $name): bool
    {
        if (!$object->has($name)) {
            return false;
        }
        $hidden = $object->get(JsSymbol::UNSCOPABLES);

        return !$hidden instanceof JsObject || !Conversions::truthy($hidden->get($name));
    }

    public function throwUninitialized(string $name): never
    {
        $this->engine->throwError('ReferenceError', "Cannot access '$name' before initialization");
    }

    public function throwConstAssign(): never
    {
        $this->engine->throwError('TypeError', 'Assignment to constant variable.');
    }

    public function loadThis(ScriptFunction $callee, mixed $self): mixed
    {
        $isMissing = $self === null || $self === JsNull::Null;

        return $isMissing && !$callee->code->literal->isStrict && !$callee->code->literal->isClassConstructor() ? $this->global : $self;
    }

    /** @param list<mixed> $arguments */
    public function argumentsObject(array $arguments): JsArray
    {
        return new JsArray($this->engine->realm->argumentsPrototype, $arguments, 'Arguments');
    }

    public function requireObject(mixed $value): void
    {
        if ($value === null || $value === JsNull::Null) {
            $this->engine->throwError('TypeError', 'Cannot destructure ' . Inspector::summary($value));
        }
    }

    public function getSuper(JsObject $home, mixed $key, mixed $self): mixed
    {
        return $home->getPrototype()?->get($this->engine->conversions->toPropertyKey($key), $self);
    }

    public function defineField(JsObject $object, mixed $key, mixed $value): void
    {
        $name = is_string($key) ? $key : $this->engine->conversions->toPropertyKey($key);
        $object->define($name, $value, is_string($name) && str_starts_with($name, "\0#") ? JsObject::HIDDEN : 0);
    }

    public function defineMethod(JsObject $object, mixed $key, mixed $value): void
    {
        $object->define($this->engine->conversions->toPropertyKey($key), $value, JsObject::HIDDEN);
    }

    public function defineGetter(JsObject $object, mixed $key, JsFunction $getter, bool $isEnumerable): void
    {
        $object->defineAccessor($this->engine->conversions->toPropertyKey($key), $getter, null, $isEnumerable ? 0 : JsObject::HIDDEN);
    }

    public function defineSetter(JsObject $object, mixed $key, JsFunction $setter, bool $isEnumerable): void
    {
        $object->defineAccessor($this->engine->conversions->toPropertyKey($key), null, $setter, $isEnumerable ? 0 : JsObject::HIDDEN);
    }

    /** @param list<mixed> $excludedKeys */
    public function copyProperties(JsObject $target, mixed $source, array $excludedKeys): void
    {
        if (is_string($source)) {
            $source = $this->engine->newArray(Strings::characters($source));
        }
        if (!$source instanceof JsObject) {
            return;
        }
        $excluded = $excludedKeys === [] ? [] : array_flip(array_map($this->engine->conversions->toPropertyKey(...), $excludedKeys));
        if ($source::class === JsObject::class && $source->flags === [] && $source->accessors === [] && $target->flags === [] && $target->accessors === []) {
            $copied = $excluded === [] ? $source->properties : array_diff_key($source->properties, $excluded);
            $target->properties = $target->properties === [] ? $copied : array_replace($target->properties, $copied);
            return;
        }
        foreach ($source->copyableKeys() as $key) {
            if (!isset($excluded[$key])) {
                $target->define($key, $source->get($key));
            }
        }
    }

    public function spreadInto(JsArray $array, mixed $iterable): void
    {
        array_push($array->items, ...$this->engine->iteration->toList($iterable));
    }

    public function newRegExp(string $pattern, string $flags): JsRegExp
    {
        $sorted = str_split($flags);
        sort($sorted);
        if (preg_match('/^(?:([dgimsuvy])(?!.*\1))*$/D', $flags) !== 1) {
            $this->engine->throwError('SyntaxError', "Invalid flags supplied to RegExp constructor '$flags'");
        }
        $regexp = new JsRegExp($this->engine->realm->regExpPrototype, $pattern, implode('', $sorted));
        if (!$regexp->isValid()) {
            $this->engine->throwError('SyntaxError', "Invalid regular expression: /$pattern/");
        }

        return $regexp;
    }

    public function templateObject(CodeObject $code, int $index): JsArray
    {
        return $code->templateObjects[$index] ??= $this->createTemplate(...$code->templates[$index]);
    }

    /**
     * @param list<?string> $cooked
     * @param list<string> $raw
     */
    private function createTemplate(array $cooked, array $raw): JsArray
    {
        $strings = $this->engine->newArray($cooked);
        $rawStrings = $this->engine->newArray($raw);
        $rawStrings->freeze();
        $strings->define('raw', $rawStrings, JsObject::HIDDEN);
        $strings->freeze();

        return $strings;
    }

    /** @param list<mixed> $parts */
    public function concat(array $parts): string
    {
        $text = '';
        foreach ($parts as $part) {
            $text .= is_string($part) ? $part : $this->engine->conversions->toString($part);
        }

        return $text;
    }

    public function newFunction(CodeObject $code, ?Scope $scope, ?JsObject $home): ScriptFunction
    {
        return new ScriptFunction($this->engine, $code, $scope, $home);
    }

    /** @param list<int> $fields */
    public function newClass(CodeObject $parent, int $index, ?Scope $scope, bool $hasSuperclass, mixed $superclass, array $fields): ScriptFunction
    {
        [$prototypeParent, $constructorParent] = $this->classParents($hasSuperclass, $superclass);
        $prototype = $this->engine->newObject([], $prototypeParent);
        $prototype->prototype = $prototypeParent;
        $class = new ScriptFunction($this->engine, $parent->children[$index], $scope, $prototype);
        $class->prototype = $constructorParent;
        $class->define('prototype', $prototype, JsObject::HIDDEN | JsObject::READ_ONLY);
        $prototype->define('constructor', $class, JsObject::HIDDEN);
        foreach ($fields as $field) {
            $class->fieldInitializers[] = new ScriptFunction($this->engine, $parent->children[$field], $scope, $prototype);
        }

        return $class;
    }

    /** @return array{?JsObject,?JsObject} */
    private function classParents(bool $hasSuperclass, mixed $superclass): array
    {
        $realm = $this->engine->realm;
        if (!$hasSuperclass) {
            return [$realm->objectPrototype, $realm->functionPrototype];
        }
        if ($superclass === JsNull::Null) {
            return [null, $realm->functionPrototype];
        }
        if (!$superclass instanceof JsFunction || !$superclass->isConstructor()) {
            $this->engine->throwError('TypeError', 'Class extends value ' . Inspector::summary($superclass) . ' is not a constructor or null');
        }
        $prototype = $superclass->get('prototype');

        return [$prototype instanceof JsObject ? $prototype : null, $superclass];
    }

    /** @param list<mixed> $arguments */
    public function superCall(array $arguments, JsObject $home, mixed $newTarget): JsObject
    {
        return $this->superConstruct($home->properties['constructor'], $newTarget, $arguments);
    }

    /** @param list<mixed> $arguments */
    public function superConstruct(ScriptFunction $class, mixed $newTarget, array $arguments): JsObject
    {
        $parent = $class->prototype;
        if (!$parent instanceof JsFunction || !$newTarget instanceof JsObject) {
            $this->engine->throwError('TypeError', 'Super constructor is not a constructor');
        }
        $self = $parent->construct($arguments, $newTarget);

        return $class->initialize($self);
    }

    public function constructResult(mixed $returned, mixed $self): JsObject
    {
        if ($returned instanceof JsObject) {
            return $returned;
        }
        if ($returned !== null) {
            $this->engine->throwError('TypeError', 'Derived constructors may only return object or undefined');
        }
        if (!$self instanceof JsObject) {
            $this->engine->throwError('ReferenceError', "Must call super constructor in derived class before accessing 'this' or returning from derived constructor");
        }

        return $self;
    }

    public function yieldValue(mixed $value): mixed
    {
        return $this->receive(Fiber::suspend($value));
    }

    public function yieldDelegate(mixed $iterable): mixed
    {
        $record = $this->engine->iteration->open($iterable);
        [$mode, $value] = [JsGenerator::NEXT, null];
        while ($record->resume($mode, $value)) {
            [$mode, $value] = Fiber::suspend($record->value);
        }

        return $mode === JsGenerator::RETURN ? throw new GeneratorReturn($record->returnValue) : $record->returnValue;
    }

    public function asyncYield(mixed $value): mixed
    {
        [$mode, $received] = Fiber::suspend(new AsyncYield($value));

        return $this->receive([$mode, $mode === JsGenerator::RETURN ? $this->await($received) : $received]);
    }

    public function asyncYieldDelegate(mixed $iterable): mixed
    {
        $record = $this->engine->iteration->openAsync($iterable);
        [$mode, $value] = [JsGenerator::NEXT, null];
        while (true) {
            $result = $this->await($record->resume($mode, $value));
            if ($this->engine->iteration->isDone($result)) {
                $value = $result->get('value');
                return $mode === JsGenerator::RETURN ? throw new GeneratorReturn($value) : $value;
            }
            [$mode, $value] = Fiber::suspend(new AsyncYield($result->get('value')));
        }
    }

    public function await(mixed $value): mixed
    {
        return $this->receive(Fiber::suspend($value));
    }

    /** @param array{string,mixed} $message */
    private function receive(array $message): mixed
    {
        [$mode, $value] = $message;

        return match ($mode) {
            JsGenerator::THROW => throw new JsThrow($value),
            JsGenerator::RETURN => throw new GeneratorReturn($value),
            default => $value,
        };
    }
}
