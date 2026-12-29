<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Bytecode\Op;
use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\Ir\Abort;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfRootConstant;
use Phpromium\Js\Jit\Maglev\Ir\Call;
use Phpromium\Js\Jit\Maglev\Ir\CallBuiltin;
use Phpromium\Js\Jit\Maglev\Ir\CallNode;
use Phpromium\Js\Jit\Maglev\Ir\CallRuntime;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\Construct;
use Phpromium\Js\Jit\Maglev\Ir\ConvertReceiver;
use Phpromium\Js\Jit\Maglev\Ir\CreateArguments;
use Phpromium\Js\Jit\Maglev\Ir\CreateFromStack;
use Phpromium\Js\Jit\Maglev\Ir\GenericAdd;
use Phpromium\Js\Jit\Maglev\Ir\LoadContextSlot;
use Phpromium\Js\Jit\Maglev\Ir\LoadNamedGeneric;
use Phpromium\Js\Jit\Maglev\Ir\LoadTaggedField;
use Phpromium\Js\Jit\Maglev\Ir\LogicalNot;
use Phpromium\Js\Jit\Maglev\Ir\RootConstant;
use Phpromium\Js\Jit\Maglev\Ir\SuperConstruct;
use Phpromium\Js\Jit\Maglev\Ir\TaggedEqual;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;
use Phpromium\Js\Jit\Zend\ZendHeap;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

trait BuildsHeapOperations
{
    private const BINARY_METHODS = [
        Op::ADD => [Builtin::Add, 'add'], Op::SUB => [Builtin::Subtract, 'subtract'], Op::MUL => [Builtin::Multiply, 'multiply'], Op::DIV => [Builtin::Divide, 'divide'], Op::MOD => [Builtin::Modulo, 'modulo'], Op::EXP => [null, 'power'],
        Op::BIT_AND => [Builtin::BitAnd, 'bitAnd'], Op::BIT_OR => [Builtin::BitOr, 'bitOr'], Op::BIT_XOR => [Builtin::BitXor, 'bitXor'], Op::SHIFT_LEFT => [Builtin::ShiftLeft, 'shiftLeft'],
        Op::SHIFT_RIGHT => [Builtin::ShiftRight, 'shiftRight'], Op::SHIFT_RIGHT_UNSIGNED => [Builtin::ShiftRightUnsigned, 'shiftRightUnsigned'],
        Op::LESS => [Builtin::Less, 'less'], Op::LESS_EQUAL => [Builtin::LessOrEqual, 'lessOrEqual'], Op::GREATER => [Builtin::Greater, 'greater'], Op::GREATER_EQUAL => [Builtin::GreaterOrEqual, 'greaterOrEqual'],
    ];
    private const UNARY_METHODS = [
        Op::INCREMENT => [Builtin::Increment, 'increment'], Op::DECREMENT => [Builtin::Decrement, 'decrement'], Op::NEGATE => [Builtin::Negate, 'negate'], Op::BIT_NOT => [Builtin::BitNot, 'bitNot'], Op::TO_NUMBER => [null, 'toNumeric'],
    ];
    private const EQUALITY_BUILTINS = [
        Op::EQUAL => [Builtin::LooseEqual, 'looseEquals', false], Op::NOT_EQUAL => [Builtin::LooseEqual, 'looseEquals', true],
        Op::STRICT_EQUAL => [Builtin::StrictEqual, 'strictEquals', false], Op::STRICT_NOT_EQUAL => [Builtin::StrictEqual, 'strictEquals', true],
    ];
    private const SPECIAL_KEYS = ['name' => true, 'prototype' => true];

