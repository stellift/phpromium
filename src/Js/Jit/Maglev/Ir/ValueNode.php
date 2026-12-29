<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\Input;
use Phpromium\Js\Jit\Maglev\NodeType;
use Phpromium\Js\Jit\Maglev\ResultPolicy;
use Phpromium\Js\Jit\Maglev\StackSlot;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

abstract class ValueNode extends NodeBase
{
    public ResultPolicy $resultPolicy = ResultPolicy::None;
    public ?Register $fixedResult = null;
    public Register|DoubleRegister|null $result = null;
    public ?StackSlot $spillSlot = null;
    public int $useHints = 0;
    public bool $canTruncateToInt32 = true;
    public ?Register $hint = null;

    public ?int $nextUse = null;
    public ?Input $lastUse = null;
    public int $liveRangeEnd = 0;

    private ?ValueNode $replacement = null;

    abstract public function representation(): ValueRepresentation;

    public function type(): int
    {
        return match ($this->representation()) {
            ValueRepresentation::Tagged => NodeType::UNKNOWN,
            ValueRepresentation::Int32 => NodeType::SMI,
            default => NodeType::NUMBER,
        };
    }

    public function isTagged(): bool
    {
        return $this->representation() === ValueRepresentation::Tagged;
    }

    public function isRooted(): bool
    {
        return false;
    }

    public function usesDoubleRegister(): bool
    {
        return $this->representation() === ValueRepresentation::Float64;
    }

    public function expressionKey(): ?string
    {
        $key = static::class;
        foreach ($this->inputs as $input) {
            $key .= ' ' . $input->node->key;
        }

        return $key;
    }

    public function recordUseHint(int $representation): void
    {
        $this->useHints |= $representation;
    }

    public function overwriteWith(ValueNode $replacement): void
    {
        $this->replacement = $replacement;
    }

    public function resolve(): ValueNode
    {
        return $this->replacement === null ? $this : $this->replacement->resolve();
    }

    protected function defineAsRegister(): void
    {
        $this->resultPolicy = ResultPolicy::MustHaveRegister;
    }

    protected function defineAsFixed(Register $register): void
    {
        $this->resultPolicy = ResultPolicy::FixedRegister;
        $this->fixedResult = $register;
    }

    protected function defineSameAsFirst(): void
    {
        $this->resultPolicy = ResultPolicy::SameAsFirstInput;
    }

    protected function resultRegister(): Register
    {
        return $this->result;
    }

    protected function resultDoubleRegister(): DoubleRegister
    {
        return $this->result;
    }
}
