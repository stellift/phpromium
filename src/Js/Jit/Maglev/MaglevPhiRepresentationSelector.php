<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Deoptimizer\DeoptFrame;
use Phpromium\Js\Jit\Deoptimizer\EagerDeoptInfo;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfToBooleanTrue;
use Phpromium\Js\Jit\Maglev\Ir\ChangeInt32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\ChangeUint32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\CheckedFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\CheckedNumberToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\CheckedSmiUntag;
use Phpromium\Js\Jit\Maglev\Ir\CheckNotHole;
use Phpromium\Js\Jit\Maglev\Ir\CheckNumber;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\Float64ToTagged;
use Phpromium\Js\Jit\Maglev\Ir\InitialValue;
use Phpromium\Js\Jit\Maglev\Ir\Int32ToNumber;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\Phi;
use Phpromium\Js\Jit\Maglev\Ir\TaggingConversion;
use Phpromium\Js\Jit\Maglev\Ir\ToBoolean;
use Phpromium\Js\Jit\Maglev\Ir\TruncateFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\UnsafeNumberToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\UnsafeSmiUntag;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class MaglevPhiRepresentationSelector
{
    private const ACCEPTS_ANY_REPRESENTATION = [ToBoolean::class, BranchIfToBooleanTrue::class];

    /** @var array<int,ValueNode> */
    private array $phiTaggings = [];
    /** @var list<NodeBase> */
    private array $newNodes = [];

    public function __construct(private readonly Graph $graph) {}

    public function run(): void
    {
        $phis = array_merge(...array_map(static fn(BasicBlock $block) => $block->phis, $this->graph->blocks));
        $this->propagateUseHints($phis);
        $this->selectRepresentations($phis);
        array_map($this->processBlock(...), $this->graph->blocks);
        array_map($this->convertInputs(...), $phis);
        $this->graph->resolveInputs();
    }

    /** @param list<Phi> $phis */
    private function propagateUseHints(array $phis): void
    {
        do {
            $hasChanged = false;
            foreach ($phis as $phi) {
                foreach ($phi->inputs as $input) {
                    $node = $input->node->resolve();
                    if ($node instanceof Phi && ($phi->useHints & ~$node->useHints) !== 0) {
                        $node->recordUseHint($phi->useHints);
                        $hasChanged = true;
                    }
                }
            }
        } while ($hasChanged);
    }

    /** @param list<Phi> $phis */
    private function selectRepresentations(array $phis): void
    {
        foreach ($phis as $phi) {
            $phi->representation = $phi->useHints === 0 ? ValueRepresentation::Tagged : ValueRepresentation::Int32;
        }
        do {
            $hasChanged = false;
            foreach ($phis as $phi) {
                $representation = $this->selectRepresentation($phi);
                $hasChanged = $hasChanged || $representation !== $phi->representation;
                $phi->representation = $representation;
            }
        } while ($hasChanged);
    }

    private function selectRepresentation(Phi $phi): ValueRepresentation
    {
        if ($phi->isTagged()) {
            return ValueRepresentation::Tagged;
        }
        $inputs = [];
        foreach ($phi->inputs as $index => $input) {
            $inputs[] = $this->untaggedRepresentation($input->node->resolve(), $phi->block->isLoopHeader && $index === 0);
        }
        $allowsInt32 = $phi->block->isLoopHeader
            || ($phi->useHints & (UseRepresentation::INT32 | UseRepresentation::TRUNCATED_INT32)) !== 0;

        return match (true) {
            in_array(ValueRepresentation::Tagged, $inputs, true) => ValueRepresentation::Tagged,
            in_array(ValueRepresentation::Float64, $inputs, true), !$allowsInt32 => ValueRepresentation::Float64,
            default => $phi->representation,
        };
    }

    private function untaggedRepresentation(ValueNode $input, bool $isLoopEntry): ValueRepresentation
    {
        $representation = match (true) {
            $input instanceof TaggingConversion => $input->input()->resolve()->representation(),
            $input instanceof Phi && !$input->isTagged() => $input->representation(),
            $input instanceof InitialValue && $isLoopEntry => $this->representationOfType($input->observedType),
            default => $this->representationOfType($input->type()),
        };

        return $representation === ValueRepresentation::Uint32 ? ValueRepresentation::Float64 : $representation;
    }

    private function representationOfType(int $type): ValueRepresentation
    {
        return match (true) {
            NodeType::is($type, NodeType::SMI) => ValueRepresentation::Int32,
            NodeType::is($type, NodeType::NUMBER) => ValueRepresentation::Float64,
            default => ValueRepresentation::Tagged,
        };
    }

    private function convertInputs(Phi $phi): void
    {
        foreach ($phi->inputs as $index => $input) {
            $predecessor = $phi->block->predecessors[$index];
            $node = $input->node->resolve();
            if ($phi->isTagged()) {
                $input->node = $node instanceof Phi && !$node->isTagged()
                    ? $predecessor->nodes[] = $this->newTagging($node)
                    : $node;
                continue;
            }
            $node = $node instanceof TaggingConversion ? $node->input()->resolve() : $node;
            $converted = $this->convertInput($node, $phi);
            if ($converted !== $node && !$converted instanceof Constant) {
                $predecessor->nodes[] = $converted;
            }
            $input->node = $converted;
        }
    }

    private function convertInput(ValueNode $node, Phi $phi): ValueNode
    {
        if ($node->representation() === $phi->representation) {
            return $node;
        }
        $isInt32 = $phi->representation === ValueRepresentation::Int32;
        if ($node instanceof Constant) {
            return $isInt32 ? $this->graph->int32Constant($node->value) : $this->graph->float64Constant((float) $node->value);
        }

        return match ($node->representation()) {
            ValueRepresentation::Int32 => new ChangeInt32ToFloat64($node),
            ValueRepresentation::Uint32 => new ChangeUint32ToFloat64($node),
            default => $this->untagSpeculatively($node, $phi, $isInt32),
        };
    }

    private function untagSpeculatively(ValueNode $node, Phi $phi, bool $isInt32): ValueNode
    {
        if (NodeType::is($node->type(), $isInt32 ? NodeType::SMI : NodeType::NUMBER)) {
            return $isInt32 ? new UnsafeSmiUntag($node) : new UnsafeNumberToFloat64($node);
        }
        $untagged = $isInt32 ? new CheckedSmiUntag($node) : new CheckedNumberToFloat64($node);
        $untagged->eagerDeoptInfo = new EagerDeoptInfo($phi->block->loopEntryFrame, $untagged::DEOPTIMIZE_REASON);

        return $untagged;
    }

    private function processBlock(BasicBlock $block): void
    {
        $this->phiTaggings = [];
        $this->newNodes = [];
        foreach ($block->nodes as $node) {
            $node = $this->processNode($node);
            if ($node !== null) {
                $this->newNodes[] = $node;
            }
        }
        $this->updateInputs($block->control);
        $block->nodes = $this->newNodes;
    }

    private function processNode(NodeBase $node): ?NodeBase
    {
        $input = $node->inputs === [] ? null : $node->input();
        if ($node instanceof ValueNode && $input instanceof Phi && !$input->isTagged()) {
            $replacement = $this->replaceUntagging($node, $input);
            if ($replacement !== null) {
                $node->overwriteWith($replacement);
                return $replacement === $input ? null : $replacement;
            }
        }
        if (($node instanceof CheckNumber || $node instanceof CheckNotHole) && !$input->isTagged()) {
            return null;
        }
        $this->updateInputs($node);
        if ($node instanceof TruncateFloat64ToInt32 && $node->input() instanceof ChangeInt32ToFloat64) {
            $node->overwriteWith($node->input()->input()->resolve());
            return null;
        }

        return $node;
    }

    private function replaceUntagging(ValueNode $node, Phi $phi): ?ValueNode
    {
        $isInt32 = $phi->representation === ValueRepresentation::Int32;
        if ($node instanceof CheckedSmiUntag) {
            return $isInt32 ? $phi : $this->checkedFloat64ToInt32($node->eagerDeoptInfo->frame, $phi);
        }
        if ($node instanceof CheckedNumberToFloat64 || $node instanceof UnsafeNumberToFloat64) {
            return $isInt32 ? new ChangeInt32ToFloat64($phi) : $phi;
        }

        return null;
    }

    private function checkedFloat64ToInt32(DeoptFrame $frame, Phi $phi): ValueNode
    {
        $converted = new CheckedFloat64ToInt32($phi);
        $converted->eagerDeoptInfo = new EagerDeoptInfo($frame, $converted::DEOPTIMIZE_REASON);

        return $converted;
    }

    private function updateInputs(NodeBase $node): void
    {
        $expectsTagged = !in_array($node::class, self::ACCEPTS_ANY_REPRESENTATION, true);
        foreach ($node->inputs as $input) {
            $input->node = $expectsTagged && $input->node instanceof Phi && !$input->node->isTagged()
                ? $this->ensurePhiTagged($input->node)
                : $input->node->resolve();
        }
    }

    private function ensurePhiTagged(Phi $phi): ValueNode
    {
        $tagging = $this->phiTaggings[spl_object_id($phi)] ?? null;
        if ($tagging === null) {
            $tagging = $this->phiTaggings[spl_object_id($phi)] = $this->newNodes[] = $this->newTagging($phi);
        }

        return $tagging;
    }

    private function newTagging(Phi $phi): ValueNode
    {
        return $phi->representation === ValueRepresentation::Int32 ? new Int32ToNumber($phi) : new Float64ToTagged($phi);
    }
}