    private function visitHeapOperation(int $op, mixed $a, mixed $b, mixed $c, mixed $d): bool
    {
        if ($this->usesGenericOperation($op)) {
            $this->visitGenericOperation($op, $a, $b, $c);
            return true;
        }
        match ($op) {
            Op::LOAD_GLOBAL => $this->visitLoadGlobal($a, $b),
            Op::STORE_GLOBAL => $this->runtime('storeGlobal', $this->constant($a), $this->get($b), $this->constant((bool) $c)),
            Op::TYPEOF_GLOBAL => $this->set($a, $this->runtimeOf(NodeType::STRING, 'typeofGlobal', $this->constant($b))),
            Op::LOAD_SCOPED => $this->set($a, $this->add(new LoadContextSlot($c, $this->scopeAt($b)))),
            Op::STORE_SCOPED => $this->builtin(Builtin::StoreScopeSlot, 'storeScopeSlot', NodeType::UNKNOWN, $this->scopeAt($a), $this->constant($b), $this->get($c)),
            Op::LOAD_THIS => $this->set($a, $this->receiver()),
            Op::LOAD_ARGUMENTS => $this->visitArguments($a, $this->info->engine->runtime->argumentsObject([]), 0),
            Op::LOAD_REST => $this->visitArguments($a, $this->info->engine->newArray(), $b),
            Op::SET_HANDLER => null,
            Op::LOAD_EXCEPTION => throw new MaglevBailout('entry inside an exception handler'),
            Op::LOAD_HOME_OBJECT => $this->set($a, $this->loadSlot($this->function, ScriptFunction::class, 'homeObject')),
            Op::LOAD_CALLEE => $this->set($a, $this->function),
            Op::PUSH_SCOPE => $this->setScope($this->builtin(Builtin::PushScope, null, NodeType::OBJECT, $this->scopeAt(0), $this->constant(new Scope(null, $a)))),
            Op::POP_SCOPE => $this->setScope($this->scopeAt($a)),
            Op::CLONE_SCOPE => $this->setScope($this->builtin(Builtin::CloneObject, null, NodeType::OBJECT, $this->scopeAt(0))),
            Op::SAVE_SCOPE => $this->set($a, $this->scopeAt(0)),
            Op::RESTORE_SCOPE => $this->setScope($this->get($a)),
            Op::EXP => $this->set($a, $this->runtime('power', $this->get($b), $this->get($c))),
            Op::INSTANCE_OF => $this->set($a, $this->runtimeOf(NodeType::BOOLEAN, 'instanceOf', $this->get($b), $this->get($c))),
            Op::IN => $this->set($a, $this->builtin(Builtin::HasProperty, 'in', NodeType::BOOLEAN, $this->get($c), $this->get($b))),
            Op::TYPEOF => $this->set($a, $this->builtin(Builtin::TypeOf, 'typeOf', NodeType::STRING, $this->get($b))),
            Op::GET_NAMED => $this->visitGetNamed($a, $this->get($b), $c),
            Op::SET_NAMED => $this->visitSetNamed($this->get($a), $b, $this->get($c), (bool) $d),
            Op::GET_KEYED => $this->set($a, $this->builtin(Builtin::LoadKeyed, 'getKeyed', NodeType::UNKNOWN, $this->get($b), $this->get($c))),
            Op::SET_KEYED => $this->builtin(Builtin::StoreKeyed, 'setKeyed', NodeType::UNKNOWN, $this->get($a), $this->get($b), $this->get($c), $this->constant((bool) $d)),
            Op::DELETE_KEYED => $this->set($a, $this->runtimeOf(NodeType::BOOLEAN, 'deleteKeyed', $this->get($b), $this->get($c))),
            Op::GET_SUPER => $this->set($a, $this->runtime('getSuper', $this->get($b), $this->get($c), $this->get($d))),
            Op::REQUIRE_OBJECT => $this->builtin(Builtin::RequireObject, 'requireObject', NodeType::UNKNOWN, $this->get($a)),
            Op::CALL => $this->set($a, $this->addCall($a, static fn(LazyDeoptInfo $info, ValueNode ...$inputs) => new Call($info, ...$inputs), $this->get($b), $this->get($c), ...array_map($this->get(...), $d))),
            Op::CALL_SPREAD => $this->set($a, $this->runtime('callSpread', $this->get($b), $this->get($c), $this->get($d))),
            Op::CONSTRUCT => $this->set($a, $this->addCall($a, static fn(LazyDeoptInfo $info, ValueNode ...$inputs) => new Construct($info, ...$inputs), $this->get($b), ...array_map($this->get(...), $c))),
            Op::CONSTRUCT_SPREAD => $this->set($a, $this->runtimeOf(NodeType::POINTER, 'constructSpread', $this->get($b), $this->get($c))),
            Op::LOAD_NEW_TARGET => $this->set($a, $this->receiver),
            Op::SUPER_CALL => $this->set($a, $this->addCall($a, static fn(LazyDeoptInfo $info, ValueNode ...$inputs) => new SuperConstruct($info, ...$inputs), ...array_map($this->get(...), $b))),
            Op::SUPER_CALL_SPREAD => $this->set($a, $this->runtimeOf(NodeType::POINTER, 'superCall', $this->get($b), $this->get($c), $this->get($d))),
            Op::CONSTRUCT_RESULT => $this->set($a, $this->builtin(Builtin::DerivedConstructorResult, 'constructResult', NodeType::POINTER, $this->get($b), $this->get($c))),
            Op::NEW_OBJECT => $this->set($a, $this->builtin(Builtin::NewObject, null, NodeType::OBJECT)),
            Op::NEW_LITERAL => $this->visitNewLiteral($a, $b, array_map($this->get(...), $c)),
            Op::INSTANTIATE_TEMPLATE => $this->visitInstantiateTemplate($a, $b),
            Op::NEW_ARRAY => $this->set($a, $this->createFromStack(Builtin::CreateArray, $this->info->engine->newArray(), array_map($this->get(...), $b))),
            Op::ARRAY_PUSH => $this->builtin(Builtin::ArrayPush, 'arrayPush', NodeType::UNKNOWN, $this->get($a), $this->get($b)),
            Op::APPEND_HOLE => $this->runtime('appendHole', $this->get($a)),
            Op::ARRAY_SPREAD => $this->runtime('arraySpread', $this->get($a), $this->get($b)),
            Op::DEFINE_FIELD => $this->builtin(Builtin::DefineField, 'defineField', NodeType::UNKNOWN, $this->get($a), $this->get($b), $this->get($c)),
            Op::DEFINE_METHOD => $this->runtime('defineMethod', $this->get($a), $this->get($b), $this->get($c)),
            Op::DEFINE_GETTER => $this->runtime('defineGetter', $this->get($a), $this->get($b), $this->get($c), $this->constant((bool) $d)),
            Op::DEFINE_SETTER => $this->runtime('defineSetter', $this->get($a), $this->get($b), $this->get($c), $this->constant((bool) $d)),
            Op::COPY_PROPERTIES => $this->runtime('copyProperties', $this->get($a), $this->get($b), ...array_map($this->get(...), $c)),
            Op::NEW_REGEXP => $this->set($a, $this->runtimeOf(NodeType::OBJECT, 'newRegExp', $this->constant($b), $this->constant($c))),
            Op::NEW_FUNCTION => $this->visitNewFunction($a, $this->info->code->children[$b], $c),
            Op::NEW_CLASS => $this->set($a, $this->runtimeOf(NodeType::POINTER, 'newClass', $this->constant($this->info->code), $this->constant($b), $this->scopeAt(0), $this->constant($c !== null), $this->optional($c), $this->constant(new OperandList($d)))),
            Op::TEMPLATE_OBJECT => $this->set($a, $this->runtimeOf(NodeType::OBJECT, 'templateObject', $this->constant($this->info->code), $this->constant($b))),
            Op::CONCAT => $this->set($a, $this->runtimeOf(NodeType::STRING, 'concat', ...array_map($this->get(...), $b))),
            Op::GET_ITERATOR => $this->set($a, $this->runtimeOf(NodeType::OBJECT, 'getIterator', $this->get($b))),
            Op::GET_KEYS_ITERATOR => $this->set($a, $this->runtimeOf(NodeType::OBJECT, 'getKeysIterator', $this->get($b))),
            Op::ITERATOR_NEXT => $this->visitIteratorNext($a, $this->get($b), $c),
            Op::ITERATOR_CLOSE => $this->runtime('iteratorClose', $this->get($a)),
            Op::THROW => $this->visitThrow($this->get($a)),
            Op::THROW_CONST_ASSIGN => $this->runtime('throwConstAssign'),
            Op::HAS_BINDING => $this->set($a, $this->runtimeOf(NodeType::BOOLEAN, 'hasBinding', $this->get($b), $this->constant($c))),
            Op::NEW_BIGINT => $this->set($a, $this->runtimeOf(NodeType::OBJECT, 'newBigInt', $this->constant($b))),
            Op::TO_OBJECT => $this->set($a, $this->runtimeOf(NodeType::POINTER, 'toObject', $this->get($b))),
            default => $op = null,
        };

        return $op !== null;
    }

