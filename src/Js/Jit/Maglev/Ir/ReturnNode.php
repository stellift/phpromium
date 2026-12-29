<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\HandleScope;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class ReturnNode extends ControlNode
{
    public function setValueLocationConstraints(): void
    {
        $this->useFixed(0, Register::RETURN);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        if ($masm->releasesHandles) {
            $this->releaseHandles($masm);
        }
        $masm->movq(Register::RSP, Register::RBP);
        $masm->popq(Register::RBP);
        $masm->ret();
    }

    private function releaseHandles(MaglevAssembler $masm): void
    {
        $isEmpty = new Label();
        $masm->movq(Register::SCRATCH, new Operand(Register::RBP, HandleScope::FRAME_TOP));
        $masm->cmpq(Register::SCRATCH, IsolateData::field(IsolateData::HANDLE_TOP));
        $masm->j(Condition::Equal, $isEmpty);
        $masm->callBuiltin(Builtin::ReleaseHandles);
        $masm->movq(Register::SCRATCH, new Operand(Register::RBP, HandleScope::FRAME_PRESSURE));
        $masm->movq(IsolateData::field(IsolateData::HANDLE_PRESSURE), Register::SCRATCH);
        $masm->bind($isEmpty);
    }
}
