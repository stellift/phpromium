<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class KnownNodeAspects
{
    /** @var array<int,int> */
    private array $types = [];
    /** @var array<int,ValueNode> */
    public array $int32Alternatives = [];
    /** @var array<int,ValueNode> */
    public array $truncatedAlternatives = [];
    /** @var array<int,ValueNode> */
    public array $float64Alternatives = [];
    /** @var array<int,ValueNode> */
    public array $taggedAlternatives = [];

    /** @var array<string,ValueNode> */
    private array $availableExpressions = [];

    public function findExpression(ValueNode $node): ?ValueNode
    {
        $key = $node->expressionKey();

        return $key === null ? null : $this->availableExpressions[$key] ?? null;
    }

    public function recordExpression(ValueNode $node): void
    {
        $key = $node->expressionKey();
        if ($key !== null) {
            $this->availableExpressions[$key] = $node;
        }
    }

    public function typeOf(ValueNode $node): int
    {
        return $node->type() & ($this->types[$node->key] ?? NodeType::UNKNOWN);
    }

    public function narrowType(ValueNode $node, int $type): void
    {
        $this->types[$node->key] = $this->typeOf($node) & $type;
    }

    public function merge(self $other): void
    {
        foreach (array_keys($this->types) as $key) {
            $this->types[$key] |= $other->types[$key] ?? NodeType::UNKNOWN;
        }
        $isSame = static fn(ValueNode $left, ValueNode $right) => $left === $right ? 0 : $left->key <=> $right->key;
        foreach (['int32Alternatives', 'truncatedAlternatives', 'float64Alternatives', 'taggedAlternatives', 'availableExpressions'] as $kind) {
            $this->$kind = array_uintersect_assoc($this->$kind, $other->$kind, $isSame);
        }
    }
}
