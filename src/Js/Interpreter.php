<?php

declare(strict_types=1);

namespace Phpromium\Js;

use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\GeneratorReturn;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsBigInt;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\Scope;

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
        $budget = Engine::LOOP_BUDGET;
        $exception = null;

        $depth = ++$engine->depth;
        if ($depth > Engine::MAX_DEPTH || --$engine->callBudget < 0) {
            $engine->guardStack();
        }

        while (true) {
            try {
                while (true) {
                    [$op, $a, $b, $c, $d] = $instructions[$pc];
                    switch ($op) {
                        case self::LOAD_CONST:
                            $registers[$a] = $b;
                            break;
                        case self::MOVE:
                            $registers[$a] = $registers[$b];
                            break;
                        case self::LOAD_GLOBAL:
                            $registers[$a] = $global->properties[$b] ?? $runtime->loadGlobal($b);
                            break;
                        case self::STORE_GLOBAL:
                            $runtime->storeGlobal($a, $registers[$b], $c);
                            break;
                        case self::DECLARE_GLOBAL:
                            $runtime->declareGlobal($a);
                            break;
                        case self::TYPEOF_GLOBAL:
                            $registers[$a] = $runtime->typeofGlobal($b);
                            break;
                        case self::LOAD_SCOPED:
                            for ($target = $scope; $b > 0; $b--) {
                                $target = $target->parent;
                            }
                            $registers[$a] = $target->slots[$c];
                            break;
                        case self::STORE_SCOPED:
                            for ($target = $scope; $a > 0; $a--) {
                                $target = $target->parent;
                            }
                            $target->slots[$b] = $registers[$c];
                            break;
                        case self::CHECK_INITIALIZED:
                            if ($registers[$a] === Hole::Uninitialized) {
                                $runtime->throwUninitialized($b);
                            }
                            break;
                        case self::LOAD_THIS:
                            $registers[$a] = $runtime->loadThis($callee, $frame->self);
                            break;
                        case self::LOAD_ARGUMENTS:
                            $registers[$a] = $runtime->argumentsObject($frame->arguments);
                            break;
                        case self::LOAD_REST:
                            $registers[$a] = $engine->newArray(array_slice($frame->arguments, $b));
                            break;
                        case self::LOAD_NEW_TARGET:
                            $registers[$a] = $frame->newTarget;
                            break;
                        case self::LOAD_HOME_OBJECT:
                            $registers[$a] = $callee->homeObject;
                            break;
                        case self::LOAD_CALLEE:
                            $registers[$a] = $callee;
                            break;
                        case self::LOAD_EXCEPTION:
                            $registers[$a] = $exception;
                            break;

                        case self::PUSH_SCOPE:
                            $scope = new Scope($scope, $a);
                            break;
                        case self::POP_SCOPE:
                            for (; $a > 0; $a--) {
                                $scope = $scope->parent;
                            }
                            break;
                        case self::CLONE_SCOPE:
                            $scope = $scope->copy();
                            break;
                        case self::SAVE_SCOPE:
                            $registers[$a] = $scope;
                            break;
                        case self::RESTORE_SCOPE:
                            $scope = $registers[$a];
                            break;

                        case self::ADD:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->add($registers[$b], $registers[$c]);
                            break;
                        case self::SUB:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->subtract($registers[$b], $registers[$c]);
                            break;
                        case self::MUL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->multiply($registers[$b], $registers[$c]);
                            break;
                        case self::DIV:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->divide($registers[$b], $registers[$c]);
                            break;
                        case self::MOD:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->modulo($registers[$b], $registers[$c]);
                            break;
                        case self::EXP:
                            $registers[$a] = $operators->power($registers[$b], $registers[$c]);
                            break;
                        case self::BIT_AND:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->bitAnd($registers[$b], $registers[$c]);
                            break;
                        case self::BIT_OR:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->bitOr($registers[$b], $registers[$c]);
                            break;
                        case self::BIT_XOR:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->bitXor($registers[$b], $registers[$c]);
                            break;
                        case self::SHIFT_LEFT:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->shiftLeft($registers[$b], $registers[$c]);
                            break;
                        case self::SHIFT_RIGHT:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->shiftRight($registers[$b], $registers[$c]);
                            break;
                        case self::SHIFT_RIGHT_UNSIGNED:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->shiftRightUnsigned($registers[$b], $registers[$c]);
                            break;

                        case self::EQUAL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->looseEquals($registers[$b], $registers[$c]);
                            break;
                        case self::NOT_EQUAL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = !$operators->looseEquals($registers[$b], $registers[$c]);
                            break;
                        case self::STRICT_EQUAL:
                            $left = $registers[$b];
                            $right = $registers[$c];
                            if (is_string($right)) {
                                $code->feedback[$pc] |= is_string($left) ? Feedback::STRING : Feedback::ANY;
                                $registers[$a] = $left === $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $left === $right || $operators->strictEquals($left, $right);
                            break;
                        case self::STRICT_NOT_EQUAL:
                            $left = $registers[$b];
                            $right = $registers[$c];
                            if (is_string($right)) {
                                $code->feedback[$pc] |= is_string($left) ? Feedback::STRING : Feedback::ANY;
                                $registers[$a] = $left !== $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $left !== $right && !$operators->strictEquals($left, $right);
                            break;
                        case self::LESS:
                            $left = $registers[$b];
                            $right = $registers[$c];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$a] = $left < $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $operators->less($left, $right);
                            break;
                        case self::LESS_EQUAL:
                            $left = $registers[$b];
                            $right = $registers[$c];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$a] = $left <= $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $operators->lessOrEqual($left, $right);
                            break;
                        case self::GREATER:
                            $left = $registers[$b];
                            $right = $registers[$c];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$a] = $left > $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $operators->less($right, $left);
                            break;
                        case self::GREATER_EQUAL:
                            $left = $registers[$b];
                            $right = $registers[$c];
                            if (is_int($left) && is_int($right)) {
                                $code->feedback[$pc] |= Feedback::INTEGER;
                                $registers[$a] = $left >= $right;
                                break;
                            }
                            $code->feedback[$pc] |= Feedback::ofPair($left, $right);
                            $registers[$a] = $operators->lessOrEqual($right, $left);
                            break;
                        case self::INSTANCE_OF:
                            $registers[$a] = $operators->instanceOf($registers[$b], $registers[$c]);
                            break;
                        case self::IN:
                            $registers[$a] = $operators->in($registers[$b], $registers[$c]);
                            break;

                        case self::INCREMENT:
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$a] = $operators->increment($registers[$b]);
                            break;
                        case self::DECREMENT:
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$a] = $operators->decrement($registers[$b]);
                            break;
                        case self::NEGATE:
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$a] = $operators->negate($registers[$b]);
                            break;
                        case self::TO_NUMBER:
                            $registers[$a] = $conversions->toNumeric($registers[$b]);
                            break;
                        case self::NOT:
                            $value = $registers[$b];
                            $registers[$a] = is_bool($value) ? !$value : ($value === null || !Conversions::truthy($value));
                            break;
                        case self::BIT_NOT:
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$a] = $operators->bitNot($registers[$b]);
                            break;
                        case self::TYPEOF:
                            $registers[$a] = $operators->typeOf($registers[$b]);
                            break;

                        case self::JUMP:
                            $pc = $a;
                            continue 2;
                        case self::JUMP_IF_TRUE:
                            $value = $registers[$a];
                            if ($value === true || ($value !== false && $value !== null && Conversions::truthy($value))) {
                                $pc = $b;
                                continue 2;
                            }
                            break;
                        case self::JUMP_IF_FALSE:
                            $value = $registers[$a];
                            if ($value !== true && ($value === false || $value === null || !Conversions::truthy($value))) {
                                $pc = $b;
                                continue 2;
                            }
                            break;
                        case self::JUMP_IF_NULLISH:
                            if ($registers[$a] === null || $registers[$a] === JsNull::Null) {
                                $pc = $b;
                                continue 2;
                            }
                            break;
                        case self::JUMP_IF_DEFINED:
                            if ($registers[$a] !== null) {
                                $pc = $b;
                                continue 2;
                            }
                            break;
                        case self::JUMP_LOOP:
                            $pc = $a;
                            if (--$budget < 0) {
                                $budget = $engine->checkInterrupts();
                            }
                            $optimized = $canOptimize ? $engine->tiers->onLoop($code) : null;
                            if ($optimized !== null) {
                                $snapshot = new Frame($callee, $frame->self, $frame->arguments, $frame->newTarget, $registers, $scope, $pc, $handler);
                                $handler = Frame::NO_HANDLER;
                                $engine->depth = $depth - 1;
                                return $optimized($engine, $callee, $frame->self, $frame->arguments, $frame->newTarget, $snapshot);
                            }
                            continue 2;

                        case self::GET_NAMED:
                            $object = $registers[$b];
                            $registers[$a] = $object instanceof JsObject ? $object->properties[$c] ?? $object->get($c) : $properties->getNamed($object, $c);
                            break;
                        case self::SET_NAMED:
                            $properties->setNamed($registers[$a], $b, $registers[$c], $d);
                            break;
                        case self::GET_KEYED:
                            $registers[$a] = $properties->getKeyed($registers[$b], $registers[$c]);
                            break;
                        case self::SET_KEYED:
                            $properties->setKeyed($registers[$a], $registers[$b], $registers[$c], $d);
                            break;
                        case self::DELETE_KEYED:
                            $registers[$a] = $properties->delete($registers[$b], $registers[$c]);
                            break;
                        case self::GET_SUPER:
                            $registers[$a] = $runtime->getSuper($registers[$b], $registers[$c], $registers[$d]);
                            break;
                        case self::REQUIRE_OBJECT:
                            $runtime->requireObject($registers[$a]);
                            break;

                        case self::CALL:
                            $arguments = [];
                            foreach ($d as $register) {
                                $arguments[] = $registers[$register];
                            }
                            $registers[$a] = $engine->call($registers[$b], $registers[$c], $arguments, $code->calleeNames[$pc]);
                            break;
                        case self::CALL_SPREAD:
                            $registers[$a] = $engine->call($registers[$b], $registers[$c], $registers[$d]->items, $code->calleeNames[$pc]);
                            break;
                        case self::CONSTRUCT:
                            $arguments = [];
                            foreach ($c as $register) {
                                $arguments[] = $registers[$register];
                            }
                            $registers[$a] = $engine->construct($registers[$b], $arguments, $code->calleeNames[$pc]);
                            break;
                        case self::CONSTRUCT_SPREAD:
                            $registers[$a] = $engine->construct($registers[$b], $registers[$c]->items, $code->calleeNames[$pc]);
                            break;
                        case self::SUPER_CALL:
                            $registers[$a] = $runtime->superCall($registers[$b], $registers[$c], $registers[$d]);
                            break;
                        case self::CONSTRUCT_RESULT:
                            $registers[$a] = $runtime->constructResult($registers[$b], $registers[$c]);
                            break;

                        case self::NEW_OBJECT:
                            $registers[$a] = $engine->newObject();
                            break;
                        case self::INSTANTIATE_TEMPLATE:
                            $registers[$a] = $code->literals[$b]->instantiate($engine);
                            break;
                        case self::NEW_LITERAL:
                            $fields = [];
                            foreach ($b as $index => $key) {
                                $fields[$key] = $registers[$c[$index]];
                            }
                            $registers[$a] = $engine->newObject($fields);
                            break;
                        case self::NEW_ARRAY:
                            $items = [];
                            foreach ($b as $register) {
                                $items[] = $registers[$register];
                            }
                            $registers[$a] = $engine->newArray($items);
                            break;
                        case self::ARRAY_PUSH:
                            $registers[$a]->items[] = $registers[$b];
                            break;
                        case self::APPEND_HOLE:
                            $registers[$a]->appendHoles(1);
                            break;
                        case self::ARRAY_SPREAD:
                            $runtime->spreadInto($registers[$a], $registers[$b]);
                            break;
                        case self::DEFINE_FIELD:
                            $runtime->defineField($registers[$a], $registers[$b], $registers[$c]);
                            break;
                        case self::DEFINE_METHOD:
                            $runtime->defineMethod($registers[$a], $registers[$b], $registers[$c]);
                            break;
                        case self::DEFINE_GETTER:
                            $runtime->defineGetter($registers[$a], $registers[$b], $registers[$c], $d);
                            break;
                        case self::DEFINE_SETTER:
                            $runtime->defineSetter($registers[$a], $registers[$b], $registers[$c], $d);
                            break;
                        case self::COPY_PROPERTIES:
                            $excluded = [];
                            foreach ($c as $register) {
                                $excluded[] = $registers[$register];
                            }
                            $runtime->copyProperties($registers[$a], $registers[$b], $excluded);
                            break;
                        case self::NEW_REGEXP:
                            $registers[$a] = $runtime->newRegExp($b, $c);
                            break;
                        case self::NEW_FUNCTION:
                            $registers[$a] = $runtime->newFunction($code->children[$b], $scope, $c === null ? null : $registers[$c]);
                            break;
                        case self::NEW_CLASS:
                            $registers[$a] = $runtime->newClass($code, $b, $scope, $c !== null, $c === null ? null : $registers[$c], $d);
                            break;
                        case self::TEMPLATE_OBJECT:
                            $registers[$a] = $runtime->templateObject($code, $b);
                            break;
                        case self::CONCAT:
                            $parts = [];
                            foreach ($b as $register) {
                                $parts[] = $registers[$register];
                            }
                            $registers[$a] = $runtime->concat($parts);
                            break;

                        case self::GET_ITERATOR:
                            $registers[$a] = $engine->iteration->open($registers[$b]);
                            break;
                        case self::GET_KEYS_ITERATOR:
                            $registers[$a] = $engine->iteration->keys($registers[$b]);
                            break;
                        case self::ITERATOR_NEXT:
                            $hasNext = $registers[$b]->advance();
                            $registers[$a] = $registers[$b]->value;
                            if (!$hasNext) {
                                $pc = $c;
                                continue 2;
                            }
                            break;
                        case self::ITERATOR_CLOSE:
                            $registers[$a]->close();
                            break;

                        case self::RETURN:
                            $engine->depth = $depth - 1;
                            return $registers[$a];
                        case self::THROW:
                            throw $registers[$a] instanceof GeneratorReturn ? $registers[$a] : new JsThrow($registers[$a]);
                        case self::THROW_CONST_ASSIGN:
                            $runtime->throwConstAssign();
                            break;
                        case self::SET_HANDLER:
                            $handler = $a;
                            break;
                        case self::ASYNC_YIELD:
                            $registers[$a] = $runtime->asyncYield($registers[$b]);
                            break;
                        case self::ASYNC_YIELD_DELEGATE:
                            $registers[$a] = $runtime->asyncYieldDelegate($registers[$b]);
                            break;
                        case self::GET_ASYNC_ITERATOR:
                            $registers[$a] = $engine->iteration->openAsync($registers[$b]);
                            break;
                        case self::ASYNC_ITERATOR_NEXT:
                            $registers[$a] = $registers[$b]->advance();
                            break;
                        case self::UNPACK_ITERATOR_RESULT:
                            if ($engine->iteration->isDone($registers[$b])) {
                                $pc = $c;
                                continue 2;
                            }
                            $registers[$a] = $registers[$b]->get('value');
                            break;
                        case self::ASYNC_ITERATOR_CLOSE:
                            $registers[$a] = $registers[$b]->close();
                            break;
                        case self::RETHROW_RETURN:
                            if ($registers[$a] instanceof GeneratorReturn) {
                                throw $registers[$a];
                            }
                            break;
                        case self::NEW_BIGINT:
                            $registers[$a] = JsBigInt::parse($b);
                            break;
                        case self::TO_OBJECT:
                            $registers[$a] = $conversions->toObject($registers[$b]);
                            break;
                        case self::HAS_BINDING:
                            $registers[$a] = $runtime->hasBinding($registers[$b], $c);
                            break;
                        case self::YIELD:
                            $registers[$a] = $runtime->yieldValue($registers[$b]);
                            break;
                        case self::YIELD_DELEGATE:
                            $registers[$a] = $runtime->yieldDelegate($registers[$b]);
                            break;
                        case self::AWAIT:
                            $registers[$a] = $runtime->await($registers[$b]);
                            break;
                    }
                    $pc++;
                }
            } catch (JsThrow|GeneratorReturn $thrown) {
                if ($handler === Frame::NO_HANDLER) {
                    throw $thrown;
                }
                $engine->depth = $depth;
                $exception = $thrown instanceof JsThrow ? $thrown->value : $thrown;
                $pc = $handler;
            }
        }
    }
}
