<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Maglev\Ir\CallKnownJSFunction;
use Phpromium\Js\Jit\Maglev\Ir\JumpLoop;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\Phi;
use Phpromium\Js\Jit\Maglev\Ir\UnconditionalControlNode;

final class LiveRangeAndNextUseProcessor
{
    private int $nextId = 1;
    /** @var list<BasicBlock> */
    private array $loops = [];

    public function __construct(private readonly Graph $graph) {}

    public function run(): void
    {
        foreach ($this->graph->blocks as $block) {
            $block->firstId = $this->nextId;
            if ($block->isLoopHeader) {
                $block->loopInfo = new LoopInfo();
                $this->loops[] = $block;
            }
            foreach ([...$block->phis, ...$block->nodes] as $node) {
                $this->process($node);
            }
            $this->process($block->control);
            if ($block->control instanceof UnconditionalControlNode) {
                $this->markInputs($block->control->phiInputs(), $block->control->id);
            }
            if ($block->control instanceof JumpLoop) {
                $this->closeLoop($block->control);
            }
        }
    }

    private function process(NodeBase $node): void
    {
        $node->id = $this->nextId++;
        $node->setValueLocationConstraints();
        if ($node instanceof Phi) {
            return;
        }
        $this->markInputs($node->inputs, $node->id);
        $this->markInputs($node->eagerDeoptInfo->inputs ?? [], $node->id);
        if ($node instanceof CallKnownJSFunction) {
            $this->markInputs($node->lazyDeoptInfo->inputs, $node->id);
            array_last($this->loops)?->loopInfo->recordCall($node->id);
        }
    }

    /** @param array<int,Input> $inputs */
    private function markInputs(array $inputs, int $useId): void
    {
        foreach ($inputs as $input) {
            $this->markUse($input, $useId);
            $loop = array_last($this->loops);
            if ($loop !== null && $input->node->id < $loop->firstId) {
                $loop->loopInfo->recordUse($input->node, $useId, $input->policy !== InputPolicy::Any);
            }
        }
    }

    private function markUse(Input $input, int $useId): void
    {
        $node = $input->node;
        if ($node->lastUse === null) {
            $node->nextUse = $useId;
        } else {
            $node->lastUse->nextUse = $useId;
        }
        $node->lastUse = $input;
        $node->liveRangeEnd = $useId;
        $node->hint ??= $input->fixedRegister;
    }

    private function closeLoop(JumpLoop $jump): void
    {
        $loop = array_pop($this->loops);
        $outer = array_last($this->loops);
        foreach ($loop->loopInfo->usedNodes as $node) {
            $input = new Input($node);
            $this->markUse($input, $jump->id);
            $jump->usedNodeInputs[] = $input;
            if ($outer !== null && $node->id < $outer->firstId) {
                $outer->loopInfo->recordUse($node, $jump->id, false);
            }
        }
        $outer?->loopInfo->absorb($loop->loopInfo, $outer->firstId);
    }
}
