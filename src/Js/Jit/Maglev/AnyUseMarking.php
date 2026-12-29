<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Maglev\Ir\CallKnownJSFunction;
use Phpromium\Js\Jit\Maglev\Ir\InitialValue;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class AnyUseMarking
{
    /** @var array<int,true> */
    private array $used = [];
    /** @var list<NodeBase> */
    private array $worklist = [];

    public function __construct(private readonly Graph $graph) {}

    public function sweepDeadNodes(): void
    {
        foreach ($this->graph->blocks as $block) {
            $this->mark($block->control);
            foreach ($block->nodes as $node) {
                if ($node->isRequiredWhenUnused() || !$node instanceof ValueNode || $node instanceof InitialValue) {
                    $this->mark($node);
                }
            }
        }
        while (($node = array_pop($this->worklist)) !== null) {
            $this->markInputs($node);
        }
        foreach ($this->graph->blocks as $block) {
            $block->phis = array_values(array_filter($block->phis, $this->isUsed(...)));
            $block->nodes = array_values(array_filter($block->nodes, $this->isUsed(...)));
        }
    }

    private function mark(NodeBase $node): void
    {
        if (!$this->isUsed($node)) {
            $this->used[spl_object_id($node)] = true;
            $this->worklist[] = $node;
        }
    }

    private function isUsed(NodeBase $node): bool
    {
        return isset($this->used[spl_object_id($node)]);
    }

    private function markInputs(NodeBase $node): void
    {
        $node->eagerDeoptInfo?->resolveInputs();
        $lazyInputs = [];
        if ($node instanceof CallKnownJSFunction) {
            $node->lazyDeoptInfo->resolveInputs();
            $lazyInputs = $node->lazyDeoptInfo->inputs;
        }
        foreach ([...$node->inputs, ...($node->eagerDeoptInfo->inputs ?? []), ...$lazyInputs] as $input) {
            $this->mark($input->node);
        }
    }
}
