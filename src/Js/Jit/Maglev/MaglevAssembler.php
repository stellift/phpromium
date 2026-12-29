<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Closure;
use Phpromium\Js\Jit\Codegen\AssemblerX64;
use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Deoptimizer\DeoptInfo;
use Phpromium\Js\Jit\Deoptimizer\EagerDeoptInfo;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\HeapConstant;
use Phpromium\Js\Jit\Maglev\Ir\InitialValue;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\Phi;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class MaglevAssembler extends AssemblerX64
{
    public ?BasicBlock $nextBlock = null;
    public bool $releasesHandles = false;
    public int $frameSize = 0;
    /** @var list<EagerDeoptInfo> */
    private array $eagerDeopts = [];
    /** @var array<int,DeoptInfo> */
    public private(set) array $deoptInfos = [];
    /** @var array<int,mixed> values whose address the code holds at each offset */
    public private(set) array $embeddedConstants = [];
    /** @var array<int,string> runtime methods whose address the code holds at each offset */
    public private(set) array $embeddedMethods = [];
    /** @var list<Closure> */
    private array $deferred = [];
    /** @var array<int,true> */
    private array $rootedNodes = [];

    public function __construct(private readonly RuntimeMethods $methods) {}

    public function defer(Closure $generate): void
    {
        $this->deferred[] = $generate;
    }

    public function callBuiltin(Builtin $builtin): void
    {
        $this->call(IsolateData::field(IsolateData::BUILTINS + $builtin->value * IsolateData::WORD));
    }

    public function callRuntime(string $method, int $count, LazyDeoptInfo $info): void
    {
        $this->movl(Register::R10, $count);
        $this->callRuntimeWithCount($method, $info);
        if ($count > 0) {
            $this->addq(Register::RSP, $count * IsolateData::WORD);
        }
    }

    public function callRuntimeWithCount(string $method, LazyDeoptInfo $info): void
    {
        $this->movq(Register::R11, $this->methods->addressOf($method));
        $this->embeddedMethods[$this->pcOffset() - IsolateData::WORD] = $method;
        $this->callBuiltin(Builtin::CallRuntime);
        $this->recordLazyDeopt($info);
    }

    private function isRooted(ValueNode $node): bool
    {
        $visited = [];
        $pending = [$node];
        while ($pending !== []) {
            $current = array_pop($pending);
            if (isset($visited[$current->key]) || isset($this->rootedNodes[$current->key]) || !self::mayBePointer($current)) {
                continue;
            }
            $visited[$current->key] = true;
            if ($current instanceof Phi) {
                array_push($pending, ...array_map(static fn(Input $input) => $input->node, $current->inputs));
            } elseif (!$current->isRooted()) {
                return false;
            }
        }
        $this->rootedNodes += $visited;

        return true;
    }

    private static function mayBePointer(ValueNode $node): bool
    {
        return $node->isTagged() && ($node->type() & NodeType::POINTER) !== 0;
    }

    /** @param array<int,Input> $inputs */
    public function compactHandles(array $inputs): void
    {
        $this->pushq(IsolateData::field(IsolateData::HANDLE_TOP));
        foreach ($inputs as $input) {
            if (self::mayBePointer($input->node) && !$input->node instanceof Constant && !$input->node instanceof InitialValue) {
                $this->move(Register::SCRATCH, $input->location);
                $this->callBuiltin(Builtin::RootValue);
            }
        }
        $this->callBuiltin(Builtin::CompactHandles);
        $this->addq(Register::RSP, IsolateData::WORD);
    }

    /**
     * @param array<int,Input> $inputs
     * @param array<int,true> $rooted
     */
    public function rootValues(array $inputs, array $rooted): void
    {
        foreach ($inputs as $input) {
            $node = $input->node;
            if (!isset($rooted[$node->key]) && !$this->isRooted($node)) {
                $rooted[$node->key] = true;
                $this->move(Register::SCRATCH, $input->location);
                $this->callBuiltin(Builtin::RootValue);
            }
        }
    }

    public function emitEagerDeoptIf(Condition $condition, NodeBase $node): void
    {
        $this->j($condition, $this->deoptEntry($node));
    }

    public function emitEagerDeopt(NodeBase $node): void
    {
        $this->jmp($this->deoptEntry($node));
    }

    private function deoptEntry(NodeBase $node): Label
    {
        $info = $node->eagerDeoptInfo;
        if ($info->entry->fixups === []) {
            $this->eagerDeopts[] = $info;
        }

        return $info->entry;
    }

    public function recordLazyDeopt(LazyDeoptInfo $info): void
    {
        $this->deoptInfos[$this->pcOffset()] = $info;
    }

    public function emitDeferredCode(): void
    {
        foreach ($this->deferred as $generate) {
            $generate();
        }
    }

    public function emitDeopts(): void
    {
        foreach ($this->eagerDeopts as $info) {
            $this->bind($info->entry);
            $this->call(IsolateData::field(IsolateData::DEOPTIMIZATION_ENTRY));
            $this->deoptInfos[$this->pcOffset()] = $info;
        }
    }

    public function jumpToBlock(BasicBlock $target): void
    {
        if ($target !== $this->nextBlock) {
            $this->jmp($target->label);
        }
    }

    public function branch(Condition $condition, BasicBlock $ifTrue, BasicBlock $ifFalse): void
    {
        if ($ifTrue === $this->nextBlock) {
            $this->j($condition->negate(), $ifFalse->label);
            return;
        }
        $this->j($condition, $ifTrue->label);
        $this->jumpToBlock($ifFalse);
    }

    public function compareTagWithSmi(Register $value): void
    {
        $this->movq(Register::SCRATCH, $value);
        $this->shrq(Register::SCRATCH, 32);
        $this->cmpl(Register::SCRATCH, TaggedValue::SMI_TAG_HIGH_WORD);
    }

    public function compareTagWithNonDouble(): void
    {
        $this->cmpl(Register::SCRATCH, TaggedValue::FIRST_NON_DOUBLE_HIGH_WORD);
    }

    public function tagScratch(Register $target): void
    {
        $this->movq($target, TaggedValue::SMI_TAG);
        $this->orq($target, Register::SCRATCH);
    }

    public function numberToFloat64(DoubleRegister $target, Register $value, ?NodeBase $check = null): void
    {
        $isSmi = new Label();
        $done = new Label();
        $this->compareTagWithSmi($value);
        $this->j(Condition::Equal, $isSmi);
        if ($check !== null) {
            $this->compareTagWithNonDouble();
            $this->emitEagerDeoptIf(Condition::AboveEqual, $check);
        }
        $this->movqToDouble($target, $value);
        $this->jmp($done);
        $this->bind($isSmi);
        $this->int32ToFloat64($target, $value);
        $this->bind($done);
    }

    public function int32ToFloat64(DoubleRegister $target, Register $value): void
    {
        $this->xorpd($target, $target);
        $this->cvtlsi2sd($target, $value);
    }

    public function uint32ToFloat64(DoubleRegister $target, Register $value): void
    {
        $this->movl(Register::SCRATCH, $value);
        $this->xorpd($target, $target);
        $this->cvtqsi2sd($target, Register::SCRATCH);
    }

    public function tryFloat64ToInt32(DoubleRegister $value, Label $isInt32): void
    {
        $fail = new Label();
        $this->cvttsd2si(Register::SCRATCH, $value);
        $this->int32ToFloat64(DoubleRegister::SCRATCH, Register::SCRATCH);
        $this->ucomisd(DoubleRegister::SCRATCH, $value);
        $this->j(Condition::ParityEven, $fail);
        $this->j(Condition::NotEqual, $fail);
        $this->testl(Register::SCRATCH, Register::SCRATCH);
        $this->j(Condition::NotEqual, $isInt32);
        $this->movqFromDouble(Register::SCRATCH, $value);
        $this->testq(Register::SCRATCH, Register::SCRATCH);
        $this->j(Condition::Equal, $isInt32);
        $this->bind($fail);
    }

    public function truncateDoubleToInt32(Register $target, DoubleRegister $value): void
    {
        $isOutOfRange = new Label();
        $done = new Label();
        $this->cvttsd2siq(Register::SCRATCH, $value);
        $this->cmpq(Register::SCRATCH, 1);
        $this->j(Condition::Overflow, $isOutOfRange);
        $this->bind($done);
        $this->movl($target, Register::SCRATCH);
        $this->deferred[] = function () use ($value, $isOutOfRange, $done): void {
            $this->bind($isOutOfRange);
            $this->subq(Register::RSP, IsolateData::WORD);
            $this->movsd(new Operand(Register::RSP), $value);
            $this->call(IsolateData::field(IsolateData::DOUBLE_TO_I_ENTRY));
            $this->popq(Register::SCRATCH);
            $this->jmp($done);
        };
    }

    public function compareFloat64(Operation $operation, DoubleRegister $left, DoubleRegister $right): void
    {
        if ($operation->swapsFloat64Operands()) {
            [$left, $right] = [$right, $left];
        }
        $this->ucomisd($left, $right);
    }

    public function materializeBoolean(Register $target, Condition $condition, bool $rejectsUnordered = false): void
    {
        $done = new Label();
        $this->movq($target, TaggedValue::FALSE);
        if ($rejectsUnordered) {
            $this->j(Condition::ParityEven, $done);
        }
        $this->j($condition->negate(), $done);
        $this->movq($target, TaggedValue::TRUE);
        $this->bind($done);
    }

    public function jumpIfToBoolean(Input $input, Label $isTrue, Label $isFalse): void
    {
        $value = $input->location;
        match ($input->node->representation()) {
            ValueRepresentation::Float64 => $this->jumpIfZeroOrNaN($value, $isFalse),
            ValueRepresentation::Tagged => $this->jumpIfTaggedToBoolean($value, $isTrue, $isFalse),
            default => $this->jumpIfZero($value, $isFalse),
        };
    }

    private function jumpIfZero(Register $value, Label $isZero): void
    {
        $this->testl($value, $value);
        $this->j(Condition::Equal, $isZero);
    }

    private function jumpIfZeroOrNaN(DoubleRegister $value, Label $isFalse): void
    {
        $this->xorpd(DoubleRegister::SCRATCH, DoubleRegister::SCRATCH);
        $this->ucomisd($value, DoubleRegister::SCRATCH);
        $this->j(Condition::Equal, $isFalse);
    }

    private function jumpIfTaggedToBoolean(Register $value, Label $isTrue, Label $isFalse): void
    {
        $isSmi = new Label();
        $isDouble = new Label();
        $this->compareTagWithSmi($value);
        $this->j(Condition::Equal, $isSmi);
        $this->compareTagWithNonDouble();
        $this->j(Condition::Below, $isDouble);
        foreach ([[TaggedValue::TRUE, $isTrue], [TaggedValue::FALSE, $isFalse], [TaggedValue::UNDEFINED, $isFalse]] as [$bits, $target]) {
            $this->movq(Register::SCRATCH, $bits);
            $this->cmpq($value, Register::SCRATCH);
            $this->j(Condition::Equal, $target);
        }
        $this->movq(Register::SCRATCH, $value);
        $this->callBuiltin(Builtin::ToBoolean);
        $this->testl(Register::SCRATCH, Register::SCRATCH);
        $this->j(Condition::NotEqual, $isTrue);
        $this->jmp($isFalse);
        $this->bind($isSmi);
        $this->testl($value, $value);
        $this->j(Condition::Equal, $isFalse);
        $this->jmp($isTrue);
        $this->bind($isDouble);
        $this->movq(Register::SCRATCH, $value);
        $this->shlq(Register::SCRATCH, 1);
        $this->j(Condition::Equal, $isFalse);
        $this->movqToDouble(DoubleRegister::SCRATCH, $value);
        $this->ucomisd(DoubleRegister::SCRATCH, DoubleRegister::SCRATCH);
        $this->j(Condition::ParityEven, $isFalse);
    }

    public function emitBlockEndGapMoves(BasicBlock $target, int $predecessorIndex): void
    {
        $resolver = new ParallelMoveResolver($this);
        foreach ($target->registerMerges as $merge) {
            $resolver->recordMove($merge->operands[$predecessorIndex], $merge->register);
        }
        foreach ($target->phis as $phi) {
            foreach (array_filter([$phi->result, $phi->spillSlot]) as $location) {
                $resolver->recordMove($phi->inputs[$predecessorIndex]->location, $location);
            }
        }
        $resolver->emitMoves();
    }

    public function push(Register|StackSlot|Constant $source): void
    {
        if ($source instanceof Constant) {
            $this->moveConstant(Register::SCRATCH, $source);
            $source = Register::SCRATCH;
        }
        $this->pushq($source instanceof StackSlot ? $source->operand() : $source);
    }

    public function move(Register|DoubleRegister|StackSlot $target, Register|DoubleRegister|StackSlot|Constant $source): void
    {
        match (true) {
            $source instanceof Constant => $this->loadConstant($target, $source),
            $source instanceof StackSlot && $target instanceof StackSlot => $this->moveBetweenSlots($target, $source),
            $source instanceof DoubleRegister && $target instanceof Register => $this->movqFromDouble($target, $source),
            $source instanceof Register && $target instanceof DoubleRegister => $this->movqToDouble($target, $source),
            $source instanceof DoubleRegister || $target instanceof DoubleRegister => $this->movsd(self::operandOf($target), self::operandOf($source)),
            default => $this->movq(self::operandOf($target), self::operandOf($source)),
        };
    }

    private function moveBetweenSlots(StackSlot $target, StackSlot $source): void
    {
        $this->pushq($source->operand());
        $this->popq($target->operand());
    }

    public function moveConstant(Register $target, Constant $constant): void
    {
        $this->movq($target, $constant->bits());
        if ($constant instanceof HeapConstant) {
            $this->embeddedConstants[$this->pcOffset() - IsolateData::WORD] = $constant->value;
        }
    }

    private function loadConstant(Register|DoubleRegister|StackSlot $target, Constant $constant): void
    {
        $bits = $constant->bits();
        if ($target instanceof DoubleRegister && $bits === 0) {
            $this->xorpd($target, $target);
        } elseif ($target instanceof Register && $bits >= 0 && $bits <= 0xFFFF_FFFF) {
            $this->movl($target, $bits);
        } elseif ($target instanceof Register) {
            $this->moveConstant($target, $constant);
        } else {
            $this->moveConstant(Register::SCRATCH, $constant);
            $this->move($target, Register::SCRATCH);
        }
    }

    private static function operandOf(Register|DoubleRegister|StackSlot $location): Register|DoubleRegister|Operand
    {
        return $location instanceof StackSlot ? $location->operand() : $location;
    }
}
