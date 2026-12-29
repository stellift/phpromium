<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use LogicException;
use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\Ir\CallKnownJSFunction;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\ControlNode;
use Phpromium\Js\Jit\Maglev\Ir\GapMove;
use Phpromium\Js\Jit\Maglev\Ir\JumpLoop;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\Phi;
use Phpromium\Js\Jit\Maglev\Ir\UnconditionalControlNode;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;
use UnitEnum;

final class StraightForwardRegisterAllocator
{
    private readonly RegisterFrameState $generalRegisters;
    private readonly RegisterFrameState $doubleRegisters;
    /** @var list<NodeBase> */
    private array $newNodes = [];
    /** @var list<array{StackSlot,int}> */
    private array $freeSlots = [];

    public function __construct(private readonly Graph $graph)
    {
        $this->generalRegisters = new RegisterFrameState(Register::class);
        $this->doubleRegisters = new RegisterFrameState(DoubleRegister::class);
    }

    public function run(): void
    {
        foreach ($this->graph->blocks as $block) {
            $this->newNodes = [];
            $this->restoreRegisters($block);
            array_map($this->allocatePhi(...), $block->phis);
            array_map($this->allocateNode(...), $block->nodes);
            $this->allocateControlNode($block->control);
            $block->nodes = $this->newNodes;
        }
    }

    private function registersFor(ValueNode $node): RegisterFrameState
    {
        return $node->usesDoubleRegister() ? $this->doubleRegisters : $this->generalRegisters;
    }

    private function restoreRegisters(BasicBlock $block): void
    {
        $this->generalRegisters->values = $this->doubleRegisters->values = [];
        foreach ($block->registerMerges ?? [] as $merge) {
            $this->registersFor($merge->node)->set($merge->register, $merge->node);
        }
    }

    private function allocatePhi(Phi $phi): void
    {
        $registers = $this->registersFor($phi);
        $free = $registers->unblockedFree();
        if ($free === []) {
            $this->spill($phi);
            return;
        }
        $preferred = $phi->inputs[0]->location;
        $phi->result = in_array($preferred, $free, true) ? $preferred : $free[0];
        $registers->set($phi->result, $phi);
    }

    private function allocateNode(NodeBase $node): void
    {
        $this->assignInputs($node);
        if ($node instanceof CallKnownJSFunction) {
            $this->spillAndClearRegisters();
        }
        if ($node instanceof ValueNode) {
            $this->allocateResult($node);
        }
        $this->assignDeoptInputs($node->eagerDeoptInfo->inputs ?? []);
        if ($node instanceof CallKnownJSFunction) {
            $this->assignLazyDeoptInputs($node->lazyDeoptInfo->inputs);
        }
        if ($node instanceof ValueNode && $node->nextUse === null) {
            $this->registersFor($node)->freeRegistersUsedBy($node);
        }
        $this->generalRegisters->blocked = $this->doubleRegisters->blocked = [];
        $this->newNodes[] = $node;
    }

    private function allocateControlNode(ControlNode $control): void
    {
        $this->assignInputs($control);
        $this->assignDeoptInputs($control->eagerDeoptInfo->inputs ?? []);
        $this->generalRegisters->blocked = $this->doubleRegisters->blocked = [];
        if ($control instanceof UnconditionalControlNode) {
            $this->allocateJump($control);
            return;
        }
        foreach ($control->successors() as $successor) {
            $this->mergeRegisterValues($successor, 0);
        }
    }

    private function allocateJump(UnconditionalControlNode $jump): void
    {
        $target = $jump->target;
        if ($target->isLoopHeader && $target->registerMerges === null) {
            $this->hoistLoopReloads($target);
            $this->hoistLoopSpills($target);
        }
        $phiInputs = $jump->phiInputs();
        foreach ($phiInputs as $input) {
            $input->location = $this->locationOf($input->node);
        }
        array_map($this->updateUse(...), $phiInputs);
        $this->mergeRegisterValues($target, $jump->predecessorIndex);
        if ($jump instanceof JumpLoop) {
            array_map($this->updateUse(...), $jump->usedNodeInputs);
        }
    }

