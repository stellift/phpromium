<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Deoptimizer\DeoptFrame;
use Phpromium\Js\Jit\Maglev\Ir\ControlNode;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\Phi;
use Phpromium\Js\Jit\Maglev\Ir\UnconditionalControlNode;

final class BasicBlock
{
    /** @var list<Phi> */
    public array $phis = [];
    /** @var list<NodeBase> */
    public array $nodes = [];
    public ControlNode $control;
    /** @var list<BasicBlock> */
    public array $predecessors = [];
    public bool $isLoopHeader = false;
    public ?DeoptFrame $loopEntryFrame = null;
    public ?LoopInfo $loopInfo = null;
    public int $firstId = 0;
    /** @var ?array<int,RegisterMerge> */
    public ?array $registerMerges = null;
    public readonly Label $label;

    public function __construct()
    {
        $this->label = new Label();
    }

    /** @return list<NodeBase> */
    public function splitAt(NodeBase $node): array
    {
        $remaining = array_splice($this->nodes, array_search($node, $this->nodes, true));

        return array_slice($remaining, 1);
    }

    public function replacePredecessor(self $previous, self $replacement): void
    {
        $this->predecessors[array_search($previous, $this->predecessors, true)] = $replacement;
    }

    /** @param list<self> $predecessors */
    public function retainPredecessors(array $predecessors): void
    {
        $retained = array_keys(array_filter($this->predecessors, static fn(self $block) => in_array($block, $predecessors, true)));
        if (count($retained) === count($this->predecessors)) {
            return;
        }
        $this->predecessors = $predecessors;
        foreach ($this->phis as $phi) {
            $phi->inputs = array_map(static fn(int $index) => $phi->inputs[$index], $retained);
        }
        foreach ($predecessors as $index => $predecessor) {
            if ($predecessor->control instanceof UnconditionalControlNode) {
                $predecessor->control->predecessorIndex = $index;
            }
        }
        if (count($predecessors) === 1) {
            $this->eliminatePhis();
        }
    }

    public function eliminatePhis(): void
    {
        foreach ($this->phis as $phi) {
            $phi->input()->recordUseHint($phi->useHints);
            $phi->overwriteWith($phi->input());
        }
        $this->phis = [];
        $this->isLoopHeader = false;
    }
}
