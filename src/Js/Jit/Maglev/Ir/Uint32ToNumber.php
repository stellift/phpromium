<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;

final class Uint32ToNumber extends TaggingConversion
{
    public function type(): int
    {
        return NodeType::NUMBER;
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $isLarge = new Label();
        $done = new Label();
        $masm->movl(Register::SCRATCH, $this->register());
        $masm->testl(Register::SCRATCH, Register::SCRATCH);
        $masm->j(Condition::Negative, $isLarge);
        $masm->tagScratch($this->resultRegister());
        $masm->jmp($done);
        $masm->bind($isLarge);
        $masm->cvtqsi2sd(DoubleRegister::SCRATCH, Register::SCRATCH);
        $masm->movqFromDouble($this->resultRegister(), DoubleRegister::SCRATCH);
        $masm->bind($done);
    }
}