    private function hoistLoopReloads(BasicBlock $header): void
    {
        foreach ($header->loopInfo->usedNodes as $node) {
            $registers = $this->registersFor($node);
            $free = $registers->unblockedFree();
            $reserved = count(array_filter($header->phis, static fn(Phi $phi) => $phi->usesDoubleRegister() === $node->usesDoubleRegister()));
            if ($header->loopInfo->wantsRegister($node) && $registers->registerOf($node) === null && count($free) > $reserved) {
                $this->newNodes[] = new GapMove($this->loadableLocationOf($node), $free[0]);
                $registers->set($free[0], $node);
            }
        }
    }

    private function hoistLoopSpills(BasicBlock $header): void
    {
        foreach ([$this->generalRegisters, $this->doubleRegisters] as $registers) {
            foreach ($registers->values as $code => $node) {
                if ($node->liveRangeEnd >= $header->firstId && !$header->loopInfo->wantsRegister($node)) {
                    $this->spill($node);
                }
            }
        }
    }

    private function mergeRegisterValues(BasicBlock $target, int $predecessorIndex): void
    {
        if ($target->registerMerges === null) {
            $this->initializeRegisterMerges($target);
        }
        foreach ($target->registerMerges as $index => $merge) {
            if (!$this->hasLocation($merge->node)) {
                unset($target->registerMerges[$index]);
                continue;
            }
            $isInPlace = $this->registersFor($merge->node)->get($merge->register) === $merge->node;
            $merge->operands[$predecessorIndex] = $isInPlace ? $merge->register : $this->locationOf($merge->node);
        }
    }

    private function initializeRegisterMerges(BasicBlock $target): void
    {
        $target->registerMerges = [];
        foreach ([$this->generalRegisters, $this->doubleRegisters] as $registers) {
            foreach ($registers->values as $code => $node) {
                $isLive = $node->liveRangeEnd >= $target->firstId && (!$target->isLoopHeader || $target->loopInfo->wantsRegister($node));
                if ($isLive) {
                    $target->registerMerges[] = new RegisterMerge($registers->register($code), $node);
                }
            }
        }
    }

    private function assignInputs(NodeBase $node): void
    {
        foreach ($node->inputs as $input) {
            if ($input->policy === InputPolicy::FixedRegister) {
                $this->assignFixedInput($input);
            }
        }
        foreach ($node->temporaries as $register) {
            $this->dropRegisterValue($this->generalRegisters, $register);
            $this->generalRegisters->block($register);
        }
        foreach ($node->inputs as $input) {
            if ($input->policy === InputPolicy::MustHaveRegister) {
                $this->assignRegisterInput($input, $node);
            }
        }
        foreach ($node->inputs as $input) {
            if ($input->policy === InputPolicy::Any) {
                $input->location = $input->node instanceof Constant ? $input->node : $this->locationOf($input->node);
            }
        }
        array_map($this->updateUse(...), $node->inputs);
        foreach ($node->inputs as $input) {
            if ($input->isClobbered) {
                $this->dropRegisterValue($this->generalRegisters, $input->location);
            }
        }
    }

    private function assignFixedInput(Input $input): void
    {
        $registers = $this->generalRegisters;
        $register = $input->fixedRegister;
        if ($registers->get($register) !== $input->node) {
            $this->dropRegisterValue($registers, $register);
            $this->newNodes[] = new GapMove($this->locationOf($input->node), $register);
            $registers->set($register, $input->node);
        }
        $registers->block($register);
        $input->location = $register;
    }

    private function assignRegisterInput(Input $input, NodeBase $node): void
    {
        $registers = $this->registersFor($input->node);
        $clobbered = array_column(array_filter($node->inputs, static fn(Input $other) => $other->isClobbered), 'fixedRegister');
        foreach (array_keys($registers->values, $input->node, true) as $code) {
            $register = $registers->register($code);
            if (!in_array($register, $clobbered, true)) {
                $registers->block($register);
                $input->location = $register;
                return;
            }
        }
        $source = $this->locationOf($input->node);
        $register = $this->allocateRegister($registers, $input->node);
        $this->newNodes[] = new GapMove($source, $register);
        $registers->block($register);
        $input->location = $register;
    }

