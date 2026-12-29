<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Engine;
use Phpromium\Js\Jit\Codegen\CodeSpace;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final readonly class CodeSerializer
{
    private const VALUE = 0;
    private const GLOBAL_OBJECT = 1;
    private const CODE = 2;
    private const CHILD_CODE = 3;
    private const CHILD_FUNCTION = 4;
    private const SCOPE = 5;
    private const OBJECT = 6;
    private const ARRAY = 7;
    private const ARGUMENTS = 8;

    public function __construct(private Engine $engine, private CodeSpace $codeSpace, private RuntimeMethods $methods) {}

    /** @return ?string null if the code refers to something that another run cannot rebuild */
    public function serialize(UnlinkedCode $code, CodeObject $owner): ?string
    {
        $constants = array_map(fn(mixed $value) => $this->describe($value, $owner), $code->constants);
        $literals = array_map(fn(mixed $value) => $this->describe($value, $owner), $code->literals);

        return in_array(null, $constants, true) || in_array(null, $literals, true)
            ? null
            : serialize([$code->instructions, $code->constantOffsets, $code->methodOffsets, $constants, $literals, $code->translations, $code->entryRegisters, $code->scopeRegister]);
    }

    public function deserialize(string $data, ScriptFunction $function): NativeCode
    {
        [$instructions, $constantOffsets, $methodOffsets, $constants, $literals, $translations, $entryRegisters, $scopeRegister]
            = unserialize($data, ['allowed_classes' => [Hole::class, JsNull::class, OperandList::class]]);
        $restore = fn(array $description) => $this->restore($description, $function->code);

        return $this->link(new UnlinkedCode(
            $instructions,
            $constantOffsets,
            $methodOffsets,
            array_map($restore, $constants),
            array_map($restore, $literals),
            $translations,
            $entryRegisters,
            $scopeRegister,
        ), $function);
    }

    private function link(UnlinkedCode $code, ScriptFunction $function): NativeCode
    {
        $instructions = $code->instructions;
        foreach ($code->constantOffsets as $offset => $index) {
            $instructions = substr_replace($instructions, pack('q', TaggedValue::encode($code->constants[$index])), $offset, 8);
        }
        foreach ($code->methodOffsets as $offset => $method) {
            $instructions = substr_replace($instructions, pack('q', $this->methods->addressOf($method)), $offset, 8);
        }

        return $code->installedAt($this->codeSpace->install($instructions), $function);
    }

    /** @return ?array{int,mixed} */
    private function describe(mixed $value, CodeObject $owner): ?array
    {
        return match (true) {
            self::isPlain($value), $value instanceof OperandList => [self::VALUE, $value],
            $value === $this->engine->realm->global => [self::GLOBAL_OBJECT, null],
            $value === $owner => [self::CODE, null],
            $value instanceof CodeObject => self::describeChild(self::CHILD_CODE, $value, $owner),
            $value instanceof ScriptFunction => $value->scope === null ? self::describeChild(self::CHILD_FUNCTION, $value->code, $owner) : null,
            $value instanceof Scope => $value->parent === null ? self::describeValues(self::SCOPE, $value->slots) : null,
            $value instanceof JsArray => self::describeValues($value->prototype === $this->engine->realm->argumentsPrototype ? self::ARGUMENTS : self::ARRAY, $value->items),
            $value::class === JsObject::class => self::describeValues(self::OBJECT, $value->properties),
            default => null,
        };
    }

    /** @return ?array{int,int} */
    private static function describeChild(int $kind, CodeObject $code, CodeObject $owner): ?array
    {
        $index = array_search($code, $owner->children, true);

        return $index === false ? null : [$kind, $index];
    }

    /**
     * @param array<string|int,mixed> $values
     * @return ?array{int,array<string|int,mixed>}
     */
    private static function describeValues(int $kind, array $values): ?array
    {
        return array_all($values, self::isPlain(...)) ? [$kind, $values] : null;
    }

    private static function isPlain(mixed $value): bool
    {
        return $value === null || is_scalar($value) || $value instanceof JsNull || $value instanceof Hole;
    }

    /** @param array{int,mixed} $description */
    private function restore(array $description, CodeObject $owner): mixed
    {
        [$kind, $value] = $description;
        if (is_string($value)) {
            PropertyKeys::ensureHash($value);
        }

        return match ($kind) {
            self::VALUE => $value,
            self::GLOBAL_OBJECT => $this->engine->realm->global,
            self::CODE => $owner,
            self::CHILD_CODE => $owner->children[$value],
            self::CHILD_FUNCTION => $this->engine->runtime->newFunction($owner->children[$value], null, null),
            self::SCOPE => new Scope(null, count($value)),
            self::OBJECT => $this->engine->newObject($value),
            self::ARRAY => $this->engine->newArray($value),
            self::ARGUMENTS => $this->engine->runtime->argumentsObject($value),
        };
    }
}
