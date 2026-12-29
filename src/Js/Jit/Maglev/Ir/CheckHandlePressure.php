<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\HandleScope;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class CheckHandlePressure extends NodeBase
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::HandleScopeFull;

    public function setValueLocationConstraints(): void {}

    public function generateCode(MaglevAssembler $masm): void
    {
        [$isFull, $done] = [new Label(), new Label()];
        $masm->movq(Register::SCRATCH, new Operand(Register::RBP, HandleScope::FRAME_PRESSURE));
        $masm->addq(Register::SCRATCH, HandleScope::FRAME_LIMIT);
        $masm->cmpq(Register::SCRATCH, IsolateData::field(IsolateData::HANDLE_PRESSURE));
        $masm->j(Condition::Less, $isFull);
        $masm->bind($done);
        $masm->defer(function () use ($masm, $isFull, $done): void {
            $masm->bind($isFull);
            $masm->compactHandles($this->eagerDeoptInfo->inputs);
            $masm->cmpq(IsolateData::field(IsolateData::HANDLE_PRESSURE), HandleScope::MAX_PRESSURE);
            $masm->emitEagerDeoptIf(Condition::Greater, $this);
            $masm->jmp($done);
        });
    }
}
