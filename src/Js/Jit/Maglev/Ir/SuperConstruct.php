<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;
use Phpromium\Js\Jit\Maglev\StackSlot;

final class SuperConstruct extends CallNode
{
    public function type(): int
    {
        return NodeType::POINTER;
    }

    public function isRooted(): bool
    {
        return true;
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        [$isSlow, $hasFields, $done] = array_map(static fn() => new Label(), range(0, 2));
        $activeFunction = StackSlot::argument(StackSlot::FUNCTION_INDEX)->operand();
        $receiver = new Operand(Register::RSP, IsolateData::WORD);
        $count = count($this->inputs);
        $masm->rootValues([...$this->inputs, ...$this->lazyDeoptInfo->inputs], $this->rooted);
        foreach (array_reverse($this->inputs) as $input) {
            $masm->push($input->location);
        }
        $masm->pushq(StackSlot::argument(StackSlot::RECEIVER_INDEX)->operand());
        $masm->pushq($activeFunction);
        $masm->movq(Register::RDI, $activeFunction);
        $masm->movq(Register::RSI, $receiver);
        $masm->callBuiltin(Builtin::NewSuperObject);
        $masm->j(Condition::Below, $isSlow);
        $masm->movq($receiver, Register::RAX);
        $masm->movl(Register::RAX, $count);
        $masm->callBuiltin(Builtin::CallConstructor);
        $masm->recordLazyDeopt($this->lazyDeoptInfo);
        $masm->movq(Register::RDI, $receiver);
        $masm->movq(Register::RSI, $activeFunction);
        $masm->callBuiltin(Builtin::SuperConstructResult);
        $masm->j(Condition::Below, $hasFields);
        $masm->addq(Register::RSP, ($count + 2) * IsolateData::WORD);
        $masm->bind($done);
        $masm->defer(function () use ($masm, $isSlow, $hasFields, $done, $activeFunction, $count): void {
            $masm->bind($hasFields);
            $masm->addq(Register::RSP, ($count + 2) * IsolateData::WORD);
            $masm->pushq(Register::RAX);
            $masm->pushq($activeFunction);
            $masm->callRuntime('initializeFields', 2, $this->lazyDeoptInfo);
            $masm->jmp($done);
            $masm->bind($isSlow);
            $masm->movq(Register::SCRATCH, $activeFunction);
            $masm->movq(new Operand(Register::RSP), Register::SCRATCH);
            $masm->callRuntime('superConstruct', $count + 2, $this->lazyDeoptInfo);
            $masm->jmp($done);
        });
    }
}
