<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class MaglevCodeGenerator
{
    private const LOOP_ALIGNMENT = 16;

    private readonly MaglevAssembler $masm;

    public function __construct(private readonly Graph $graph)
    {
        $this->masm = new MaglevAssembler();
    }

    public function assemble(): MaglevAssembler
    {
        $this->emitPrologue();
        foreach ($this->graph->blocks as $index => $block) {
            $this->masm->nextBlock = $this->graph->blocks[$index + 1] ?? null;
            $this->emitBlock($block);
        }
        $this->masm->emitDeferredCode();
        $this->masm->emitDeopts();

        return $this->masm;
    }

    private function emitPrologue(): void
    {
        $this->masm->pushq(Register::RBP);
        $this->masm->movq(Register::RBP, Register::RSP);
        if ($this->graph->stackSlots > 0) {
            $this->masm->subq(Register::RSP, $this->graph->stackSlots * IsolateData::WORD);
        }
    }

    private function emitBlock(BasicBlock $block): void
    {
        if ($block->isLoopHeader) {
            $this->masm->align(self::LOOP_ALIGNMENT);
        }
        $this->masm->bind($block->label);
        foreach ($block->nodes as $node) {
            $node->generateCode($this->masm);
            if ($node instanceof ValueNode && $node->result !== null && $node->spillSlot !== null) {
                $this->masm->move($node->spillSlot, $node->result);
            }
        }
        $block->control->generateCode($this->masm);
    }
}
