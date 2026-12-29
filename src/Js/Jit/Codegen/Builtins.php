<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Phpromium\Js\Jit\Zend\ZendHeap;
use Phpromium\Js\Jit\Zend\ZendLayout;

final class Builtins
{
    private const CALLEE_SAVED = [Register::RBP, Register::RBX, Register::R12, Register::R13, Register::R14, Register::R15];

    private readonly Label $releaseHandles;
    private readonly Label $releaseActivation;
    public readonly int $jsEntry;
    public readonly int $interpreterEntryTrampoline;
    public readonly int $deoptimizationEntry;
    public readonly int $doubleToI;

    public readonly int $releaseEntry;
    /** @var list<int> */
    public readonly array $adaptorReturns;
    /** @var array<int,int> */
    public readonly array $addresses;
    /** @var array<string,int> */
    public readonly array $functions;

    public function __construct(CodeSpace $space, ZendHeap $heap)
    {
        $this->releaseHandles = new Label();
        $this->releaseActivation = new Label();
        $masm = new HeapAssembler($heap);
        $leave = new Label();
        $jsEntry = $this->generateJSEntry($masm, $leave);
        $unwind = new Label();
        $deoptimizationEntry = $this->generateDeoptimizationEntry($masm, $unwind, $leave);
        $trampoline = $this->generateInterpreterEntryTrampoline($masm, $unwind);
        $doubleToI = $this->generateDoubleToI($masm);
        $unwindException = new Label();
        $masm->bind($unwindException);
        $masm->movl(Register::RAX, DeoptimizeKind::Exception->value);
        $masm->jmp($unwind);
        $heapBuiltins = new HeapBuiltins($masm, $unwindException);
        $heapBuiltins->generate();
        (new ArithmeticBuiltins($masm))->generate();
        (new AllocationBuiltins($masm))->generate();
        $functions = new FunctionBuiltins($masm);
        $functions->generate();
        $releaseEntry = $masm->pcOffset();
        $masm->bind($this->releaseActivation);
        $this->generateReleaseActivation($masm);
        $base = $space->install($masm->code());
        $this->jsEntry = $base + $jsEntry;
        $this->deoptimizationEntry = $base + $deoptimizationEntry;
        $this->interpreterEntryTrampoline = $base + $trampoline;
        $this->doubleToI = $base + $doubleToI;
        $this->releaseEntry = $base + $releaseEntry;
        $toAddress = static fn(int $offset) => $base + $offset;
        $this->adaptorReturns = array_map($toAddress, $masm->adaptorReturns);
        $this->addresses = array_map($toAddress, $masm->offsets);
        $this->functions = array_map($toAddress, $functions->offsets);
    }

    private function generateJSEntry(HeapAssembler $masm, Label $leave): int
    {
        $start = $masm->pcOffset();
        $isUnwound = new Label();
        array_map($masm->pushq(...), self::CALLEE_SAVED);
        $masm->movq(Register::ROOT, Register::RDI);
        foreach ([IsolateData::C_ENTRY_SP, IsolateData::STACK_LIMIT] as $field) {
            $masm->pushq(IsolateData::field($field));
        }
        $this->openHandleScope($masm);
        $masm->movq(IsolateData::field(IsolateData::C_ENTRY_SP), Register::RSP);
        $masm->leaq(Register::RAX, new Operand(Register::RSP, -IsolateData::STACK_SIZE));
        $masm->movq(IsolateData::field(IsolateData::STACK_LIMIT), Register::RAX);
        $masm->xorl(Register::RBP, Register::RBP);
        $this->pushArguments($masm);
        $masm->call(Register::R12);
        $this->storeResult($masm);
        $masm->xorl(Register::RAX, Register::RAX);
        $masm->movq(IsolateData::field(IsolateData::DEOPT_KIND), Register::RAX);
        $masm->bind($leave);
        $masm->movq(Register::RSP, IsolateData::field(IsolateData::C_ENTRY_SP));
        $masm->movq(Register::RAX, IsolateData::field(IsolateData::DEOPT_KIND));
        $masm->testq(Register::RAX, Register::RAX);
        $masm->j(Condition::NotEqual, $isUnwound);
        $masm->call($this->releaseHandles);
        $masm->xorl(Register::RAX, Register::RAX);
        $masm->bind($isUnwound);
        foreach ([IsolateData::STACK_LIMIT, IsolateData::C_ENTRY_SP] as $field) {
            $masm->popq(IsolateData::field($field));
        }
        array_map($masm->popq(...), array_reverse(self::CALLEE_SAVED));
        $masm->ret();

        return $start;
    }

