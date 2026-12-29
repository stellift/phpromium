<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\Ir\BitcastUint32ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\CallNode;
use Phpromium\Js\Jit\Maglev\Ir\ChangeInt32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\ChangeUint32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\CheckedFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\CheckedNumberToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\CheckedSmiUntag;
use Phpromium\Js\Jit\Maglev\Ir\CheckedUint32ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\ConvertReceiver;
use Phpromium\Js\Jit\Maglev\Ir\Float64Add;
use Phpromium\Js\Jit\Maglev\Ir\Float64BinaryNode;
use Phpromium\Js\Jit\Maglev\Ir\Float64Compare;
use Phpromium\Js\Jit\Maglev\Ir\Float64Divide;
use Phpromium\Js\Jit\Maglev\Ir\Float64Modulus;
use Phpromium\Js\Jit\Maglev\Ir\Float64Multiply;
use Phpromium\Js\Jit\Maglev\Ir\Float64Negate;
use Phpromium\Js\Jit\Maglev\Ir\Float64Subtract;
use Phpromium\Js\Jit\Maglev\Ir\Float64ToTagged;
use Phpromium\Js\Jit\Maglev\Ir\Int32AddWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseAnd;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseNot;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseOr;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseXor;
use Phpromium\Js\Jit\Maglev\Ir\Int32Compare;
use Phpromium\Js\Jit\Maglev\Ir\Int32Constant;
use Phpromium\Js\Jit\Maglev\Ir\Int32ModulusWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32MultiplyWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32NegateWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32ShiftLeft;
use Phpromium\Js\Jit\Maglev\Ir\Int32ShiftRight;
use Phpromium\Js\Jit\Maglev\Ir\Int32ShiftRightLogical;
use Phpromium\Js\Jit\Maglev\Ir\Int32SubtractWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32ToNumber;
use Phpromium\Js\Jit\Maglev\Ir\Int32TruncatableNode;
use Phpromium\Js\Jit\Maglev\Ir\LogicalNot;
use Phpromium\Js\Jit\Maglev\Ir\ToBoolean;
use Phpromium\Js\Jit\Maglev\Ir\TruncateFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\Uint32ToNumber;
use Phpromium\Js\Jit\Maglev\Ir\UnsafeNumberToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\UnsafeSmiUntag;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;
use Phpromium\Js\Runtime\Conversions;

final class MaglevReducer
{
    private const COMMUTATIVE = [
        Int32AddWithOverflow::class, Int32MultiplyWithOverflow::class, Int32BitwiseAnd::class, Int32BitwiseOr::class,
        Int32BitwiseXor::class, Float64Add::class, Float64Multiply::class,
    ];
    private const INT32_IDENTITY = [
        Int32AddWithOverflow::class => 0, Int32SubtractWithOverflow::class => 0, Int32MultiplyWithOverflow::class => 1,
    ];
    private const BITWISE_IDENTITY = [
        Int32BitwiseAnd::class => -1, Int32BitwiseOr::class => 0, Int32BitwiseXor::class => 0,
        Int32ShiftLeft::class => 0, Int32ShiftRight::class => 0,
    ];
    private const FLOAT64_IDENTITY = [
        Float64Add::class => -0.0, Float64Subtract::class => 0.0, Float64Multiply::class => 1.0, Float64Divide::class => 1.0,
    ];
    private const SHIFT_MASK = 31;

    public function __construct(private readonly Graph $graph) {}

    public static function isBitwiseIdentity(ValueNode $node): bool
    {
        $right = $node->inputs[1]->node ?? null;

        return $right instanceof Int32Constant && $right->value === (self::BITWISE_IDENTITY[$node::class] ?? null);
    }

    public function reduce(ValueNode $node): ?ValueNode
    {
        $this->canonicalizeCommutative($node);

        return match (true) {
            $node instanceof Int32Compare => $this->booleanConstant($this->tryFoldInt32CompareOperation($node->operation, $node->input(), $node->input(1))),
            $node instanceof Float64Compare => $this->booleanConstant($this->tryFoldFloat64CompareOperation($node->operation, $node->input(), $node->input(1))),
            $node instanceof LogicalNot => $this->tryFoldLogicalNot($node->input()),
            $node instanceof ToBoolean => $this->booleanConstant($this->tryFoldToBoolean($node->input())),
            $node->inputs === [], $node instanceof CallNode, $node instanceof ConvertReceiver, $node instanceof Float64Modulus => null,
            count($node->inputs) === 1 => $this->tryFoldUnaryOperation($node, $node->input()),
            $node instanceof Float64BinaryNode => $this->tryFoldFloat64BinaryOperation($node::class, $node->input(), $node->input(1)),
            default => $this->tryFoldInt32BinaryOperation($node, $node->input(), $node->input(1)),
        };
    }

    public function tryFoldInt32CompareOperation(Operation $operation, ValueNode $left, ValueNode $right): ?bool
    {
        if ($left === $right) {
            return in_array($operation, [Operation::Equal, Operation::LessThanOrEqual, Operation::GreaterThanOrEqual], true);
        }

        return $this->tryFoldFloat64CompareOperation($operation, $left, $right);
    }

