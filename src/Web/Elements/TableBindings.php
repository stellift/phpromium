<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class TableBindings extends Bindings
{
    private const SECTIONS = ['tHead' => 'thead', 'tFoot' => 'tfoot', 'caption' => 'caption'];
    private const CELLS = ['td', 'th'];

    public function install(JsObject $global): void
    {
        $table = $this->prototype('HTMLTableElement');
        $section = $this->prototype('HTMLTableSectionElement');
        $row = $this->prototype('HTMLTableRowElement');
        $this->collection($table, 'rows', self::tableRows(...));
        $this->collection($table, 'tBodies', static fn(Node $node) => self::childrenTagged($node, ['tbody']));
        $this->collection($section, 'rows', static fn(Node $node) => self::childrenTagged($node, ['tr']));
        $this->collection($row, 'cells', static fn(Node $node) => self::childrenTagged($node, self::CELLS));
        $this->installInsertion($table, 'Row', 'tr', self::tableRows(...));
        $this->installInsertion($section, 'Row', 'tr', static fn(Node $node) => self::childrenTagged($node, ['tr']));
        $this->installInsertion($row, 'Cell', 'td', static fn(Node $node) => self::childrenTagged($node, self::CELLS));
        foreach (self::SECTIONS as $property => $tag) {
            $this->installSection($table, $property, $tag);
        }
        $this->method($table, 'createTBody', 0, function (JsNode $self): JsNode {
            $body = new Node('tbody');
            $last = array_last(self::childrenTagged($self->node, ['tbody']));
            $this->host->tree->insert($self->node, $body, $last === null ? null : self::following($last));
            return $this->wrap($body);
        });
        $this->getter($row, 'rowIndex', static fn(JsNode $self) => self::position($self->node, self::tableRows($self->node->closest('table') ?? $self->node)));
        $this->getter($row, 'sectionRowIndex', static fn(JsNode $self) => self::position($self->node, self::childrenTagged($self->node->parent ?? $self->node, ['tr'])));
        $this->getter($this->prototype('HTMLTableCellElement'), 'cellIndex', static fn(JsNode $self) => self::position($self->node, self::childrenTagged($self->node->parent ?? $self->node, self::CELLS)));
    }

    /** @param Closure(Node): list<Node> $source */
    private function collection(JsObject $prototype, string $name, Closure $source): void
    {
        $this->getter($prototype, $name, fn(JsNode $self) => $self->facet($name, fn() => $this->host->wrappers->collection(static fn() => $source($self->node))));
    }

    /** @param Closure(Node): list<Node> $siblings */
    private function installInsertion(JsObject $prototype, string $kind, string $tag, Closure $siblings): void
    {
        $this->method($prototype, "insert$kind", 0, function (JsNode $self, array $arguments) use ($tag, $siblings): JsNode {
            $existing = $siblings($self->node);
            $index = $this->checkedIndex($arguments[0] ?? -1, count($existing));
            $created = new Node($tag);
            $following = $existing[$index] ?? null;
            $parent = $following->parent ?? array_last($existing)?->parent ?? $this->container($self->node);
            $this->host->tree->insert($parent, $created, $following);
            return $this->wrap($created);
        });
        $this->method($prototype, "delete$kind", 1, function (JsNode $self, array $arguments) use ($siblings): void {
            $existing = $siblings($self->node);
            $target = $existing[$this->checkedIndex($arguments[0] ?? null, count($existing) - 1)] ?? null;
            $target === null || $this->host->tree->remove($target);
        });
    }

    private function checkedIndex(mixed $value, int $last): int
    {
        $index = $this->integer($value);
        if ($index < -1 || $index > max(0, $last)) {
            $this->host->exceptions->throw('IndexSizeError', "The index provided ($index) is outside the allowed range.");
        }

        return $index === -1 ? $last : $index;
    }

    private function container(Node $node): Node
    {
        if ($node->tag !== 'table') {
            return $node;
        }
        $body = array_last(self::childrenTagged($node, ['tbody']));
        if ($body === null) {
            $body = new Node('tbody');
            $this->host->tree->insert($node, $body, null);
        }

        return $body;
    }

    private function installSection(JsObject $prototype, string $property, string $tag): void
    {
        $find = static fn(Node $table) => self::childrenTagged($table, [$tag])[0] ?? null;
        $place = function (Node $table, Node $section) use ($property): void {
            $before = match ($property) {
                'caption' => $table->children[0] ?? null,
                'tHead' => array_find($table->children, static fn(Node $child) => $child->isElement() && !in_array($child->tag, ['caption', 'colgroup'], true)),
                default => null,
            };
            $this->host->tree->insert($table, $section, $before);
        };
        $remove = function (Node $table) use ($find): void {
            $current = $find($table);
            $current === null || $this->host->tree->remove($current);
        };
        $this->getter($prototype, $property, fn(JsNode $self) => $this->wrap($find($self->node)), function (JsNode $self, mixed $value) use ($place, $remove): void {
            $remove($self->node);
            $value === JsNull::Null || $place($self->node, $this->requireNode($value));
        });
        $name = ucfirst($property);
        $this->method($prototype, "create$name", 0, function (JsNode $self) use ($find, $place, $tag): JsNode {
            $section = $find($self->node);
            if ($section === null) {
                $section = new Node($tag);
                $place($self->node, $section);
            }
            return $this->wrap($section);
        });
        $this->method($prototype, "delete$name", 0, static fn(JsNode $self) => $remove($self->node));
    }

    /** @return list<Node> */
    private static function tableRows(Node $table): array
    {
        $direct = [];
        foreach (['thead', 'tbody', 'tfoot'] as $tag) {
            foreach ($table->children as $child) {
                if ($child->tag === $tag) {
                    array_push($direct, ...self::childrenTagged($child, ['tr']));
                } elseif ($tag === 'tbody' && $child->tag === 'tr') {
                    $direct[] = $child;
                }
            }
        }

        return $direct;
    }

    /**
     * @param list<string> $tags
     * @return list<Node>
     */
    private static function childrenTagged(Node $node, array $tags): array
    {
        return array_values(array_filter($node->children, static fn(Node $child) => in_array($child->tag, $tags, true)));
    }

    private static function following(Node $node): ?Node
    {
        $siblings = $node->parent->children;

        return $siblings[array_search($node, $siblings, true) + 1] ?? null;
    }

    /** @param list<Node> $nodes */
    private static function position(Node $node, array $nodes): int
    {
        $index = array_search($node, $nodes, true);

        return $index === false ? -1 : $index;
    }
}
