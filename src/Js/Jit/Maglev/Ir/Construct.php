<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;

final class Construct extends CallNode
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
        [$isSlow, $isObject, $isKnown, $done] = array_map(static fn() => new Label(), range(0, 3));
        $receiver = new Operand(Register::RSP, IsolateData::WORD);
        $count = count($this->inputs) - 1;
        $masm->rootValues([...$this->inputs, ...$this->lazyDeoptInfo->inputs], $this->rooted);
        foreach (array_reverse(array_slice($this->inputs, 1)) as $input) {
            $masm->push($input->location);
        }
        $masm->subq(Register::RSP, IsolateData::WORD);
        $masm->push($this->inputs[0]->location);
        $masm->movq(Register::RDI, new Operand(Register::RSP));
        $masm->callBuiltin(Builtin::FastNewObject);
        $masm->j(Condition::Below, $isSlow);
        $masm->movq($receiver, Register::RAX);
        $masm->movl(Register::RAX, $count);
        $masm->callBuiltin(Builtin::CallConstructor);
        $masm->recordLazyDeopt($this->lazyDeoptInfo);
        $masm->movq(Register::SCRATCH, Register::RAX);
        $masm->shrq(Register::SCRATCH, TaggedValue::TAG_SHIFT);
        $masm->cmpl(Register::SCRATCH, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::Equal, $isObject);
        $masm->movq(Register::RAX, $receiver);
        $masm->bind($isKnown);
        $masm->addq(Register::RSP, ($count + 2) * IsolateData::WORD);
        $masm->bind($done);
        $masm->defer(function () use ($masm, $isSlow, $isObject, $isKnown, $done, $receiver, $count): void {
            $masm->bind($isObject);
            $masm->movq(Register::RDI, $receiver);
            $masm->callBuiltin(Builtin::ConstructResult);
            $masm->jmp($isKnown);
            $masm->bind($isSlow);
            $masm->popq(Register::SCRATCH);
            $masm->movq(new Operand(Register::RSP), Register::SCRATCH);
            $masm->callRuntime('construct', $count + 1, $this->lazyDeoptInfo);
            $masm->jmp($done);
        });
    }
}