    private function usesGenericOperation(int $op): bool
    {
        if ($op !== Op::TO_NUMBER && !isset(self::BINARY_METHODS[$op]) && !isset(self::UNARY_METHODS[$op]) && !isset(self::EQUALITY_BUILTINS[$op])) {
            return false;
        }
        $feedback = $this->info->code->feedback[$this->pc];

        return $op === Op::TO_NUMBER || $op === Op::EXP
            ? ($feedback & Feedback::ANY) !== 0
            : $feedback === Feedback::NONE || ($feedback & ~(Feedback::INTEGER | Feedback::NUMBER)) !== 0;
    }

    private function visitGenericOperation(int $op, int $target, int $left, ?int $right): void
    {
        if (isset(self::EQUALITY_BUILTINS[$op])) {
            $this->visitGenericEquality($target, $this->get($left), $this->get($right), ...self::EQUALITY_BUILTINS[$op]);
        } elseif (isset(self::UNARY_METHODS[$op])) {
            $this->set($target, $this->arithmetic(NodeType::UNKNOWN, self::UNARY_METHODS[$op], $this->get($left)));
        } elseif ($op === Op::ADD) {
            $this->set($target, $this->add(new GenericAdd($this->liveAfter(null), $this->tagged($this->get($left)), $this->tagged($this->get($right)))));
        } else {
            $type = $op >= Op::LESS && $op <= Op::GREATER_EQUAL ? NodeType::BOOLEAN : NodeType::UNKNOWN;
            $this->set($target, $this->arithmetic($type, self::BINARY_METHODS[$op], $this->get($left), $this->get($right)));
        }
    }

