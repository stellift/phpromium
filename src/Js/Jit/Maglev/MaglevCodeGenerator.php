<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\HandleScope;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class MaglevCodeGenerator
{
    private const LOOP_ALIGNMENT = 16;

    private readonly MaglevAssembler $masm;

    public function __construct(private readonly Graph $graph, RuntimeMethods $methods)
    {
        $this->masm = new MaglevAssembler($methods);
        $this->masm->releasesHandles = $graph->usesHandles;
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
        $this->masm->frameSize = $this->graph->stackSlots * IsolateData::WORD;
        if ($this->graph->usesHandles) {
            $this->masm->movq(new Operand(Register::RBP, HandleScope::FRAME_ARGUMENT_COUNT), Register::RAX);
            $this->masm->xorl(Register::SCRATCH, Register::SCRATCH);
            $this->masm->movq(new Operand(Register::RBP, HandleScope::FRAME_APPENDABLE), Register::SCRATCH);
            foreach ([HandleScope::FRAME_TOP => IsolateData::HANDLE_TOP, HandleScope::FRAME_PRESSURE => IsolateData::HANDLE_PRESSURE] as $slot => $field) {
                $this->masm->movq(Register::SCRATCH, IsolateData::field($field));
                $this->masm->movq(new Operand(Register::RBP, $slot), Register::SCRATCH);
            }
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
