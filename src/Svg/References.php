<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Dom\Node;

final class References
{
    /** @var ?array<string,Node> */
    private ?array $nodes = null;

    public function __construct(private readonly Node $svg) {}

    public function find(string $id): ?Node
    {
        return $this->nodes($id)[$id] ?? null;
    }

    public function target(Node $node): ?Node
    {
        $reference = trim($node->attribute('href') ?? $node->attribute('xlink:href') ?? '');

        return str_starts_with($reference, '#') ? $this->find(substr($reference, 1)) : null;
    }

    /** @return array<string,Node> */
    private function nodes(string $id): array
    {
        if ($this->nodes === null) {
            $this->nodes = [];
            $this->collect($this->svg);
        }
        if (!isset($this->nodes[$id])) {
            $root = $this->svg;
            while ($root->parent !== null) {
                $root = $root->parent;
            }
            $this->collect($root);
        }

        return $this->nodes;
    }

    private function collect(Node $root): void
    {
        foreach ($root->descendants() as $node) {
            $id = $node->attribute('id');
            if ($id !== null) {
                $this->nodes[$id] ??= $node;
            }
        }
    }
}