    public function tryFoldFloat64CompareOperation(Operation $operation, ValueNode $left, ValueNode $right): ?bool
    {
        return $left instanceof Constant && $right instanceof Constant
            ? $operation->evaluate((float) $left->value, (float) $right->value)
            : null;
    }

    public function tryFoldToBoolean(ValueNode $value): ?bool
    {
        return $value instanceof Constant ? Conversions::truthy($value->value) : null;
    }

    private function canonicalizeCommutative(ValueNode $node): void
    {
        if (in_array($node::class, self::COMMUTATIVE, true) && $node->input() instanceof Constant) {
            $node->inputs = array_reverse($node->inputs);
        }
    }

    private function booleanConstant(?bool $value): ?Constant
    {
        return $value === null ? null : $this->graph->constant($value);
    }

    private function tryFoldLogicalNot(ValueNode $value): ?ValueNode
    {
        return match (true) {
            $value instanceof Constant => $this->graph->constant(!$value->value),
            $value instanceof LogicalNot => $value->input(),
            default => null,
        };
    }

    private function tryFoldUnaryOperation(ValueNode $node, ValueNode $input): ?ValueNode
    {
        if (!$input instanceof Constant) {
            return null;
        }
        $value = $input->value;

        return match ($node::class) {
            Int32BitwiseNot::class => $this->graph->int32Constant(~$value),
            Int32NegateWithOverflow::class => $value !== 0 && TaggedValue::fitsInt32(-$value) ? $this->graph->int32Constant(-$value) : null,
            Float64Negate::class => $this->graph->float64Constant(-$value),
            TruncateFloat64ToInt32::class, BitcastUint32ToInt32::class => $this->graph->int32Constant(Conversions::toInt32($value)),
            CheckedSmiUntag::class, UnsafeSmiUntag::class, CheckedFloat64ToInt32::class, CheckedUint32ToInt32::class,
            CheckedNumberToFloat64::class, UnsafeNumberToFloat64::class, ChangeInt32ToFloat64::class, ChangeUint32ToFloat64::class,
            Int32ToNumber::class, Uint32ToNumber::class, Float64ToTagged::class => $this->graph->constantAs($input, $node->representation()),
            default => null,
        };
    }

    private function tryFoldInt32BinaryOperation(ValueNode $node, ValueNode $left, ValueNode $right): ?ValueNode
    {
        if (!$right instanceof Constant) {
            return null;
        }
        if ($left instanceof Constant) {
            return $this->foldInt32Constants($node, $left->value, $right->value);
        }
        $isIdentity = $right->value === (self::INT32_IDENTITY[$node::class] ?? null)
            || self::isBitwiseIdentity($node) && !$left instanceof Int32TruncatableNode;

        return $isIdentity ? $left : null;
    }

    private function foldInt32Constants(ValueNode $node, int $left, int $right): ?Constant
    {
        $value = match ($node::class) {
            Int32AddWithOverflow::class => $left + $right,
            Int32SubtractWithOverflow::class => $left - $right,
            Int32MultiplyWithOverflow::class => $left * $right === 0 && ($left < 0 || $right < 0) ? null : $left * $right,
            Int32ModulusWithOverflow::class => $right === 0 || ($left < 0 && $left % $right === 0) ? null : $left % $right,
            Int32BitwiseAnd::class => $left & $right,
            Int32BitwiseOr::class => $left | $right,
            Int32BitwiseXor::class => $left ^ $right,
            Int32ShiftLeft::class => TaggedValue::signExtend($left << ($right & self::SHIFT_MASK) & 0xFFFF_FFFF),
            Int32ShiftRight::class => $left >> ($right & self::SHIFT_MASK),
            Int32ShiftRightLogical::class => ($left & 0xFFFF_FFFF) >> ($right & self::SHIFT_MASK),
            default => null,
        };
        if ($node instanceof Int32ShiftRightLogical) {
            return $this->graph->uint32Constant($value);
        }

        return TaggedValue::fitsInt32($value) ? $this->graph->int32Constant($value) : null;
    }

    /** @param class-string<Float64BinaryNode> $operation */
    private function tryFoldFloat64BinaryOperation(string $operation, ValueNode $left, ValueNode $right): ?ValueNode
    {
        if (!$right instanceof Constant) {
            return null;
        }
        if (!$left instanceof Constant) {
            $identity = self::FLOAT64_IDENTITY[$operation] ?? null;

            return $identity !== null && $right === $this->graph->float64Constant($identity) ? $left : null;
        }

        return match ($operation) {
            Float64Add::class => $this->graph->float64Constant($left->value + $right->value),
            Float64Subtract::class => $this->graph->float64Constant($left->value - $right->value),
            Float64Multiply::class => $this->graph->float64Constant($left->value * $right->value),
            Float64Divide::class => $this->graph->float64Constant(fdiv($left->value, $right->value)),
            default => null,
        };
    }
}
