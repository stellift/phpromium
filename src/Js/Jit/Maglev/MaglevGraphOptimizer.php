<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Deoptimizer\EagerDeoptInfo;
use Phpromium\Js\Jit\Maglev\Ir\BitcastUint32ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\BranchControlNode;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfFloat64Compare;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfInt32Compare;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfRootConstant;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfToBooleanTrue;
use Phpromium\Js\Jit\Maglev\Ir\ChangeInt32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\ChangeUint32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\CheckedFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\CheckedNumberToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\CheckedSmiUntag;
use Phpromium\Js\Jit\Maglev\Ir\CheckedUint32ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\CheckNotHole;
use Phpromium\Js\Jit\Maglev\Ir\CheckNumber;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\Float64Compare;
use Phpromium\Js\Jit\Maglev\Ir\Int32Compare;
use Phpromium\Js\Jit\Maglev\Ir\Jump;
use Phpromium\Js\Jit\Maglev\Ir\LogicalNot;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\Phi;
use Phpromium\Js\Jit\Maglev\Ir\TaggingConversion;
use Phpromium\Js\Jit\Maglev\Ir\ToBoolean;
use Phpromium\Js\Jit\Maglev\Ir\TruncateFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\UnsafeNumberToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\UnsafeSmiUntag;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class MaglevGraphOptimizer
{
    private readonly MaglevReducer $reducer;
    private KnownNodeAspects $aspects;
    /** @var array<int,KnownNodeAspects> */
    private array $exitAspects = [];
    /** @var list<NodeBase> */
    private array $newNodes = [];

    public function __construct(private readonly Graph $graph)
    {
        $this->reducer = new MaglevReducer($graph);
    }

    public function run(): void
    {
        foreach ($this->graph->blocks as $index => $block) {
            $aspects = $index === 0 ? new KnownNodeAspects() : $this->mergePredecessorAspects($block);
            if ($aspects !== null) {
                $this->aspects = $aspects;
                $this->processBlock($block);
                $this->exitAspects[spl_object_id($block)] = $this->aspects;
            }
        }
        $this->graph->removeUnreachableBlocks();
    }

    private function mergePredecessorAspects(BasicBlock $block): ?KnownNodeAspects
    {
        $merged = null;
        foreach ($block->predecessors as $predecessor) {
            $aspects = $this->exitAspects[spl_object_id($predecessor)] ?? null;
            if ($aspects === null || !in_array($block, $predecessor->control->successors(), true)) {
                continue;
            }
            if ($merged === null) {
                $merged = clone $aspects;
            } else {
                $merged->merge($aspects);
            }
        }

        return $merged;
    }

    private function processBlock(BasicBlock $block): void
    {
        $this->newNodes = [];
        foreach ($block->nodes as $node) {
            $this->unwrapInputs($node);
            $node instanceof ValueNode ? $this->processValueNode($node) : $this->processCheck($node);
        }
        $this->unwrapInputs($block->control);
        while ($block->control instanceof BranchControlNode && $this->reduceBranch($block, $block->control)) {
            continue;
        }
        $block->nodes = $this->newNodes;
    }

    private function unwrapInputs(NodeBase $node): void
    {
        foreach ($node->inputs as $input) {
            $input->node = $input->node->resolve();
        }
    }

    private function processValueNode(ValueNode $node): void
    {
        $replacement = $this->reducer->reduce($node) ?? $this->reduceConversion($node) ?? $this->aspects->findExpression($node);
        if ($replacement !== null) {
            $node->overwriteWith($replacement);
            return;
        }
        $this->newNodes[] = $node;
        $this->aspects->recordExpression($node);
        $this->recordConversion($node);
    }

    private function processCheck(NodeBase $node): void
    {
        $checkedType = match ($node::class) {
            CheckNumber::class => NodeType::NUMBER,
            CheckNotHole::class => NodeType::UNKNOWN & ~NodeType::HOLE,
            default => null,
        };
        if ($checkedType !== null) {
            if (NodeType::is($this->aspects->typeOf($node->input()), $checkedType)) {
                return;
            }
            $this->aspects->narrowType($node->input(), $checkedType);
        }
        $this->newNodes[] = $node;
    }

    private function emit(ValueNode $node): ValueNode
    {
        $equivalent = $this->reducer->reduce($node) ?? $this->aspects->findExpression($node);
        if ($equivalent !== null) {
            return $equivalent;
        }
        $this->aspects->recordExpression($node);

        return $this->newNodes[] = $node;
    }

    private function emitChecked(ValueNode $node, ValueNode $replaced): ValueNode
    {
        $node->eagerDeoptInfo = new EagerDeoptInfo($replaced->eagerDeoptInfo->frame, $node::DEOPTIMIZE_REASON);

        return $this->emit($node);
    }

    private function recordConversion(ValueNode $node): void
    {
        if ($node instanceof CheckedSmiUntag || $node instanceof UnsafeSmiUntag) {
            $this->aspects->int32Alternatives[$node->input()->key] = $node;
            $this->aspects->narrowType($node->input(), NodeType::SMI);
        } elseif ($node instanceof CheckedNumberToFloat64 || $node instanceof UnsafeNumberToFloat64) {
            $this->aspects->float64Alternatives[$node->input()->key] = $node;
            $this->aspects->narrowType($node->input(), NodeType::NUMBER);
        }
    }

    private function reduceConversion(ValueNode $node): ?ValueNode
    {
        return match ($node::class) {
            CheckedSmiUntag::class, UnsafeSmiUntag::class => $this->reduceToInt32($node, $node->input()),
            CheckedNumberToFloat64::class, UnsafeNumberToFloat64::class => $this->reduceToFloat64($node, $node->input()),
            CheckedFloat64ToInt32::class => $node->input() instanceof ChangeInt32ToFloat64 ? $node->input()->input() : null,
            TruncateFloat64ToInt32::class => $this->reduceTruncation($node->input()),
            ToBoolean::class => $node->input() instanceof TaggingConversion ? $this->emit(new ToBoolean($node->input()->input())) : null,
            default => null,
        };
    }

    private function reduceToInt32(ValueNode $node, ValueNode $tagged): ?ValueNode
    {
        if (isset($this->aspects->int32Alternatives[$tagged->key])) {
            return $this->aspects->int32Alternatives[$tagged->key];
        }
        if ($tagged instanceof TaggingConversion) {
            $value = $tagged->input();

            return match ($value->representation()) {
                ValueRepresentation::Int32 => $value,
                ValueRepresentation::Uint32 => $this->emitChecked(new CheckedUint32ToInt32($value), $node),
                default => $this->emitChecked(new CheckedFloat64ToInt32($value), $node),
            };
        }
        $isKnownSmi = !$tagged instanceof Phi && NodeType::is($this->aspects->typeOf($tagged), NodeType::SMI);

        return $isKnownSmi && $node instanceof CheckedSmiUntag ? $this->emit(new UnsafeSmiUntag($tagged)) : null;
    }

    private function reduceToFloat64(ValueNode $node, ValueNode $tagged): ?ValueNode
    {
        if (isset($this->aspects->float64Alternatives[$tagged->key])) {
            return $this->aspects->float64Alternatives[$tagged->key];
        }
        $value = $tagged instanceof TaggingConversion ? $tagged->input() : $this->aspects->int32Alternatives[$tagged->key] ?? null;
        if ($value !== null) {
            return match ($value->representation()) {
                ValueRepresentation::Int32 => $this->emit(new ChangeInt32ToFloat64($value)),
                ValueRepresentation::Uint32 => $this->emit(new ChangeUint32ToFloat64($value)),
                default => $value,
            };
        }
        $isKnownNumber = NodeType::is($this->aspects->typeOf($tagged), NodeType::NUMBER);

        return $isKnownNumber && $node instanceof CheckedNumberToFloat64 ? $this->emit(new UnsafeNumberToFloat64($tagged)) : null;
    }

    private function reduceTruncation(ValueNode $value): ?ValueNode
    {
        return match (true) {
            $value instanceof ChangeInt32ToFloat64 => $value->input(),
            $value instanceof ChangeUint32ToFloat64 => $this->emit(new BitcastUint32ToInt32($value->input())),
            default => null,
        };
    }

    private function reduceBranch(BasicBlock $block, BranchControlNode $branch): bool
    {
        $condition = $this->tryFoldBranch($branch);
        if ($condition !== null) {
            $this->foldBranch($block, $condition ? $branch->ifTrue : $branch->ifFalse);
            return true;
        }
        $value = $branch->input();
        $testsTruth = $branch instanceof BranchIfToBooleanTrue
            || $branch instanceof BranchIfRootConstant && $branch->bits === TaggedValue::TRUE;
        $replacement = match (true) {
            !$testsTruth => null,
            $value instanceof LogicalNot => new BranchIfRootConstant(TaggedValue::TRUE, $value->input()),
            $value instanceof Int32Compare => new BranchIfInt32Compare($value->operation, $value->input(), $value->input(1)),
            $value instanceof Float64Compare => new BranchIfFloat64Compare($value->operation, $value->input(), $value->input(1)),
            $value instanceof ToBoolean, $value instanceof TaggingConversion => new BranchIfToBooleanTrue($value->input()),
            default => null,
        };
        if ($replacement === null) {
            return false;
        }
        [$replacement->ifTrue, $replacement->ifFalse] = $value instanceof LogicalNot
            ? [$branch->ifFalse, $branch->ifTrue]
            : [$branch->ifTrue, $branch->ifFalse];
        $block->control = $replacement;

        return true;
    }

    private function tryFoldBranch(BranchControlNode $branch): ?bool
    {
        $value = $branch->input();

        return match (true) {
            $branch instanceof BranchIfInt32Compare => $this->reducer->tryFoldInt32CompareOperation($branch->operation, $value, $branch->input(1)),
            $branch instanceof BranchIfFloat64Compare => $this->reducer->tryFoldFloat64CompareOperation($branch->operation, $value, $branch->input(1)),
            $branch instanceof BranchIfToBooleanTrue => $this->reducer->tryFoldToBoolean($value),
            $branch instanceof BranchIfRootConstant => $this->tryFoldRootConstantCompare($branch->bits, $value),
            default => $this->tryFoldNullishCheck($value),
        };
    }

    private function tryFoldRootConstantCompare(int $bits, ValueNode $value): ?bool
    {
        if ($value instanceof Constant) {
            return $value->bits() === $bits;
        }
        $type = $bits === TaggedValue::UNDEFINED ? NodeType::NULLISH : NodeType::BOOLEAN;

        return ($this->aspects->typeOf($value) & $type) === 0 ? false : null;
    }

    private function tryFoldNullishCheck(ValueNode $value): ?bool
    {
        $type = $this->aspects->typeOf($value);

        return match (true) {
            ($type & NodeType::NULLISH) === 0 => false,
            NodeType::is($type, NodeType::NULLISH) => true,
            default => null,
        };
    }

    private function foldBranch(BasicBlock $block, BasicBlock $target): void
    {
        $jump = new Jump();
        $jump->target = $target;
        $jump->predecessorIndex = array_search($block, $target->predecessors, true);
        $block->control = $jump;
    }
}
