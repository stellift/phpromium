<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Float64Modulus extends ValueNode
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Float64;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->useRegister(1);
        $this->temporaries = [Register::RAX];
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $stackTop = new Operand(Register::RSP);
        $partialRemainder = new Label();
        $masm->subq(Register::RSP, IsolateData::WORD);
        foreach ([1, 0] as $index) {
            $masm->movsd($stackTop, $this->doubleRegister($index));
            $masm->fldD($stackTop);
        }
        $masm->bind($partialRemainder);
        $masm->fprem();
        $masm->fnstswAx();
        $masm->sahf();
        $masm->j(Condition::ParityEven, $partialRemainder);
        $masm->fstp(1);
        $masm->fstpD($stackTop);
        $masm->movsd($this->resultDoubleRegister(), $stackTop);
        $masm->addq(Register::RSP, IsolateData::WORD);
    }
}
