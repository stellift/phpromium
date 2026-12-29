<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;
use Phpromium\Js\Jit\Zend\ZendLayout;

final class LoadTaggedField extends ValueNode
{
    public function __construct(private readonly int $offset, ValueNode $object)
    {
        parent::__construct($object);
    }

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Tagged;
    }

    public function expressionKey(): ?string
    {
        return parent::expressionKey() . " @{$this->offset}";
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $isObject = new Label();
        $done = new Label();
        $target = $this->resultRegister();
        $masm->movq(Register::SCRATCH, $this->register());
        $masm->shlq(Register::SCRATCH, 16);
        $masm->shrq(Register::SCRATCH, 16);
        $masm->movzbl($target, new Operand(Register::SCRATCH, $this->offset + ZendLayout::ZVAL_TYPE));
        $masm->cmpl($target, ZendLayout::TYPE_OBJECT);
        $masm->j(Condition::Equal, $isObject);
        $masm->movq($target, TaggedValue::UNDEFINED);
        $masm->jmp($done);
        $masm->bind($isObject);
        $masm->movq(Register::SCRATCH, new Operand(Register::SCRATCH, $this->offset));
        $masm->movq($target, TaggedValue::OBJECT_TAG);
        $masm->orq($target, Register::SCRATCH);
        $masm->bind($done);
    }
}
