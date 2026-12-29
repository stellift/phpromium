<?php

declare(strict_types=1);

namespace Phpromium\Js;

use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Bytecode\Op;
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
                        case Op::LOAD_CONST:
                            $registers[$a] = $b;
                            break;
                        case Op::MOVE:
                            $registers[$a] = $registers[$b];
                            break;
                        case Op::LOAD_GLOBAL:
                            $registers[$a] = $global->properties[$b] ?? $runtime->loadGlobal($b);
                            break;
                        case Op::STORE_GLOBAL:
                            $runtime->storeGlobal($a, $registers[$b], $c);
                            break;
                        case Op::DECLARE_GLOBAL:
                            $runtime->declareGlobal($a);
                            break;
                        case Op::TYPEOF_GLOBAL:
                            $registers[$a] = $runtime->typeofGlobal($b);
                            break;
                        case Op::LOAD_SCOPED:
                            for ($target = $scope; $b > 0; $b--) {
                                $target = $target->parent;
                            }
                            $registers[$a] = $target->slots[$c];
                            break;
                        case Op::STORE_SCOPED:
                            for ($target = $scope; $a > 0; $a--) {
                                $target = $target->parent;
                            }
                            $target->slots[$b] = $registers[$c];
                            break;
                        case Op::CHECK_INITIALIZED:
                            if ($registers[$a] === Hole::Uninitialized) {
                                $runtime->throwUninitialized($b);
                            }
                            break;
                        case Op::LOAD_THIS:
                            $registers[$a] = $runtime->loadThis($callee, $frame->self);
                            break;
                        case Op::LOAD_ARGUMENTS:
                            $registers[$a] = $runtime->argumentsObject($frame->arguments);
                            break;
                        case Op::LOAD_REST:
                            $registers[$a] = $engine->newArray(array_slice($frame->arguments, $b));
                            break;
                        case Op::LOAD_NEW_TARGET:
                            $registers[$a] = $frame->newTarget;
                            break;
                        case Op::LOAD_HOME_OBJECT:
                            $registers[$a] = $callee->homeObject;
                            break;
                        case Op::LOAD_CALLEE:
                            $registers[$a] = $callee;
                            break;
                        case Op::LOAD_EXCEPTION:
                            $registers[$a] = $exception;
                            break;

                        case Op::PUSH_SCOPE:
                            $scope = new Scope($scope, $a);
                            break;
                        case Op::POP_SCOPE:
                            for (; $a > 0; $a--) {
                                $scope = $scope->parent;
                            }
                            break;
                        case Op::CLONE_SCOPE:
                            $scope = $scope->copy();
                            break;
                        case Op::SAVE_SCOPE:
                            $registers[$a] = $scope;
                            break;
                        case Op::RESTORE_SCOPE:
                            $scope = $registers[$a];
                            break;

                        case Op::ADD:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->add($registers[$b], $registers[$c]);
                            break;
                        case Op::SUB:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->subtract($registers[$b], $registers[$c]);
                            break;
                        case Op::MUL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->multiply($registers[$b], $registers[$c]);
                            break;
                        case Op::DIV:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->divide($registers[$b], $registers[$c]);
                            break;
                        case Op::MOD:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->modulo($registers[$b], $registers[$c]);
                            break;
                        case Op::EXP:
                            $registers[$a] = $operators->power($registers[$b], $registers[$c]);
                            break;
                        case Op::BIT_AND:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->bitAnd($registers[$b], $registers[$c]);
                            break;
                        case Op::BIT_OR:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->bitOr($registers[$b], $registers[$c]);
                            break;
                        case Op::BIT_XOR:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->bitXor($registers[$b], $registers[$c]);
                            break;
                        case Op::SHIFT_LEFT:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->shiftLeft($registers[$b], $registers[$c]);
                            break;
                        case Op::SHIFT_RIGHT:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->shiftRight($registers[$b], $registers[$c]);
                            break;
                        case Op::SHIFT_RIGHT_UNSIGNED:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->shiftRightUnsigned($registers[$b], $registers[$c]);
                            break;

                        case Op::EQUAL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->looseEquals($registers[$b], $registers[$c]);
                            break;
                        case Op::NOT_EQUAL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = !$operators->looseEquals($registers[$b], $registers[$c]);
                            break;
                        case Op::STRICT_EQUAL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->strictEquals($registers[$b], $registers[$c]);
                            break;
                        case Op::STRICT_NOT_EQUAL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = !$operators->strictEquals($registers[$b], $registers[$c]);
                            break;
                        case Op::LESS:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->less($registers[$b], $registers[$c]);
                            break;
                        case Op::LESS_EQUAL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->lessOrEqual($registers[$b], $registers[$c]);
                            break;
                        case Op::GREATER:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->less($registers[$c], $registers[$b]);
                            break;
                        case Op::GREATER_EQUAL:
                            $code->feedback[$pc] |= Feedback::ofPair($registers[$b], $registers[$c]);
                            $registers[$a] = $operators->lessOrEqual($registers[$c], $registers[$b]);
                            break;
                        case Op::INSTANCE_OF:
                            $registers[$a] = $operators->instanceOf($registers[$b], $registers[$c]);
                            break;
                        case Op::IN:
                            $registers[$a] = $operators->in($registers[$b], $registers[$c]);
                            break;

                        case Op::INCREMENT:
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$a] = $operators->increment($registers[$b]);
                            break;
                        case Op::DECREMENT:
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$a] = $operators->decrement($registers[$b]);
                            break;
                        case Op::NEGATE:
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$a] = $operators->negate($registers[$b]);
                            break;
                        case Op::TO_NUMBER:
                            $registers[$a] = $conversions->toNumeric($registers[$b]);
                            break;
                        case Op::NOT:
                            $registers[$a] = !Conversions::truthy($registers[$b]);
                            break;
                        case Op::BIT_NOT:
                            $code->feedback[$pc] |= Feedback::of($registers[$b]);
                            $registers[$a] = $operators->bitNot($registers[$b]);
                            break;
                        case Op::TYPEOF:
                            $registers[$a] = $operators->typeOf($registers[$b]);
                            break;

                        case Op::JUMP:
                            $pc = $a;
                            continue 2;
                        case Op::JUMP_IF_TRUE:
                            if (Conversions::truthy($registers[$a])) {
                                $pc = $b;
                                continue 2;
                            }
                            break;
                        case Op::JUMP_IF_FALSE:
                            if (!Conversions::truthy($registers[$a])) {
                                $pc = $b;
                                continue 2;
                            }
                            break;
                        case Op::JUMP_IF_NULLISH:
                            if ($registers[$a] === null || $registers[$a] === JsNull::Null) {
                                $pc = $b;
                                continue 2;
                            }
                            break;
                        case Op::JUMP_IF_DEFINED:
                            if ($registers[$a] !== null) {
                                $pc = $b;
                                continue 2;
                            }
                            break;
                        case Op::JUMP_LOOP:
                            $pc = $a;
                            $optimized = $canOptimize ? $engine->tiers->onLoop($code) : null;
                            if ($optimized !== null) {
                                $snapshot = new Frame($callee, $frame->self, $frame->arguments, $frame->newTarget, $registers, $scope, $pc, $handler);
                                $handler = Frame::NO_HANDLER;
                                $engine->depth = $depth - 1;
                                return $optimized($engine, $callee, $frame->self, $frame->arguments, $frame->newTarget, $snapshot);
                            }
                            continue 2;

                        case Op::GET_NAMED:
                            $object = $registers[$b];
                            $registers[$a] = $object instanceof JsObject ? $object->properties[$c] ?? $object->get($c) : $properties->getNamed($object, $c);
                            break;
                        case Op::SET_NAMED:
                            $properties->setNamed($registers[$a], $b, $registers[$c], $d);
                            break;
                        case Op::GET_KEYED:
                            $registers[$a] = $properties->getKeyed($registers[$b], $registers[$c]);
                            break;
                        case Op::SET_KEYED:
                            $properties->setKeyed($registers[$a], $registers[$b], $registers[$c], $d);
                            break;
                        case Op::DELETE_KEYED:
                            $registers[$a] = $properties->delete($registers[$b], $registers[$c]);
                            break;
                        case Op::GET_SUPER:
                            $registers[$a] = $runtime->getSuper($registers[$b], $registers[$c], $registers[$d]);
                            break;
                        case Op::REQUIRE_OBJECT:
                            $runtime->requireObject($registers[$a]);
                            break;

                        case Op::CALL:
                            $arguments = [];
                            foreach ($d as $register) {
                                $arguments[] = $registers[$register];
                            }
                            $registers[$a] = $engine->call($registers[$b], $registers[$c], $arguments, $code->calleeNames[$pc]);
                            break;
                        case Op::CALL_SPREAD:
                            $registers[$a] = $engine->call($registers[$b], $registers[$c], $registers[$d]->items, $code->calleeNames[$pc]);
                            break;
                        case Op::CONSTRUCT:
                            $arguments = [];
                            foreach ($c as $register) {
                                $arguments[] = $registers[$register];
                            }
                            $registers[$a] = $engine->construct($registers[$b], $arguments, $code->calleeNames[$pc]);
                            break;
                        case Op::CONSTRUCT_SPREAD:
                            $registers[$a] = $engine->construct($registers[$b], $registers[$c]->items, $code->calleeNames[$pc]);
                            break;
                        case Op::SUPER_CALL:
                            $registers[$a] = $runtime->superCall($registers[$b], $registers[$c], $registers[$d]);
                            break;
                        case Op::CONSTRUCT_RESULT:
                            $registers[$a] = $runtime->constructResult($registers[$b], $registers[$c]);
                            break;

                        case Op::NEW_OBJECT:
                            $registers[$a] = $engine->newObject();
                            break;
                        case Op::INSTANTIATE_TEMPLATE:
                            $registers[$a] = $code->literals[$b]->instantiate($engine);
                            break;
                        case Op::NEW_LITERAL:
                            $fields = [];
                            foreach ($b as $index => $key) {
                                $fields[$key] = $registers[$c[$index]];
                            }
                            $registers[$a] = $engine->newObject($fields);
                            break;
                        case Op::NEW_ARRAY:
                            $items = [];
                            foreach ($b as $register) {
                                $items[] = $registers[$register];
                            }
                            $registers[$a] = $engine->newArray($items);
                            break;
                        case Op::ARRAY_PUSH:
                            $registers[$a]->items[] = $registers[$b];
                            break;
                        case Op::APPEND_HOLE:
                            $registers[$a]->appendHoles(1);
                            break;
                        case Op::ARRAY_SPREAD:
                            $runtime->spreadInto($registers[$a], $registers[$b]);
                            break;
                        case Op::DEFINE_FIELD:
                            $runtime->defineField($registers[$a], $registers[$b], $registers[$c]);
                            break;
                        case Op::DEFINE_METHOD:
                            $runtime->defineMethod($registers[$a], $registers[$b], $registers[$c]);
                            break;
                        case Op::DEFINE_GETTER:
                            $runtime->defineGetter($registers[$a], $registers[$b], $registers[$c], $d);
                            break;
                        case Op::DEFINE_SETTER:
                            $runtime->defineSetter($registers[$a], $registers[$b], $registers[$c], $d);
                            break;
                        case Op::COPY_PROPERTIES:
                            $excluded = [];
                            foreach ($c as $register) {
                                $excluded[] = $registers[$register];
                            }
                            $runtime->copyProperties($registers[$a], $registers[$b], $excluded);
                            break;
                        case Op::NEW_REGEXP:
                            $registers[$a] = $runtime->newRegExp($b, $c);
                            break;
                        case Op::NEW_FUNCTION:
                            $registers[$a] = $runtime->newFunction($code->children[$b], $scope, $c === null ? null : $registers[$c]);
                            break;
                        case Op::NEW_CLASS:
                            $registers[$a] = $runtime->newClass($code, $b, $scope, $c !== null, $c === null ? null : $registers[$c], $d);
                            break;
                        case Op::TEMPLATE_OBJECT:
                            $registers[$a] = $runtime->templateObject($code, $b);
                            break;
                        case Op::CONCAT:
                            $parts = [];
                            foreach ($b as $register) {
                                $parts[] = $registers[$register];
                            }
                            $registers[$a] = $runtime->concat($parts);
                            break;

                        case Op::GET_ITERATOR:
                            $registers[$a] = $engine->iteration->open($registers[$b]);
                            break;
                        case Op::GET_KEYS_ITERATOR:
                            $registers[$a] = $engine->iteration->keys($registers[$b]);
                            break;
                        case Op::ITERATOR_NEXT:
                            $hasNext = $registers[$b]->advance();
                            $registers[$a] = $registers[$b]->value;
                            if (!$hasNext) {
                                $pc = $c;
                                continue 2;
                            }
                            break;
                        case Op::ITERATOR_CLOSE:
                            $registers[$a]->close();
                            break;

                        case Op::RETURN:
                            $engine->depth = $depth - 1;
                            return $registers[$a];
                        case Op::THROW:
                            throw $registers[$a] instanceof GeneratorReturn ? $registers[$a] : new JsThrow($registers[$a]);
                        case Op::THROW_CONST_ASSIGN:
                            $runtime->throwConstAssign();
                            break;
                        case Op::SET_HANDLER:
                            $handler = $a;
                            break;
                        case Op::ASYNC_YIELD:
                            $registers[$a] = $runtime->asyncYield($registers[$b]);
                            break;
                        case Op::ASYNC_YIELD_DELEGATE:
                            $registers[$a] = $runtime->asyncYieldDelegate($registers[$b]);
                            break;
                        case Op::GET_ASYNC_ITERATOR:
                            $registers[$a] = $engine->iteration->openAsync($registers[$b]);
                            break;
                        case Op::ASYNC_ITERATOR_NEXT:
                            $registers[$a] = $registers[$b]->advance();
                            break;
                        case Op::UNPACK_ITERATOR_RESULT:
                            if ($engine->iteration->isDone($registers[$b])) {
                                $pc = $c;
                                continue 2;
                            }
                            $registers[$a] = $registers[$b]->get('value');
                            break;
                        case Op::ASYNC_ITERATOR_CLOSE:
                            $registers[$a] = $registers[$b]->close();
                            break;
                        case Op::RETHROW_RETURN:
                            if ($registers[$a] instanceof GeneratorReturn) {
                                throw $registers[$a];
                            }
                            break;
                        case Op::NEW_BIGINT:
                            $registers[$a] = JsBigInt::parse($b);
                            break;
                        case Op::TO_OBJECT:
                            $registers[$a] = $conversions->toObject($registers[$b]);
                            break;
                        case Op::HAS_BINDING:
                            $registers[$a] = $runtime->hasBinding($registers[$b], $c);
                            break;
                        case Op::YIELD:
                            $registers[$a] = $runtime->yieldValue($registers[$b]);
                            break;
                        case Op::YIELD_DELEGATE:
                            $registers[$a] = $runtime->yieldDelegate($registers[$b]);
                            break;
                        case Op::AWAIT:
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
