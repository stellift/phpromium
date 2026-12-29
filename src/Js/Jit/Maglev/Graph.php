<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\Ir\CallKnownJSFunction;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\Float64Constant;
use Phpromium\Js\Jit\Maglev\Ir\HeapConstant;
use Phpromium\Js\Jit\Maglev\Ir\HeapNumberConstant;
use Phpromium\Js\Jit\Maglev\Ir\Int32Constant;
use Phpromium\Js\Jit\Maglev\Ir\RootConstant;
use Phpromium\Js\Jit\Maglev\Ir\SmiConstant;
use Phpromium\Js\Jit\Maglev\Ir\Uint32Constant;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\ScriptFunction;
use SplPriorityQueue;

final class Graph
{
    /** @var list<BasicBlock> */
    public array $blocks = [];
    public int $stackSlots = 0;
    public int $peeledSize = 0;
    public bool $usesHandles = false;
    /** @var SplPriorityQueue<int,MaglevCallSiteInfo> */
    public readonly SplPriorityQueue $inlineableCalls;
    /** @var array<string,Constant> */
    private array $constants = [];

    public function __construct()
    {
        $this->inlineableCalls = new SplPriorityQueue();
    }

    public function removeUnreachableBlocks(): void
    {
        $reachable = [];
        $worklist = [$this->blocks[0]];
        while (($block = array_pop($worklist)) !== null) {
            if (!isset($reachable[spl_object_id($block)])) {
                $reachable[spl_object_id($block)] = true;
                array_push($worklist, ...$block->control->successors());
            }
        }
        $this->blocks = array_values(array_filter($this->blocks, static fn(BasicBlock $block) => isset($reachable[spl_object_id($block)])));
        foreach ($this->blocks as $block) {
            $block->retainPredecessors(array_values(array_filter(
                $block->predecessors,
                static fn(BasicBlock $predecessor) => isset($reachable[spl_object_id($predecessor)])
                    && in_array($block, $predecessor->control->successors(), true),
            )));
        }
        $this->resolveInputs();
    }

    /** @return array<int,ScriptFunction> */
    public function callees(): array
    {
        $callees = [];
        foreach ($this->blocks as $block) {
            foreach ($block->nodes as $node) {
                if ($node instanceof CallKnownJSFunction) {
                    $callees[$node->dispatchHandle] = $node->lazyDeoptInfo->target;
                }
            }
        }

        return $callees;
    }

    /** @return list<mixed> values that the generated code refers to by address */
    public function heapConstants(): array
    {
        return array_values(array_map(static fn(HeapConstant $constant) => $constant->value, array_filter($this->constants, static fn(Constant $constant) => $constant instanceof HeapConstant)));
    }

    public function resolveInputs(): void
    {
        foreach ($this->blocks as $block) {
            foreach ([...$block->phis, ...$block->nodes, $block->control] as $node) {
                foreach ($node->inputs as $input) {
                    $input->node = $input->node->resolve();
                }
            }
        }
    }

    public function smiConstant(int $value): SmiConstant
    {
        return $this->constants["smi$value"] ??= new SmiConstant($value);
    }

    public function int32Constant(int $value): Int32Constant
    {
        return $this->constants["int32$value"] ??= new Int32Constant($value);
    }

    public function float64Constant(float $value): Float64Constant
    {
        return $this->constants['float64' . TaggedValue::doubleToBits($value)] ??= new Float64Constant($value);
    }

    public function uint32Constant(int $value): Uint32Constant
    {
        return $this->constants["uint32$value"] ??= new Uint32Constant($value);
    }

    public function constantAs(Constant $constant, ValueRepresentation $representation): ?Constant
    {
        $value = is_float($constant->value) ? Conversions::normalize($constant->value) : $constant->value;

        return match ($representation) {
            ValueRepresentation::Tagged => $this->constant($value),
            ValueRepresentation::Int32 => TaggedValue::fitsInt32($value) ? $this->int32Constant($value) : null,
            ValueRepresentation::Float64 => is_int($value) || is_float($value) ? $this->float64Constant((float) $value) : null,
            ValueRepresentation::Uint32 => null,
        };
    }

    public function undefined(): RootConstant
    {
        return $this->constant(null);
    }

    public function constant(mixed $value): Constant
    {
        if (TaggedValue::fitsInt32($value)) {
            return $this->smiConstant($value);
        }
        if (is_int($value) || is_float($value)) {
            return $this->constants['number' . TaggedValue::doubleToBits((float) $value)] ??= new HeapNumberConstant((float) $value);
        }
        if (is_string($value) || (is_object($value) && !$value instanceof JsNull && !$value instanceof Hole)) {
            return $this->constants[is_string($value) ? "string$value" : 'object' . spl_object_id($value)] ??= new HeapConstant($value);
        }
        $bits = TaggedValue::encode($value) ?? throw new MaglevBailout('constant has no native representation');

        return $this->constants["root$bits"] ??= new RootConstant($value);
    }
}
