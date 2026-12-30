<?php

declare(strict_types=1);

namespace Phpromium\Js;

use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\GeneratorReturn;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsBigInt;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class Interpreter
{
    private const LOAD_CONST = 0;
    private const MOVE = 1;
    private const LOAD_GLOBAL = 2;
    private const STORE_GLOBAL = 3;
    private const TYPEOF_GLOBAL = 4;
    private const LOAD_SCOPED = 5;
    private const STORE_SCOPED = 6;
    private const CHECK_INITIALIZED = 7;
    private const LOAD_THIS = 8;
    private const LOAD_ARGUMENTS = 9;
    private const LOAD_REST = 10;
    private const LOAD_NEW_TARGET = 11;
    private const LOAD_HOME_OBJECT = 12;
    private const LOAD_CALLEE = 13;
    private const LOAD_EXCEPTION = 14;
    private const PUSH_SCOPE = 15;
    private const POP_SCOPE = 16;
    private const CLONE_SCOPE = 17;
    private const SAVE_SCOPE = 18;
    private const RESTORE_SCOPE = 19;
    private const ADD = 20;
    private const SUB = 21;
    private const MUL = 22;
    private const DIV = 23;
    private const MOD = 24;
    private const EXP = 25;
    private const BIT_AND = 26;
    private const BIT_OR = 27;
    private const BIT_XOR = 28;
    private const SHIFT_LEFT = 29;
    private const SHIFT_RIGHT = 30;
    private const SHIFT_RIGHT_UNSIGNED = 31;
    private const EQUAL = 32;
    private const NOT_EQUAL = 33;
    private const STRICT_EQUAL = 34;
    private const STRICT_NOT_EQUAL = 35;
    private const LESS = 36;
    private const LESS_EQUAL = 37;
    private const GREATER = 38;
    private const GREATER_EQUAL = 39;
    private const INSTANCE_OF = 40;
    private const IN = 41;
    private const INCREMENT = 42;
    private const DECREMENT = 43;
    private const NEGATE = 44;
    private const TO_NUMBER = 45;
    private const NOT = 46;
    private const BIT_NOT = 47;
    private const TYPEOF = 48;
    private const JUMP = 49;
    private const JUMP_IF_TRUE = 50;
    private const JUMP_IF_FALSE = 51;
    private const JUMP_IF_NULLISH = 52;
    private const JUMP_IF_DEFINED = 53;
    private const JUMP_LOOP = 54;
    private const GET_NAMED = 55;
    private const SET_NAMED = 56;
    private const GET_KEYED = 57;
    private const SET_KEYED = 58;
    private const DELETE_KEYED = 59;
    private const GET_SUPER = 60;
    private const REQUIRE_OBJECT = 61;
    private const CALL = 62;
    private const CALL_SPREAD = 63;
    private const CONSTRUCT = 64;
    private const CONSTRUCT_SPREAD = 65;
    private const SUPER_CALL = 66;
    private const CONSTRUCT_RESULT = 67;
    private const NEW_OBJECT = 68;
    private const NEW_ARRAY = 69;
    private const ARRAY_PUSH = 70;
    private const ARRAY_SPREAD = 71;
    private const DEFINE_FIELD = 72;
    private const DEFINE_METHOD = 73;
    private const DEFINE_GETTER = 74;
    private const DEFINE_SETTER = 75;
    private const COPY_PROPERTIES = 76;
    private const NEW_REGEXP = 77;
    private const NEW_FUNCTION = 78;
    private const NEW_CLASS = 79;
    private const TEMPLATE_OBJECT = 80;
    private const CONCAT = 81;
    private const GET_ITERATOR = 82;
    private const GET_KEYS_ITERATOR = 83;
    private const ITERATOR_NEXT = 84;
    private const ITERATOR_CLOSE = 85;
    private const RETURN = 86;
    private const THROW = 87;
    private const THROW_CONST_ASSIGN = 88;
    private const SET_HANDLER = 89;
    private const YIELD = 90;
    private const YIELD_DELEGATE = 91;
    private const AWAIT = 92;
    private const DECLARE_GLOBAL = 93;
    private const SUPER_CALL_SPREAD = 94;
    private const HAS_BINDING = 95;
    private const NEW_BIGINT = 96;
    private const TO_OBJECT = 97;
    private const ASYNC_YIELD = 98;
    private const ASYNC_YIELD_DELEGATE = 99;
    private const GET_ASYNC_ITERATOR = 100;
    private const ASYNC_ITERATOR_NEXT = 101;
    private const UNPACK_ITERATOR_RESULT = 102;
    private const ASYNC_ITERATOR_CLOSE = 103;
    private const RETHROW_RETURN = 104;
    private const NEW_LITERAL = 105;
    private const APPEND_HOLE = 106;
    private const INSTANTIATE_TEMPLATE = 107;

    public function __construct(private readonly Engine $engine) {}

    public function run(Frame $frame): mixed
    {
        $engine = $this->engine;
        $runtime = $engine->runtime;
        $operators = $engine->operators;
        $conversions = $engine->conversions;
        $properties = $engine->properties;
        $global = $engine->realm->global;

        $callee = $frame->callee;
        $code = $callee->code;
        if ($code->instructions === null) {
            $code->ensureBytecode();
        }
        $instructions = $code->instructions;
        $registers = $frame->registers;
        $scope = $frame->scope;
        $pc = $frame->pc;
        $handler = $frame->handler;
        $canOptimize = $frame->canOptimize;
        $self = $frame->self;
        $arguments = $frame->arguments;
        $newTarget = $frame->newTarget;
        $budget = Engine::LOOP_BUDGET;
        $exception = $frame->exception;

        $depth = ++$engine->depth;
        if ($depth > Engine::MAX_DEPTH || --$engine->callBudget < 0) {
            $engine->guardStack();
        }

        while (true) {
            try {
                while (true) {
                    $instruction = $instructions[$pc];
                    switch ($instruction[0]) {
                        case self::LOAD_CONST:
                            $registers[$instruction[1]] = $instruction[2];
                            break;
                        case self::MOVE:
                            $registers[$instruction[1]] = $registers[$instruction[2]];
                            break;
                        case self::LOAD_GLOBAL:
                            $b = $instruction[2];
                            $registers[$instruction[1]] = $global->properties[$b] ?? $runtime->loadGlobal($b);
                            break;
                        case self::STORE_GLOBAL:
                            $runtime->storeGlobal($instruction[1], $registers[$instruction[2]], $instruction[3]);
                            break;
                        case self::DECLARE_GLOBAL:
                            $runtime->declareGlobal($instruction[1]);
                            break;
                        case self::TYPEOF_GLOBAL:
                            $registers[$instruction[1]] = $runtime->typeofGlobal($instruction[2]);
                            break;
                        case self::LOAD_SCOPED:
                            $b = $instruction[2];
                            for ($target = $scope; $b > 0; $b--) {
                                $target = $target->parent;
                            }
                            $registers[$instruction[1]] = $target->slots[$instruction[3]];
                            break;
                        case self::STORE_SCOPED:
                            $a = $instruction[1];
                            for ($target = $scope; $a > 0; $a--) {
                                $target = $target->parent;
                            }
                            $target->slots[$instruction[2]] = $registers[$instruction[3]];
                            break;
                        case self::CHECK_INITIALIZED:
                            if ($registers[$instruction[1]] === Hole::Uninitialized) {
                                $runtime->throwUninitialized($instruction[2]);
                            }
                            break;
                        case self::LOAD_THIS:
                            $registers[$instruction[1]] = $runtime->loadThis($callee, $self);
                            break;
                        case self::LOAD_ARGUMENTS:
                            $registers[$instruction[1]] = $runtime->argumentsObject($arguments);
                            break;
                        case self::LOAD_REST:
                            $registers[$instruction[1]] = $engine->newArray(array_slice($arguments, $instruction[2]));
                            break;
                        case self::LOAD_NEW_TARGET:
                            $registers[$instruction[1]] = $newTarget;
                            break;
                        case self::LOAD_HOME_OBJECT:
                            $registers[$instruction[1]] = $callee->homeObject;
                            break;
                        case self::LOAD_CALLEE:
                            $registers[$instruction[1]] = $callee;
                            break;
                        case self::LOAD_EXCEPTION:
                            $registers[$instruction[1]] = $exception;
                            break;

                        case self::PUSH_SCOPE:
                            $scope = new Scope($scope, $instruction[1]);
                            break;
                        case self::POP_SCOPE:
                            $a = $instruction[1];
                            for (; $a > 0; $a--) {
                                $scope = $scope->parent;
                            }
                            break;
                        case self::CLONE_SCOPE:
                            $scope = $scope->copy();
                            break;
                        case self::SAVE_SCOPE:
                            $registers[$instruction[1]] = $scope;
                            break;
                        case self::RESTORE_SCOPE:
                            $scope = $registers[$instruction[1]];
                            break;

                        case self::ADD:
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $value = $left + $right;
                                $registers[$instruction[1]] = is_int($value) && $value <= Conversions::MAX_SAFE_INTEGER && $value >= -Conversions::MAX_SAFE_INTEGER ? $value : (float) $value;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$instruction[1]] = $operators->add($left, $right);
                            break;
                        case self::SUB:
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $value = $left - $right;
                                $registers[$instruction[1]] = is_int($value) && $value <= Conversions::MAX_SAFE_INTEGER && $value >= -Conversions::MAX_SAFE_INTEGER ? $value : (float) $value;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$instruction[1]] = $operators->subtract($left, $right);
                            break;
                        case self::MUL:
                            $b = $instruction[2];
                            $c = $instruction[3];
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$instruction[1]] = $operators->multiply($registers[$b], $registers[$c]);
                            break;
                        case self::DIV:
                            $b = $instruction[2];
                            $c = $instruction[3];
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$instruction[1]] = $operators->divide($registers[$b], $registers[$c]);
                            break;
                        case self::MOD:
                            $b = $instruction[2];
                            $c = $instruction[3];
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$instruction[1]] = $operators->modulo($registers[$b], $registers[$c]);
                            break;
                        case self::EXP:
                            $registers[$instruction[1]] = $operators->power($registers[$instruction[2]], $registers[$instruction[3]]);
                            break;
                        case self::BIT_AND:
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$instruction[1]] = ((($left & $right) & 0xFFFFFFFF) ^ 0x80000000) - 0x80000000;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$instruction[1]] = $operators->bitAnd($left, $right);
                            break;
                        case self::BIT_OR:
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$instruction[1]] = ((($left | $right) & 0xFFFFFFFF) ^ 0x80000000) - 0x80000000;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$instruction[1]] = $operators->bitOr($left, $right);
                            break;
                        case self::BIT_XOR:
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$instruction[1]] = ((($left ^ $right) & 0xFFFFFFFF) ^ 0x80000000) - 0x80000000;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$instruction[1]] = $operators->bitXor($left, $right);
                            break;
                        case self::SHIFT_LEFT:
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$instruction[1]] = ((($left << ($right & 31)) & 0xFFFFFFFF) ^ 0x80000000) - 0x80000000;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$instruction[1]] = $operators->shiftLeft($left, $right);
                            break;
                        case self::SHIFT_RIGHT:
                            $b = $instruction[2];
                            $c = $instruction[3];
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$instruction[1]] = $operators->shiftRight($registers[$b], $registers[$c]);
                            break;
                        case self::SHIFT_RIGHT_UNSIGNED:
                            $b = $instruction[2];
                            $c = $instruction[3];
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$instruction[1]] = $operators->shiftRightUnsigned($registers[$b], $registers[$c]);
                            break;

                        case self::EQUAL:
                            $b = $instruction[2];
                            $c = $instruction[3];
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$instruction[1]] = $operators->looseEquals($registers[$b], $registers[$c]);
                            break;
                        case self::NOT_EQUAL:
                            $b = $instruction[2];
                            $c = $instruction[3];
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$instruction[1]] = !$operators->looseEquals($registers[$b], $registers[$c]);
                            break;
                        case self::STRICT_EQUAL:
                            $a = $instruction[1];
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_string($right)) {
                                $code->feedback[$pc] |= is_string($left) ? Feedback::STRING : Feedback::ANY;
                                $registers[$a] = $left === $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $left === $right || $operators->strictEquals($left, $right);
                            break;
                        case self::STRICT_NOT_EQUAL:
                            $a = $instruction[1];
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_string($right)) {
                                $code->feedback[$pc] |= is_string($left) ? Feedback::STRING : Feedback::ANY;
                                $registers[$a] = $left !== $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $left !== $right && !$operators->strictEquals($left, $right);
                            break;
                        case self::LESS:
                            $a = $instruction[1];
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$a] = $left < $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $operators->less($left, $right);
                            break;
                        case self::LESS_EQUAL:
                            $a = $instruction[1];
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$a] = $left <= $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $operators->lessOrEqual($left, $right);
                            break;
                        case self::GREATER:
                            $a = $instruction[1];
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$a] = $left > $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $operators->less($right, $left);
                            break;
                        case self::GREATER_EQUAL:
                            $a = $instruction[1];
                            $left = $registers[$instruction[2]];
                            $right = $registers[$instruction[3]];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$a] = $left >= $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $operators->lessOrEqual($right, $left);
                            break;
                        case self::INSTANCE_OF:
                            $registers[$instruction[1]] = $operators->instanceOf($registers[$instruction[2]], $registers[$instruction[3]]);
                            break;
                        case self::IN:
                            $registers[$instruction[1]] = $operators->in($registers[$instruction[2]], $registers[$instruction[3]]);
                            break;

                        case self::INCREMENT:
                            $value = $registers[$instruction[2]];
                            $code->feedback[$pc] |= is_int($value) ? Feedback::INTEGER : Feedback::of($value);
                            $registers[$instruction[1]] = is_int($value) && $value < Conversions::MAX_SAFE_INTEGER ? $value + 1 : $operators->increment($value);
                            break;
                        case self::DECREMENT:
                            $value = $registers[$instruction[2]];
                            $code->feedback[$pc] |= is_int($value) ? Feedback::INTEGER : Feedback::of($value);
                            $registers[$instruction[1]] = is_int($value) && $value > -Conversions::MAX_SAFE_INTEGER ? $value - 1 : $operators->decrement($value);
                            break;
                        case self::NEGATE:
                            $b = $instruction[2];
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$instruction[1]] = $operators->negate($registers[$b]);
                            break;
                        case self::TO_NUMBER:
                            $registers[$instruction[1]] = $conversions->toNumeric($registers[$instruction[2]]);
                            break;
                        case self::NOT:
                            $value = $registers[$instruction[2]];
                            $registers[$instruction[1]] = is_bool($value) ? !$value : ($value === null || !Conversions::truthy($value));
                            break;
                        case self::BIT_NOT:
                            $b = $instruction[2];
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$instruction[1]] = $operators->bitNot($registers[$b]);
                            break;
                        case self::TYPEOF:
                            $registers[$instruction[1]] = $operators->typeOf($registers[$instruction[2]]);
                            break;

                        case self::JUMP:
                            $pc = $instruction[1];
                            continue 2;
                        case self::JUMP_IF_TRUE:
                            $value = $registers[$instruction[1]];
                            if ($value === true || ($value !== false && $value !== null && Conversions::truthy($value))) {
                                $pc = $instruction[2];
                                continue 2;
                            }
                            break;
                        case self::JUMP_IF_FALSE:
                            $value = $registers[$instruction[1]];
                            if ($value !== true && ($value === false || $value === null || !Conversions::truthy($value))) {
                                $pc = $instruction[2];
                                continue 2;
                            }
                            break;
                        case self::JUMP_IF_NULLISH:
                            $a = $instruction[1];
                            if ($registers[$a] === null || $registers[$a] === JsNull::Null) {
                                $pc = $instruction[2];
                                continue 2;
                            }
                            break;
                        case self::JUMP_IF_DEFINED:
                            if ($registers[$instruction[1]] !== null) {
                                $pc = $instruction[2];
                                continue 2;
                            }
                            break;
                        case self::JUMP_LOOP:
                            $pc = $instruction[1];
                            if (--$budget < 0) {
                                $budget = $engine->checkInterrupts();
                            }
                            $optimized = $canOptimize ? $engine->tiers->onLoop($code) : null;
                            if ($optimized !== null) {
                                $snapshot = new Frame($callee, $self, $arguments, $newTarget, $registers, $scope, $pc, $handler);
                                $handler = Frame::NO_HANDLER;
                                $engine->depth = $depth - 1;
                                if ($frame->isResumedByTier && $frame->callers === []) {
                                    $frame->continuation = $snapshot;
                                    return null;
                                }
                                $value = $optimized($engine, $callee, $self, $arguments, $newTarget, $snapshot);
                                $depth--;
                                if ($frame->callers === []) {
                                    return $value;
                                }
                                [$callee, $code, $instructions, $registers, $scope, $pc, $handler, $canOptimize, $self, $arguments, $newTarget] = array_pop($frame->callers);
                                $registers[$instructions[$pc][1]] = $value;
                                break;
                            }
                            continue 2;

                        case self::GET_NAMED:
                            $c = $instruction[3];
                            $object = $registers[$instruction[2]];
                            $registers[$instruction[1]] = $object instanceof JsObject ? $object->properties[$c] ?? $object->get($c) : $properties->getNamed($object, $c);
                            break;
                        case self::SET_NAMED:
                            $object = $registers[$instruction[1]];
                            $key = $instruction[2];
                            if ($object instanceof JsObject && isset($object->properties[$key]) && !isset($object->flags[$key])) {
                                $object->properties[$key] = $registers[$instruction[3]];
                            } else {
                                $properties->setNamed($object, $key, $registers[$instruction[3]], $instruction[4]);
                            }
                            break;
                        case self::GET_KEYED:
                            $object = $registers[$instruction[2]];
                            $key = $registers[$instruction[3]];
                            $registers[$instruction[1]] = match (true) {
                                is_int($key) && $object instanceof JsArray && isset($object->items[$key]) => $object->items[$key],
                                is_string($key) && $object instanceof JsObject && isset($object->properties[$key]) => $object->properties[$key],
                                default => $properties->getKeyed($object, $key),
                            };
                            break;
                        case self::SET_KEYED:
                            $object = $registers[$instruction[1]];
                            $key = $registers[$instruction[2]];
                            if (is_int($key) && $object instanceof JsArray && isset($object->items[$key]) && !$object->frozen) {
                                $object->items[$key] = $registers[$instruction[3]];
                            } elseif (is_string($key) && $object instanceof JsObject && isset($object->properties[$key]) && !isset($object->flags[$key])) {
                                $object->properties[$key] = $registers[$instruction[3]];
                            } else {
                                $properties->setKeyed($object, $key, $registers[$instruction[3]], $instruction[4]);
                            }
                            break;
                        case self::DELETE_KEYED:
                            $registers[$instruction[1]] = $properties->delete($registers[$instruction[2]], $registers[$instruction[3]]);
                            break;
                        case self::GET_SUPER:
                            $registers[$instruction[1]] = $runtime->getSuper($registers[$instruction[2]], $registers[$instruction[3]], $registers[$instruction[4]]);
                            break;
                        case self::REQUIRE_OBJECT:
                            $runtime->requireObject($registers[$instruction[1]]);
                            break;

                        case self::CALL:
                            $c = $instruction[3];
                            $values = [];
                            foreach ($instruction[4] as $register) {
                                $values[] = $registers[$register];
                            }
                            $function = $registers[$instruction[2]];
                            if ($function instanceof ScriptFunction && ($called = $function->code)->isPlain && !$called->isWarm()) {
                                $frame->callers[] = [$callee, $code, $instructions, $registers, $scope, $pc, $handler, $canOptimize, $self, $arguments, $newTarget];
                                $handler = Frame::NO_HANDLER;
                                $engine->depth = ++$depth;
                                $self = $registers[$c];
                                $callee = $function;
                                $code = $called;
                                if ($code->instructions === null) {
                                    $engine->prepare($code);
                                }
                                $instructions = $code->instructions;
                                $registers = $code->initialRegisters;
                                for ($index = min($code->literal->parameterCount, count($values)) - 1; $index >= 0; $index--) {
                                    $registers[$index] = $values[$index];
                                }
                                $arguments = $values;
                                $newTarget = null;
                                $scope = $function->scope;
                                $canOptimize = true;
                                $pc = 0;
                                if ($depth > Engine::MAX_DEPTH || --$engine->callBudget < 0) {
                                    $engine->guardStack();
                                }
                                continue 2;
                            }
                            $registers[$instruction[1]] = $function instanceof JsFunction
                                ? $function->call($registers[$instruction[3]], $values)
                                : $engine->call($function, $registers[$instruction[3]], $values, $code->calleeNames[$pc]);
                            break;
                        case self::CALL_SPREAD:
                            $registers[$instruction[1]] = $engine->call($registers[$instruction[2]], $registers[$instruction[3]], $registers[$instruction[4]]->items, $code->calleeNames[$pc]);
                            break;
                        case self::CONSTRUCT:
                            $values = [];
                            foreach ($instruction[3] as $register) {
                                $values[] = $registers[$register];
                            }
                            $registers[$instruction[1]] = $engine->construct($registers[$instruction[2]], $values, $code->calleeNames[$pc]);
                            break;
                        case self::CONSTRUCT_SPREAD:
                            $registers[$instruction[1]] = $engine->construct($registers[$instruction[2]], $registers[$instruction[3]]->items, $code->calleeNames[$pc]);
                            break;
                        case self::SUPER_CALL:
                            $values = [];
                            foreach ($instruction[2] as $register) {
                                $values[] = $registers[$register];
                            }
                            $registers[$instruction[1]] = $runtime->superCall($values, $registers[$instruction[3]], $registers[$instruction[4]]);
                            break;
                        case self::SUPER_CALL_SPREAD:
                            $registers[$instruction[1]] = $runtime->superCall($registers[$instruction[2]]->items, $registers[$instruction[3]], $registers[$instruction[4]]);
                            break;
                        case self::CONSTRUCT_RESULT:
                            $registers[$instruction[1]] = $runtime->constructResult($registers[$instruction[2]], $registers[$instruction[3]]);
                            break;

                        case self::NEW_OBJECT:
                            $registers[$instruction[1]] = $engine->newObject();
                            break;
                        case self::INSTANTIATE_TEMPLATE:
                            $registers[$instruction[1]] = $code->literals[$instruction[2]]->instantiate($engine);
                            break;
                        case self::NEW_LITERAL:
                            $fields = [];
                            foreach ($instruction[2] as $index => $key) {
                                $fields[$key] = $registers[$instruction[3][$index]];
                            }
                            $registers[$instruction[1]] = $engine->newObject($fields);
                            break;
                        case self::NEW_ARRAY:
                            $items = [];
                            foreach ($instruction[2] as $register) {
                                $items[] = $registers[$register];
                            }
                            $registers[$instruction[1]] = $engine->newArray($items);
                            break;
                        case self::ARRAY_PUSH:
                            $registers[$instruction[1]]->items[] = $registers[$instruction[2]];
                            break;
                        case self::APPEND_HOLE:
                            $registers[$instruction[1]]->appendHoles(1);
                            break;
                        case self::ARRAY_SPREAD:
                            $runtime->spreadInto($registers[$instruction[1]], $registers[$instruction[2]]);
                            break;
                        case self::DEFINE_FIELD:
                            $runtime->defineField($registers[$instruction[1]], $registers[$instruction[2]], $registers[$instruction[3]]);
                            break;
                        case self::DEFINE_METHOD:
                            $runtime->defineMethod($registers[$instruction[1]], $registers[$instruction[2]], $registers[$instruction[3]]);
                            break;
                        case self::DEFINE_GETTER:
                            $runtime->defineGetter($registers[$instruction[1]], $registers[$instruction[2]], $registers[$instruction[3]], $instruction[4]);
                            break;
                        case self::DEFINE_SETTER:
                            $runtime->defineSetter($registers[$instruction[1]], $registers[$instruction[2]], $registers[$instruction[3]], $instruction[4]);
                            break;
                        case self::COPY_PROPERTIES:
                            $excluded = [];
                            foreach ($instruction[3] as $register) {
                                $excluded[] = $registers[$register];
                            }
                            $runtime->copyProperties($registers[$instruction[1]], $registers[$instruction[2]], $excluded);
                            break;
                        case self::NEW_REGEXP:
                            $registers[$instruction[1]] = $runtime->newRegExp($instruction[2], $instruction[3]);
                            break;
                        case self::NEW_FUNCTION:
                            $c = $instruction[3];
                            $registers[$instruction[1]] = $runtime->newFunction($code->children[$instruction[2]], $scope, $c === null ? null : $registers[$c]);
                            break;
                        case self::NEW_CLASS:
                            $c = $instruction[3];
                            $registers[$instruction[1]] = $runtime->newClass($code, $instruction[2], $scope, $c !== null, $c === null ? null : $registers[$c], $instruction[4]);
                            break;
                        case self::TEMPLATE_OBJECT:
                            $registers[$instruction[1]] = $runtime->templateObject($code, $instruction[2]);
                            break;
                        case self::CONCAT:
                            $parts = [];
                            foreach ($instruction[2] as $register) {
                                $parts[] = $registers[$register];
                            }
                            $registers[$instruction[1]] = $runtime->concat($parts);
                            break;

                        case self::GET_ITERATOR:
                            $registers[$instruction[1]] = $engine->iteration->open($registers[$instruction[2]]);
                            break;
                        case self::GET_KEYS_ITERATOR:
                            $registers[$instruction[1]] = $engine->iteration->keys($registers[$instruction[2]]);
                            break;
                        case self::ITERATOR_NEXT:
                            $b = $instruction[2];
                            $hasNext = $registers[$b]->advance();
                            $registers[$instruction[1]] = $registers[$b]->value;
                            if (!$hasNext) {
                                $pc = $instruction[3];
                                continue 2;
                            }
                            break;
                        case self::ITERATOR_CLOSE:
                            $registers[$instruction[1]]->close();
                            break;

                        case self::RETURN:
                            $engine->depth = --$depth;
                            $value = $registers[$instruction[1]];
                            if ($frame->callers === []) {
                                return $value;
                            }
                            [$callee, $code, $instructions, $registers, $scope, $pc, $handler, $canOptimize, $self, $arguments, $newTarget] = array_pop($frame->callers);
                            $registers[$instructions[$pc][1]] = $value;
                            break;
                        case self::THROW:
                            $a = $instruction[1];
                            throw $registers[$a] instanceof GeneratorReturn ? $registers[$a] : new JsThrow($registers[$a]);
                        case self::THROW_CONST_ASSIGN:
                            $runtime->throwConstAssign();
                            break;
                        case self::SET_HANDLER:
                            $handler = $instruction[1];
                            break;
                        case self::ASYNC_YIELD:
                            $registers[$instruction[1]] = $runtime->asyncYield($registers[$instruction[2]]);
                            break;
                        case self::ASYNC_YIELD_DELEGATE:
                            $registers[$instruction[1]] = $runtime->asyncYieldDelegate($registers[$instruction[2]]);
                            break;
                        case self::GET_ASYNC_ITERATOR:
                            $registers[$instruction[1]] = $engine->iteration->openAsync($registers[$instruction[2]]);
                            break;
                        case self::ASYNC_ITERATOR_NEXT:
                            $registers[$instruction[1]] = $registers[$instruction[2]]->advance();
                            break;
                        case self::UNPACK_ITERATOR_RESULT:
                            $b = $instruction[2];
                            if ($engine->iteration->isDone($registers[$b])) {
                                $pc = $instruction[3];
                                continue 2;
                            }
                            $registers[$instruction[1]] = $registers[$b]->get('value');
                            break;
                        case self::ASYNC_ITERATOR_CLOSE:
                            $registers[$instruction[1]] = $registers[$instruction[2]]->close();
                            break;
                        case self::RETHROW_RETURN:
                            $a = $instruction[1];
                            if ($registers[$a] instanceof GeneratorReturn) {
                                throw $registers[$a];
                            }
                            break;
                        case self::NEW_BIGINT:
                            $registers[$instruction[1]] = JsBigInt::parse($instruction[2]);
                            break;
                        case self::TO_OBJECT:
                            $registers[$instruction[1]] = $conversions->toObject($registers[$instruction[2]]);
                            break;
                        case self::HAS_BINDING:
                            $registers[$instruction[1]] = $runtime->hasBinding($registers[$instruction[2]], $instruction[3]);
                            break;
                        case self::YIELD:
                            $registers[$instruction[1]] = $runtime->yieldValue($registers[$instruction[2]]);
                            break;
                        case self::YIELD_DELEGATE:
                            $registers[$instruction[1]] = $runtime->yieldDelegate($registers[$instruction[2]]);
                            break;
                        case self::AWAIT:
                            $registers[$instruction[1]] = $runtime->await($registers[$instruction[2]]);
                            break;
                    }
                    $pc++;
                }
            } catch (JsThrow|GeneratorReturn $thrown) {
                while ($handler === Frame::NO_HANDLER) {
                    if ($frame->callers === []) {
                        throw $thrown;
                    }
                    [$callee, $code, $instructions, $registers, $scope, $pc, $handler, $canOptimize, $self, $arguments, $newTarget] = array_pop($frame->callers);
                    $depth--;
                }
                $engine->depth = $depth;
                $exception = $thrown instanceof JsThrow ? $thrown->value : $thrown;
                $pc = $handler;
            }
        }
    }
}
