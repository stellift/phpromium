<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;

final class Float64ToTagged extends TaggingConversion
{
    public function type(): int
    {
        return NodeType::NUMBER;
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $isSmi = new Label();
        $done = new Label();
        $masm->tryFloat64ToInt32($this->doubleRegister(), $isSmi);
        $masm->movqFromDouble($this->resultRegister(), $this->doubleRegister());
        $masm->jmp($done);
        $masm->bind($isSmi);
        $masm->tagScratch($this->resultRegister());
        $masm->bind($done);
    }
}