    /** @param array{?Builtin,string} $operation */
    private function arithmetic(int $resultType, array $operation, ValueNode ...$inputs): ValueNode
    {
        [$builtin, $method] = $operation;

        return $builtin === null ? $this->runtimeOf($resultType, $method, ...$inputs) : $this->builtin($builtin, $method, $resultType, ...$inputs);
    }

    private function visitGenericEquality(int $target, ValueNode $left, ValueNode $right, Builtin $builtin, string $method, bool $isNegated): void
    {
        [$constant, $other] = $left instanceof RootConstant ? [$left, $right] : [$right, $left];
        $result = $builtin === Builtin::StrictEqual && $constant instanceof RootConstant && !$other instanceof Constant
            ? $this->add(new TaggedEqual($constant->bits(), $this->tagged($other)))
            : $this->builtin($builtin, $method, NodeType::BOOLEAN, $left, $right);
        $this->set($target, $isNegated ? $this->add(new LogicalNot($result)) : $result);
    }

    private function visitLoadGlobal(int $target, string $name): void
    {
        $this->set($target, $this->builtin(Builtin::LoadOwnNamed, 'loadGlobal', NodeType::UNKNOWN, $this->constant($this->info->global), $this->propertyKey($name)));
    }

    private function visitGetNamed(int $target, ValueNode $object, string|int $key): void
    {
        $builtin = match (true) {
            $key === 'length' => Builtin::LoadLength,
            isset(self::SPECIAL_KEYS[$key]) => Builtin::LoadSpecialNamed,
            default => Builtin::LoadNamed,
        };
        $this->set($target, is_int($key)
            ? $this->runtime('getNamed', $object, $this->constant($key))
            : $this->add($this->withRoots(new LoadNamedGeneric($builtin, $this->liveAfter($target), $this->tagged($object), $this->propertyKey($key)))));
    }

