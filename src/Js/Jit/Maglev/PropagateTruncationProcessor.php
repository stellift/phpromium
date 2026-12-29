<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Maglev\Ir\CallKnownJSFunction;
use Phpromium\Js\Jit\Maglev\Ir\ChangeInt32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\ChangeUint32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\Float64Add;
use Phpromium\Js\Jit\Maglev\Ir\Float64Divide;
use Phpromium\Js\Jit\Maglev\Ir\Float64Multiply;
use Phpromium\Js\Jit\Maglev\Ir\Float64Subtract;
use Phpromium\Js\Jit\Maglev\Ir\Int32AddWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseAnd;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseNode;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseNot;
use Phpromium\Js\Jit\Maglev\Ir\Int32Constant;
use Phpromium\Js\Jit\Maglev\Ir\Int32MultiplyWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32ShiftNode;
use Phpromium\Js\Jit\Maglev\Ir\Int32SubtractWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32TruncatableNode;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\TruncateFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\UnconditionalControlNode;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;
use Phpromium\Js\Runtime\Conversions;

final class PropagateTruncationProcessor
{
    /** @var array<int,?Range> */
    private array $exactRanges = [];

    public function __construct(private readonly Graph $graph) {}

    public function run(): void
    {
        foreach (array_reverse($this->graph->blocks) as $block) {
            if ($block->control instanceof UnconditionalControlNode) {
                $this->unsetCanTruncate($block->control->phiInputs());
            }
            $this->process($block->control);
            foreach (array_reverse($block->nodes) as $node) {
                $this->process($node);
            }
        }
    }

    private function process(NodeBase $node): void
    {
        $this->unsetCanTruncate($node->eagerDeoptInfo->inputs ?? []);
        if ($node instanceof CallKnownJSFunction) {
            $this->unsetCanTruncate($node->lazyDeoptInfo->inputs);
        }
        if (!$this->observesOnlyLowBits($node)) {
            $this->unsetCanTruncate($node->inputs);
        }
    }

    private function observesOnlyLowBits(NodeBase $node): bool
    {
        return match (true) {
            $node instanceof Int32BitwiseNode, $node instanceof Int32ShiftNode, $node instanceof Int32BitwiseNot,
            $node instanceof TruncateFloat64ToInt32 => true,
            $node instanceof ChangeInt32ToFloat64 => $node->canTruncateToInt32,
            $node instanceof Float64Divide, $node instanceof Float64Multiply, $node instanceof Int32MultiplyWithOverflow => $this->isMultiplicativeTruncation($node),
            $node instanceof Float64Add, $node instanceof Float64Subtract,
            $node instanceof Int32AddWithOverflow, $node instanceof Int32SubtractWithOverflow => $this->isExactTruncation($node),
            default => false,
        };
    }

    private function isMultiplicativeTruncation(ValueNode $node): bool
    {
        if (!$node instanceof Float64Divide) {
            $this->isExactTruncation($node);
        }

        return false;
    }

    private function isExactTruncation(ValueNode $node): bool
    {
        $node->canTruncateToInt32 = $node->canTruncateToInt32 && $this->mathematicalRange($node)?->isSafeInteger() === true;

        return $node->canTruncateToInt32;
    }

    private function exactRange(ValueNode $node): ?Range
    {
        if (!array_key_exists($node->key, $this->exactRanges)) {
            $range = $this->mathematicalRange($node);
            $this->exactRanges[$node->key] = $range?->isSafeInteger() === true ? $range : $this->rangeOfRepresentation($node);
        }

        return $this->exactRanges[$node->key];
    }

    private function mathematicalRange(ValueNode $node): ?Range
    {
        if ($node instanceof Constant) {
            $value = Conversions::normalize($node->value);

            return is_int($value) ? new Range($value, $value) : null;
        }
        if ($node instanceof ChangeInt32ToFloat64 || $node instanceof ChangeUint32ToFloat64) {
            return $this->exactRange($node->input());
        }
        if ($node instanceof Int32BitwiseAnd) {
            $mask = $node->input(1);

            return $mask instanceof Int32Constant && $mask->value >= 0 ? new Range(0, $mask->value) : Range::int32();
        }
        $isArithmetic = $node instanceof Int32TruncatableNode || $node instanceof Float64Add
            || $node instanceof Float64Subtract || $node instanceof Float64Multiply;
        if (!$isArithmetic) {
            return $this->rangeOfRepresentation($node);
        }
        $left = $this->exactRange($node->input());
        $right = $this->exactRange($node->input(1));
        if ($left === null || $right === null) {
            return null;
        }

        return match ($node::class) {
            Int32AddWithOverflow::class, Float64Add::class => $left->add($right),
            Int32SubtractWithOverflow::class, Float64Subtract::class => $left->subtract($right),
            default => $left->multiply($right),
        };
    }

    private function rangeOfRepresentation(ValueNode $node): ?Range
    {
        return match ($node->representation()) {
            ValueRepresentation::Int32 => Range::int32(),
            ValueRepresentation::Uint32 => Range::uint32(),
            default => null,
        };
    }

    /** @param list<Input> $inputs */
    private function unsetCanTruncate(array $inputs): void
    {
        foreach ($inputs as $input) {
            $input->node->canTruncateToInt32 = false;
        }
    }
}
