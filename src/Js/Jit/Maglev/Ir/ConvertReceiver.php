<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class ConvertReceiver extends ValueNode
{
    public function __construct(ValueNode $receiver, ValueNode $global)
    {
        parent::__construct($receiver, $global);
    }

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Tagged;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $done = new Label();
        $isMissing = new Label();
        foreach ([TaggedValue::UNDEFINED, TaggedValue::NULL] as $bits) {
            $masm->movq(Register::SCRATCH, $bits);
            $masm->cmpq($this->register(), Register::SCRATCH);
            $masm->j(Condition::Equal, $isMissing);
        }
        $masm->movq($this->resultRegister(), $this->register());
        $masm->jmp($done);
        $masm->bind($isMissing);
        $masm->moveConstant($this->resultRegister(), $this->input(1));
        $masm->bind($done);
    }
}