    private function openHandleScope(HeapAssembler $masm): void
    {
        $masm->movq(Register::RCX, IsolateData::field(IsolateData::HANDLE_TOP));
        $masm->movq(Register::RAX, IsolateData::field(IsolateData::HANDLE_BASE));
        $masm->movq(new Operand(Register::RCX), Register::RAX);
        $masm->movq(Register::RAX, IsolateData::field(IsolateData::HANDLE_PRESSURE));
        $masm->movq(new Operand(Register::RCX, IsolateData::WORD), Register::RAX);
        $masm->addq(Register::RCX, ZendLayout::ZVAL_SIZE);
        $masm->movq(IsolateData::field(IsolateData::HANDLE_TOP), Register::RCX);
        $masm->movq(IsolateData::field(IsolateData::HANDLE_BASE), Register::RCX);
    }

    private function pushArguments(HeapAssembler $masm): void
    {
        [$index, $table] = [Register::R14, Register::R8];
        [$loop, $isMissing, $done, $push] = [new Label(), new Label(), new Label(), new Label()];
        $masm->movq(Register::R12, Register::RSI);
        $masm->movl($index, Register::RDX);
        $masm->movq($table, IsolateData::field(IsolateData::ARGUMENTS_ZVAL));
        $masm->movq($table, new Operand($table));
        $masm->cmpl($index, new Operand($table, ZendLayout::ARRAY_USED));
        $masm->j(Condition::AboveEqual, $loop);
        $masm->movl($index, new Operand($table, ZendLayout::ARRAY_USED));
        $masm->bind($loop);
        $masm->subl($index, 1);
        $masm->j(Condition::Negative, $done);
        $masm->cmpl($index, new Operand($table, ZendLayout::ARRAY_USED));
        $masm->j(Condition::AboveEqual, $isMissing);
        $masm->loadElementAddress(Register::RSI, $table, $index);
        $masm->call($masm->zvalToTagged);
        $masm->bind($push);
        $masm->pushq(Register::RAX);
        $masm->jmp($loop);
        $masm->bind($isMissing);
        $masm->movq(Register::RAX, TaggedValue::UNDEFINED);
        $masm->jmp($push);
        $masm->bind($done);
        $masm->movl(Register::RAX, new Operand($table, ZendLayout::ARRAY_USED));
        $masm->subl(Register::RAX, 2);
    }

    private function storeResult(HeapAssembler $masm): void
    {
        $isUncounted = new Label();
        $hasNoOldValue = new Label();
        $masm->movq(Register::R14, Register::RAX);
        $masm->movq(Register::RDI, IsolateData::field(IsolateData::RESULT_ZVAL));
        $masm->movl(Register::RAX, new Operand(Register::RDI, ZendLayout::ZVAL_TYPE));
        $masm->andl(Register::RAX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $hasNoOldValue);
        $masm->callAligned(IsolateData::field(IsolateData::ZVAL_DESTRUCTOR));
        $masm->bind($hasNoOldValue);
        $masm->movq(Register::RAX, Register::R14);
        $masm->movq(Register::RDI, IsolateData::field(IsolateData::RESULT_ZVAL));
        $masm->call($masm->taggedToZval);
        $masm->andl(Register::RCX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $isUncounted);
        $masm->retain(Register::RAX);
        $masm->bind($isUncounted);
    }

    private function generateReleaseActivation(HeapAssembler $masm): void
    {
        array_map($masm->pushq(...), self::CALLEE_SAVED);
        $masm->movq(Register::ROOT, Register::RDI);
        $masm->call($this->releaseHandles);
        array_map($masm->popq(...), array_reverse(self::CALLEE_SAVED));
        $masm->ret();
        $masm->bind($this->releaseHandles);
        [$loop, $isShared, $done] = [new Label(), new Label(), new Label()];
        $masm->subq(Register::RSP, 3 * IsolateData::WORD);
        $masm->bind($loop);
        $masm->movq(Register::RDX, IsolateData::field(IsolateData::HANDLE_TOP));
        $masm->cmpq(Register::RDX, IsolateData::field(IsolateData::HANDLE_BASE));
        $masm->j(Condition::BelowEqual, $done);
        $masm->subq(Register::RDX, ZendLayout::ZVAL_SIZE);
        $masm->movq(IsolateData::field(IsolateData::HANDLE_TOP), Register::RDX);
        $masm->movq(Register::RAX, new Operand(Register::RDX));
        $masm->cmpl(new Operand(Register::RAX, ZendLayout::REFCOUNT), 1);
        $masm->j(Condition::NotEqual, $isShared);
        $masm->movq(new Operand(Register::RSP), Register::RAX);
        $masm->movl(Register::RCX, new Operand(Register::RDX, ZendLayout::ZVAL_TYPE));
        $masm->movl(new Operand(Register::RSP, IsolateData::WORD), Register::RCX);
        $masm->movq(Register::RDI, Register::RSP);
        $masm->callAligned(IsolateData::field(IsolateData::ZVAL_DESTRUCTOR));
        $masm->jmp($loop);
        $masm->bind($isShared);
        $masm->subl(new Operand(Register::RAX, ZendLayout::REFCOUNT), 1);
        $masm->jmp($loop);
        $masm->bind($done);
        $masm->subq(Register::RDX, ZendLayout::ZVAL_SIZE);
        $masm->movq(IsolateData::field(IsolateData::HANDLE_TOP), Register::RDX);
        $masm->movq(Register::RAX, new Operand(Register::RDX));
        $masm->movq(IsolateData::field(IsolateData::HANDLE_BASE), Register::RAX);
        $masm->movq(Register::RAX, new Operand(Register::RDX, IsolateData::WORD));
        $masm->movq(IsolateData::field(IsolateData::HANDLE_PRESSURE), Register::RAX);
        $masm->addq(Register::RSP, 3 * IsolateData::WORD);
        $masm->ret();
    }

