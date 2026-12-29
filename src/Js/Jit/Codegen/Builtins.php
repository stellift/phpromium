<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

final class Builtins
{
    private const CALLEE_SAVED = [Register::RBP, Register::RBX, Register::R12, Register::R13, Register::R14, Register::R15];

    public readonly int $jsEntry;
    public readonly int $interpreterEntryTrampoline;
    public readonly int $deoptimizationEntry;
    public readonly int $doubleToI;

    public function __construct(CodeSpace $space)
    {
        $masm = new AssemblerX64();
        $leave = new Label();
        $jsEntry = $this->generateJSEntry($masm, $leave);
        $unwind = new Label();
        $deoptimizationEntry = $this->generateDeoptimizationEntry($masm, $unwind, $leave);
        $trampoline = $this->generateInterpreterEntryTrampoline($masm, $unwind);
        $doubleToI = $this->generateDoubleToI($masm);
        $base = $space->install($masm->code());
        $this->jsEntry = $base + $jsEntry;
        $this->deoptimizationEntry = $base + $deoptimizationEntry;
        $this->interpreterEntryTrampoline = $base + $trampoline;
        $this->doubleToI = $base + $doubleToI;
    }

    private function generateJSEntry(AssemblerX64 $masm, Label $leave): int
    {
        $start = $masm->pcOffset();
        array_map($masm->pushq(...), self::CALLEE_SAVED);
        $masm->movq(Register::ROOT, Register::RDI);
        $masm->movq(IsolateData::field(IsolateData::C_ENTRY_SP), Register::RSP);
        $masm->leaq(Register::RAX, new Operand(Register::RSP, -IsolateData::STACK_SIZE));
        $masm->movq(IsolateData::field(IsolateData::STACK_LIMIT), Register::RAX);
        $masm->xorl(Register::RBP, Register::RBP);
        $masm->movq(IsolateData::field(IsolateData::DEOPT_KIND), Register::RBP);
        $this->pushArguments($masm);
        $masm->call(Register::RSI);
        $masm->bind($leave);
        $masm->movq(Register::RSP, IsolateData::field(IsolateData::C_ENTRY_SP));
        array_map($masm->popq(...), array_reverse(self::CALLEE_SAVED));
        $masm->ret();

        return $start;
    }

    private function pushArguments(AssemblerX64 $masm): void
    {
        $loop = new Label();
        $done = new Label();
        $masm->movq(Register::RAX, Register::RDX);
        $masm->shlq(Register::RAX, 3);
        $masm->addq(Register::RCX, Register::RAX);
        $masm->bind($loop);
        $masm->subl(Register::RDX, 1);
        $masm->j(Condition::Negative, $done);
        $masm->subq(Register::RCX, IsolateData::WORD);
        $masm->pushq(new Operand(Register::RCX));
        $masm->jmp($loop);
        $masm->bind($done);
    }

    private function generateDeoptimizationEntry(AssemblerX64 $masm, Label $unwind, Label $leave): int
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

    private function copyStack(AssemblerX64 $masm): void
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

    private function generateInterpreterEntryTrampoline(AssemblerX64 $masm, Label $unwind): int
    {
        $start = $masm->pcOffset();
        $handle = Register::DISPATCH_HANDLE;
        $masm->movq(IsolateData::field(IsolateData::REGISTERS + $handle->value * IsolateData::WORD), $handle);
        $masm->movl(Register::RAX, DeoptimizeKind::InterpreterEntry->value);
        $masm->jmp($unwind);

        return $start;
    }

    private function generateDoubleToI(AssemblerX64 $masm): int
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
