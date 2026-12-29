<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class StyleSnapshot
{
    private const PAINTED = [
        'opacity' => true, 'fill' => true, 'stroke' => true, 'fill-opacity' => true, 'stroke-opacity' => true, 'box-shadow' => true, 'text-shadow' => true,
        'filter' => true, 'color-scheme' => true, 'mix-blend-mode' => true, 'cursor' => true, 'transition' => true, 'outline-style' => true, 'outline-width' => true,
    ];
    private const POSITIONED = ['absolute' => true, 'fixed' => true];

    /** @var list<array{Node,array<string,mixed>,?Node,?Node,?array<string,mixed>}> */
    private readonly array $entries;

    /** @param list<Node> $roots */
    public function __construct(array $roots)
    {
        $entries = [];
        foreach (array_merge(...array_map(static fn(Node $root) => $root->composedDescendants(), $roots)) as $node) {
            if ($node->style !== [] && $node->tag !== Node::TEXT) {
                $entries[] = [$node, $node->style, $node->before, $node->after, $node->placeholderStyle];
            }
        }
        $this->entries = $entries;
    }

    public function compare(): StyleImpact
    {
        $impact = StyleImpact::None;
        foreach ($this->entries as [$node, $style, $before, $after, $placeholder]) {
            $impact = $impact
                ->and(self::impactOf($node, $style, $node->style))
                ->and($node->placeholderStyle === $placeholder ? StyleImpact::None : StyleImpact::Paint)
                ->and($node->before === $before ? StyleImpact::None : self::compareGenerated($before, $node->before))
                ->and($node->after === $after ? StyleImpact::None : self::compareGenerated($after, $node->after));
            if ($impact === StyleImpact::Layout) {
                return $impact;
            }
        }
        $this->keepGeneratedNodes();

        return $impact;
    }

    private function keepGeneratedNodes(): void
    {
        foreach ($this->entries as [$node, , $before, $after]) {
            if ($before !== null) {
                $node->before = self::restyle($before, $node->before);
            }
            if ($after !== null) {
                $node->after = self::restyle($after, $node->after);
            }
        }
    }

    private static function restyle(Node $kept, Node $created): Node
    {
        $kept->style = $created->style;
        $kept->customProperties = $created->customProperties;
        $kept->children[0]->style = $created->children[0]->style;

        return $kept;
    }

    private static function compareGenerated(?Node $old, ?Node $new): StyleImpact
    {
        return $old === null || $new === null || $old->children[0]->text !== $new->children[0]->text
            ? StyleImpact::Layout
            : self::impactOf($new, $old->style, $new->style);
    }

    /**
     * @param array<string,mixed> $old
     * @param array<string,mixed> $new
     */
    private static function impactOf(Node $node, array $old, array $new): StyleImpact
    {
        if ($old === $new) {
            return StyleImpact::None;
        }
        foreach ($new as $property => $value) {
            if (($old[$property] ?? null) !== $value && !self::isPainted($property)) {
                return StyleImpact::Layout;
            }
        }
        foreach (array_diff_key($old, $new) as $property => $_) {
            if (!self::isPainted($property)) {
                return StyleImpact::Layout;
            }
        }
        $changesContainment = self::hasFilter($old) !== self::hasFilter($new);

        return $changesContainment && self::containsPositioned($node) ? StyleImpact::Layout : StyleImpact::Paint;
    }

    private static function isPainted(string $property): bool
    {
        return isset(self::PAINTED[$property]) || str_starts_with($property, 'background-') || str_ends_with($property, 'color') || str_ends_with($property, 'color-scheme');
    }

    /** @param array<string,mixed> $style */
    private static function hasFilter(array $style): bool
    {
        return ($style['filter'] ?? 'none') !== 'none';
    }

    private static function containsPositioned(Node $root): bool
    {
        return array_any($root->composedDescendants(), static fn(Node $node) => $node !== $root && isset(self::POSITIONED[$node->style['position'] ?? '']));
    }
}
