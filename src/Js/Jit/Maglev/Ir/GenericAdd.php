<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;

final class GenericAdd extends CallBuiltin
{
    public function __construct(LazyDeoptInfo $lazyDeoptInfo, ValueNode $left, ValueNode $right)
    {
        parent::__construct(Builtin::Add, 'add', NodeType::UNKNOWN, $lazyDeoptInfo, $left, $right);
    }

    protected function prepare(MaglevAssembler $masm): void
    {
        $isShared = new Label();
        $masm->xorl(Register::RDX, Register::RDX);
        if (!$this->input() instanceof Phi || !NodeType::mayBe($this->input()->type(), NodeType::STRING)) {
            return;
        }
        foreach ($this->lazyDeoptInfo->inputs as $input) {
            if ($input->node->isTagged() && !$input->node instanceof Constant && NodeType::mayBe($input->node->type(), NodeType::STRING)) {
                $masm->move(Register::SCRATCH, $input->location);
                $masm->cmpq(Register::SCRATCH, Register::RDI);
                $masm->j(Condition::Equal, $isShared);
            }
        }
        $masm->addl(Register::RDX, 1);
        $masm->bind($isShared);
    }
}
