<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\Ir\BitcastUint32ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\ChangeInt32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\ChangeUint32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\Float64Add;
use Phpromium\Js\Jit\Maglev\Ir\Float64BinaryNode;
use Phpromium\Js\Jit\Maglev\Ir\Float64Constant;
use Phpromium\Js\Jit\Maglev\Ir\Float64Divide;
use Phpromium\Js\Jit\Maglev\Ir\Float64Multiply;
use Phpromium\Js\Jit\Maglev\Ir\Float64Subtract;
use Phpromium\Js\Jit\Maglev\Ir\Int32Add;
use Phpromium\Js\Jit\Maglev\Ir\Int32AddWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32Divide;
use Phpromium\Js\Jit\Maglev\Ir\Int32Multiply;
use Phpromium\Js\Jit\Maglev\Ir\Int32MultiplyWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32Subtract;
use Phpromium\Js\Jit\Maglev\Ir\Int32SubtractWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\TruncateFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;
use Phpromium\Js\Runtime\Conversions;

final class TruncationProcessor
{
    private const INT32_OPERATIONS = [
        Int32AddWithOverflow::class => Int32Add::class, Float64Add::class => Int32Add::class,
        Int32SubtractWithOverflow::class => Int32Subtract::class, Float64Subtract::class => Int32Subtract::class,
        Int32MultiplyWithOverflow::class => Int32Multiply::class, Float64Multiply::class => Int32Multiply::class,
        Float64Divide::class => Int32Divide::class,
    ];

    /** @var list<NodeBase> */
    private array $newNodes = [];

    public function __construct(private readonly Graph $graph) {}

    public function run(): void
    {
        foreach ($this->graph->blocks as $block) {
            $this->newNodes = [];
            foreach ($block->nodes as $node) {
                $this->processNode($node);
            }
            $block->nodes = $this->newNodes;
        }
        $this->graph->resolveInputs();
    }

    private function processNode(NodeBase $node): void
    {
        foreach ($node->inputs as $input) {
            $input->node = $input->node->resolve();
        }
        $replacement = $node instanceof ValueNode ? $this->replacementOf($node) : null;
        if ($replacement !== null) {
            $node->overwriteWith($replacement);
            return;
        }
        if ($node instanceof Float64BinaryNode || $node instanceof TruncateFloat64ToInt32) {
            $this->convertInputsToFloat64($node);
        }
        $this->newNodes[] = $node;
    }

    private function replacementOf(ValueNode $node): ?ValueNode
    {
        if (MaglevReducer::isBitwiseIdentity($node)) {
            return $node->input();
        }
        if ($node instanceof TruncateFloat64ToInt32) {
            return $this->truncatedInput($node->input());
        }
        $operation = self::INT32_OPERATIONS[$node::class] ?? null;
        if ($operation === null || !$node->canTruncateToInt32) {
            return null;
        }
        $left = $this->truncatedInput($node->input());
        $right = $this->truncatedInput($node->input(1));
        if ($left === null || $right === null || ($node instanceof Float64Divide && !$this->hasInt32Operands($node))) {
            return null;
        }

        return $this->newNodes[] = new $operation($left, $right);
    }

    private function truncatedInput(ValueNode $input): ?ValueNode
    {
        return match (true) {
            $input->representation() === ValueRepresentation::Int32 => $input,
            $input instanceof ChangeInt32ToFloat64 => $input->input(),
            $input instanceof ChangeUint32ToFloat64 => $this->newNodes[] = new BitcastUint32ToInt32($input->input()),
            $input instanceof Float64Constant && is_int(Conversions::normalize($input->value)) => $this->graph->int32Constant(Conversions::toInt32($input->value)),
            default => null,
        };
    }

    private function hasInt32Operands(Float64Divide $division): bool
    {
        return array_all(
            $division->inputs,
            static fn(Input $input) => $input->node instanceof ChangeInt32ToFloat64
                || $input->node instanceof Float64Constant && TaggedValue::fitsInt32(Conversions::normalize($input->node->value)),
        );
    }

    private function convertInputsToFloat64(ValueNode $node): void
    {
        foreach ($node->inputs as $input) {
            if ($input->node->representation() === ValueRepresentation::Int32) {
                $input->node = $this->newNodes[] = new ChangeInt32ToFloat64($input->node);
            }
        }
    }
}
