<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;

final class Int32ToNumber extends TaggingConversion
{
    public function type(): int
    {
        return NodeType::SMI;
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->movl(Register::SCRATCH, $this->register());
        $masm->tagScratch($this->resultRegister());
    }
}