    private function allocateRegister(RegisterFrameState $registers, ValueNode $node): Register|DoubleRegister
    {
        $free = $registers->unblockedFree();
        if ($free === []) {
            $register = $registers->farthestNextUse();
            $this->dropRegisterValue($registers, $register);
        } else {
            $register = in_array($node->hint, $free, true) ? $node->hint : $free[0];
        }
        $registers->set($register, $node);

        return $register;
    }

    private function allocateResult(ValueNode $node): void
    {
        $registers = $this->registersFor($node);
        switch ($node->resultPolicy) {
            case ResultPolicy::None:
                return;
            case ResultPolicy::FixedRegister:
                $node->result = $node->fixedResult;
                break;
            case ResultPolicy::SameAsFirstInput:
                $node->result = $node->inputs[0]->location;
                break;
            case ResultPolicy::MustHaveRegister:
                $this->unblockDeadInputs($node, $registers);
                $node->result = $this->allocateRegister($registers, $node);
                return;
        }
        $this->dropRegisterValue($registers, $node->result);
        $registers->set($node->result, $node);
    }

    private function unblockDeadInputs(ValueNode $node, RegisterFrameState $registers): void
    {
        foreach ($node->inputs as $input) {
            $isDead = $input->node->nextUse === null && $registers === $this->registersFor($input->node);
            if ($isDead && !$input->isClobbered && $input->location instanceof UnitEnum) {
                unset($registers->blocked[$input->location->value]);
            }
        }
    }

    private function dropRegisterValue(RegisterFrameState $registers, Register|DoubleRegister $register): void
    {
        $node = $registers->get($register);
        $registers->free($register);
        if ($node === null || $registers->registerOf($node) !== null || $this->isLoadable($node)) {
            return;
        }
        $free = array_filter($registers->unblockedFree(), static fn(Register|DoubleRegister $candidate) => $candidate !== $register);
        if ($free === []) {
            $this->spill($node);
            return;
        }
        $target = array_first($free);
        $this->newNodes[] = new GapMove($register, $target);
        $registers->set($target, $node);
    }

    private function spillAndClearRegisters(): void
    {
        foreach ([$this->generalRegisters, $this->doubleRegisters] as $registers) {
            array_map($this->spill(...), $registers->values);
            $registers->values = [];
        }
    }

    /** @param array<int,Input> $inputs */
    private function assignDeoptInputs(array $inputs): void
    {
        foreach ($inputs as $input) {
            $input->location = $this->locationOf($input->node);
        }
        array_map($this->updateUse(...), $inputs);
    }

    /** @param array<int,Input> $inputs */
    private function assignLazyDeoptInputs(array $inputs): void
    {
        foreach ($inputs as $input) {
            $this->spill($input->node);
            $input->location = $this->loadableLocationOf($input->node);
        }
        array_map($this->updateUse(...), $inputs);
    }

    private function locationOf(ValueNode $node): Register|DoubleRegister|StackSlot|Constant
    {
        return $this->registersFor($node)->registerOf($node) ?? $this->loadableLocationOf($node);
    }

    private function loadableLocationOf(ValueNode $node): StackSlot|Constant
    {
        return $node instanceof Constant ? $node : $node->spillSlot ?? throw new LogicException('value without a location: ' . $node::class);
    }

    private function hasLocation(ValueNode $node): bool
    {
        return $this->isLoadable($node) || $this->registersFor($node)->registerOf($node) !== null;
    }

    private function isLoadable(ValueNode $node): bool
    {
        return $node instanceof Constant || $node->spillSlot !== null;
    }

    private function updateUse(Input $input): void
    {
        $node = $input->node;
        $node->nextUse = $input->nextUse;
        if ($node->nextUse !== null) {
            return;
        }
        $this->registersFor($node)->freeRegistersUsedBy($node);
        if ($node->spillSlot?->isLocal()) {
            $this->freeSlots[] = [$node->spillSlot, $node->liveRangeEnd];
        }
    }

    private function spill(ValueNode $node): void
    {
        if ($this->isLoadable($node)) {
            return;
        }
        foreach ($this->freeSlots as $index => [$slot, $freedAt]) {
            if ($freedAt < $node->id) {
                unset($this->freeSlots[$index]);
                $node->spillSlot = $slot;
                return;
            }
        }
        $node->spillSlot = StackSlot::local($this->graph->stackSlots++);
    }
}
