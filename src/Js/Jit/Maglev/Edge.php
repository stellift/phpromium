<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Maglev\Ir\Jump;
use Phpromium\Js\Jit\Maglev\Ir\UnconditionalControlNode;

final class Edge
{
    private function __construct(
        public readonly BasicBlock $from,
        public readonly InterpreterFrameState $state,
        private readonly ?bool $branch,
    ) {}

    public static function jump(BasicBlock $from, InterpreterFrameState $state): self
    {
        $from->control = new Jump();

        return new self($from, $state, null);
    }

    public static function branch(BasicBlock $from, InterpreterFrameState $state, bool $branch): self
    {
        return new self($from, $state, $branch);
    }

    public function isConditional(): bool
    {
        return $this->branch !== null;
    }

    public function connect(BasicBlock $target): void
    {
        $control = $this->from->control;
        if ($control instanceof UnconditionalControlNode) {
            $control->target = $target;
            $control->predecessorIndex = count($target->predecessors);
        } elseif ($this->branch) {
            $control->ifTrue = $target;
        } else {
            $control->ifFalse = $target;
        }
        $target->predecessors[] = $this->from;
    }
}