    private function generateDeoptimizationEntry(HeapAssembler $masm, Label $unwind, Label $leave): int
    {
        $start = $masm->pcOffset();
        $masm->popq(IsolateData::field(IsolateData::DEOPT_PC));
        foreach (Register::ALLOCATABLE as $register) {
            $masm->movq(IsolateData::field(IsolateData::REGISTERS + $register->value * IsolateData::WORD), $register);
        }
        foreach (DoubleRegister::ALLOCATABLE as $register) {
            $masm->movsd(IsolateData::field(IsolateData::DOUBLE_REGISTERS + $register->value * IsolateData::WORD), $register);
        }
        $masm->movl(Register::RAX, DeoptimizeKind::Eager->value);
        $masm->bind($unwind);
        $masm->movq(IsolateData::field(IsolateData::DEOPT_KIND), Register::RAX);
        $this->copyStack($masm);
        $masm->jmp($leave);

        return $start;
    }

    private function copyStack(HeapAssembler $masm): void
    {
        foreach ([Register::RSP, Register::RBP] as $register) {
            $masm->movq(IsolateData::field(IsolateData::REGISTERS + $register->value * IsolateData::WORD), $register);
        }
        $masm->movq(Register::RSI, Register::RSP);
        $masm->movq(Register::RCX, IsolateData::field(IsolateData::C_ENTRY_SP));
        $masm->subq(Register::RCX, Register::RSP);
        $masm->shrq(Register::RCX, 3);
        $masm->leaq(Register::RDI, IsolateData::field(IsolateData::STACK_COPY));
        $masm->repmovsq();
    }

    private function generateInterpreterEntryTrampoline(HeapAssembler $masm, Label $unwind): int
    {
        $start = $masm->pcOffset();
        $handle = Register::DISPATCH_HANDLE;
        $masm->movq(IsolateData::field(IsolateData::REGISTERS + $handle->value * IsolateData::WORD), $handle);
        $masm->movl(Register::RAX, DeoptimizeKind::InterpreterEntry->value);
        $masm->jmp($unwind);

        return $start;
    }

    private function generateDoubleToI(HeapAssembler $masm): int
    {
        $start = $masm->pcOffset();
        $argument = new Operand(Register::RSP, 4 * IsolateData::WORD);
        $done = new Label();
        $isPositive = new Label();
        $shiftRight = new Label();
        $negateIfNeeded = new Label();
        array_map($masm->pushq(...), [Register::RCX, Register::RBX, Register::RAX]);
        $masm->movq(Register::RBX, $argument);
        $masm->movq(Register::RCX, Register::RBX);
        $masm->shrq(Register::RCX, 52);
        $masm->andl(Register::RCX, 0x7FF);
        $masm->xorl(Register::RAX, Register::RAX);
        $masm->subl(Register::RCX, 1075);
        $masm->j(Condition::Less, $shiftRight);
        $masm->cmpl(Register::RCX, 31);
        $masm->j(Condition::Above, $done);
        $masm->movl(Register::RAX, Register::RBX);
        $masm->shll(Register::RAX);
        $masm->jmp($negateIfNeeded);
        $masm->bind($shiftRight);
        $masm->movsd(DoubleRegister::SCRATCH, $argument);
        $masm->cvttsd2siq(Register::RAX, DoubleRegister::SCRATCH);
        $masm->jmp($done);
        $masm->bind($negateIfNeeded);
        $masm->testq(Register::RBX, Register::RBX);
        $masm->j(Condition::Positive, $isPositive);
        $masm->negl(Register::RAX);
        $masm->bind($isPositive);
        $masm->bind($done);
        $masm->movq($argument, Register::RAX);
        array_map($masm->popq(...), [Register::RAX, Register::RBX, Register::RCX]);
        $masm->ret();

        return $start;
    }
}
