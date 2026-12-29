<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\HandleScope;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;
use Phpromium\Js\Jit\Maglev\StackSlot;

final class CreateArguments extends CallNode
{
    public function __construct(private readonly Constant $boilerplate, private readonly int $start, LazyDeoptInfo $lazyDeoptInfo)
    {
        parent::__construct($lazyDeoptInfo);
    }

    public function type(): int
    {
        return NodeType::OBJECT;
    }

    public function isRooted(): bool
    {
        return true;
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        [$loop, $done] = [new Label(), new Label()];
        [$index, $address, $count] = [Register::RAX, Register::RCX, Register::R10];
        $masm->movl($index, new Operand(Register::RBP, HandleScope::FRAME_ARGUMENT_COUNT));
        $masm->xorl($count, $count);
        $masm->bind($loop);
        $masm->subl($index, 1);
        $masm->cmpl($index, $this->start);
        $masm->j(Condition::Less, $done);
        $masm->movl($address, $index);
        $masm->shlq($address, 3);
        $masm->addq($address, Register::RBP);
        $masm->pushq(new Operand($address, StackSlot::argument(0)->offset));
        $masm->addl($count, 1);
        $masm->jmp($loop);
        $masm->bind($done);
        $masm->movl(Register::RSI, $count);
        $masm->movq(Register::RDI, $this->boilerplate->bits());
        $masm->callBuiltin(Builtin::CreateArray);
        $masm->leaq(Register::RSP, new Operand(Register::RBP, -$masm->frameSize));
    }
}