    private function visitSetNamed(ValueNode $object, string|int $key, ValueNode $value, bool $isStrict): void
    {
        if (is_int($key)) {
            $this->runtime('setNamed', $object, $this->constant($key), $value, $this->constant($isStrict));
        } else {
            $this->builtin(Builtin::StoreNamed, 'setNamed', NodeType::UNKNOWN, $object, $this->propertyKey($key), $value, $this->constant($isStrict));
        }
    }

    /**
     * @param list<string|int> $keys
     * @param list<ValueNode> $values
     */
    private function visitNewLiteral(int $target, array $keys, array $values): void
    {
        $properties = array_fill_keys($keys, null);
        $isPlain = count($properties) === count($values) && array_all($properties, static fn(mixed $value, string|int $key) => is_string($key));
        $this->set($target, $isPlain
            ? $this->createFromStack(Builtin::CreateObjectLiteral, $this->info->engine->newObject($properties), $values)
            : $this->runtimeOf(NodeType::OBJECT, 'newLiteral', $this->constant(new OperandList($keys)), ...$values));
    }

    /** @param list<ValueNode> $values */
    private function createFromStack(Builtin $builtin, JsObject $boilerplate, array $values): ValueNode
    {
        return $this->add(new CreateFromStack($builtin, $this->constant($boilerplate), $this->liveAfter(null), ...array_map($this->tagged(...), $values)));
    }

    private function visitInstantiateTemplate(int $target, int $index): void
    {
        $template = $this->info->code->literals[$index];
        $this->set($target, $template->isShallow()
            ? $this->builtin(Builtin::CloneObject, null, NodeType::OBJECT, $this->constant($template->instantiate($this->info->engine)))
            : $this->runtimeOf(NodeType::OBJECT, 'instantiateTemplate', $this->constant($this->info->code), $this->constant($index)));
    }

    private function visitNewFunction(int $target, CodeObject $code, ?int $home): void
    {
        $this->set($target, $home === null
            ? $this->builtin(Builtin::NewFunction, null, NodeType::POINTER, $this->scopeAt(0), $this->constant($this->info->engine->runtime->newFunction($code, null, null)))
            : $this->runtimeOf(NodeType::POINTER, 'newFunction', $this->constant($code), $this->scopeAt(0), $this->get($home)));
    }

    private function visitIteratorNext(int $target, ValueNode $iterator, int $exit): void
    {
        $value = $this->builtin(Builtin::IteratorNext, 'iteratorNext', NodeType::UNKNOWN, $iterator);
        $this->set($target, $this->graph->undefined());
        $finished = clone $this->state;
        $this->set($target, $value);
        $this->pendingEdges[$exit][] = Edge::branch($this->block, $finished, true);
        $this->pendingEdges[$this->pc + 1][] = Edge::branch($this->block, $this->state, false);
        $this->finishBlock(new BranchIfRootConstant(TaggedValue::HOLE, $value));
    }

    private function visitThrow(ValueNode $value): void
    {
        $this->runtime('throwValue', $value);
        $this->finishBlock(new Abort());
    }

