<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Call extends CallNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->rootValues([...$this->inputs, ...$this->lazyDeoptInfo->inputs], $this->rooted);
        foreach (array_reverse($this->inputs) as $input) {
            $masm->push($input->location);
        }
        $masm->movl(Register::RAX, count($this->inputs) - 2);
        $masm->callBuiltin(Builtin::CallFunction);
        $masm->recordLazyDeopt($this->lazyDeoptInfo);
        $masm->addq(Register::RSP, count($this->inputs) * IsolateData::WORD);
    }
}