    private function visitArguments(int $target, JsArray $boilerplate, int $start): void
    {
        if ($this->info->osrOffset !== null) {
            throw new MaglevBailout('arguments read after entering a loop');
        }
        $this->set($target, $this->add(new CreateArguments($this->constant($boilerplate), $start, $this->liveAfter(null))));
    }

    private function receiver(): ValueNode
    {
        return $this->info->code->literal->isStrict || $this->info->code->literal->isClassConstructor()
            ? $this->receiver
            : $this->add(new ConvertReceiver($this->receiver, $this->constant($this->info->global)));
    }

    private function constant(mixed $value): ValueNode
    {
        return $this->graph->constant($value);
    }

    private function optional(?int $register): ValueNode
    {
        return $register === null ? $this->graph->undefined() : $this->get($register);
    }

    private function propertyKey(string $key): ValueNode
    {
        $constant = $this->graph->constant($key);
        PropertyKeys::ensureHash($constant->value);

        return $constant;
    }

    private function scopeAt(int $level): ValueNode
    {
        $scope = $this->state->registers[$this->analysis->scopeRegister];
        for (; $level > 0; $level--) {
            $scope = $this->loadSlot($scope, Scope::class, 'parent');
        }

        return $scope;
    }

    private function setScope(ValueNode $scope): void
    {
        $this->set($this->analysis->scopeRegister, $scope);
    }

    private function loadSlot(ValueNode $object, string $class, string $property): ValueNode
    {
        return $this->add(new LoadTaggedField(ZendHeap::shared()->offsetOf($class, $property), $object));
    }

    private function runtime(string $method, ValueNode ...$inputs): ValueNode
    {
        return $this->runtimeOf(NodeType::UNKNOWN, $method, ...$inputs);
    }

    private function runtimeOf(int $resultType, string $method, ValueNode ...$inputs): ValueNode
    {
        $call = $this->addCall(null, static fn(LazyDeoptInfo $info, ValueNode ...$inputs) => new CallRuntime($method, $resultType, $info, ...$inputs), ...$inputs);
        $this->state->aspects->rooted[$call->key] = true;

        return $call;
    }

    private function builtin(Builtin $builtin, ?string $method, int $resultType, ValueNode ...$inputs): ValueNode
    {
        $inputs = array_map($this->tagged(...), $inputs);
        return $this->add($this->withRoots(new CallBuiltin($builtin, $method, $resultType, $this->liveAfter(null), ...$inputs)));
    }

    private function withRoots(CallNode $call): CallNode
    {
        $call->rooted = $this->state->aspects->rooted;

        return $call;
    }

    /** @param callable(LazyDeoptInfo, ValueNode...): CallNode $create */
    private function addCall(?int $target, callable $create, ValueNode ...$inputs): ValueNode
    {
        $inputs = array_map($this->tagged(...), $inputs);
        $info = $this->liveAfter($target, $this->info->code->instructions[$this->pc][0]);
        $call = $create($info, ...$inputs);
        $call->rooted = $this->state->aspects->rooted;
        foreach ([...$inputs, ...$info->frame->registers] as $value) {
            $this->state->aspects->rooted[$value->key] = true;
        }

        return $this->add($call);
    }

    private function liveAfter(?int $target, ?int $call = null): LazyDeoptInfo
    {
        $live = $this->analysis->liveOut($this->pc);
        $written = $target ?? $this->analysis->writtenBy($this->pc);
        if ($written !== null) {
            unset($live[$written]);
        }
        $live += $this->analysis->liveInHandler($this->pc);

        return new LazyDeoptInfo($this->deoptFrame($this->pc + 1, array_intersect_key($this->state->registers, $live), $target, isConstructing: $call === Op::CONSTRUCT || $call === Op::SUPER_CALL, isSuperCall: $call === Op::SUPER_CALL));
    }
}
