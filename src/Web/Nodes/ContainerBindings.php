<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;

final class ContainerBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $fragment = $this->prototype('DocumentFragment');
        foreach ([$fragment, $this->prototype('Element'), $this->prototype('Document')] as $prototype) {
            $this->installChildren($prototype);
            $this->installQueries($prototype);
        }
        foreach ([$fragment, $this->prototype('Document')] as $prototype) {
            $this->installIdLookup($prototype);
        }
        foreach ([$this->prototype('Element'), $this->prototype('Document')] as $prototype) {
            $this->installLiveQueries($prototype);
        }
        foreach ([$this->prototype('Element'), $this->prototype('CharacterData'), $this->prototype('DocumentType')] as $prototype) {
            $this->installChildMethods($prototype);
        }
        foreach ([$this->prototype('Element'), $this->prototype('CharacterData')] as $prototype) {
            $this->getter($prototype, 'nextElementSibling', fn(JsNode $self) => $this->wrap(self::elementSibling($self->node, 1)));
            $this->getter($prototype, 'previousElementSibling', fn(JsNode $self) => $this->wrap(self::elementSibling($self->node, -1)));
        }
    }

    private static function elementSibling(Node $node, int $direction): ?Node
    {
        do {
            $node = $node->sibling($direction);
        } while ($node !== null && !$node->isElement());

        return $node;
    }

    private function installChildren(JsObject $prototype): void
    {
        $this->getter($prototype, 'children', fn(JsNode $self) => $self->facet('children', fn() => $this->host->wrappers->collection($self->node->elements(...))));
        $this->getter($prototype, 'childElementCount', static fn(JsNode $self) => count($self->node->elements()));
        $this->getter($prototype, 'firstElementChild', fn(JsNode $self) => $this->wrap(array_find($self->node->children, static fn(Node $child) => $child->isElement())));
        $this->getter($prototype, 'lastElementChild', fn(JsNode $self) => $this->wrap(array_find(array_reverse($self->node->children), static fn(Node $child) => $child->isElement())));
        $this->method($prototype, 'append', 0, fn(JsNode $self, array $arguments) => $this->insertAll($self->node, $arguments, null));
        $this->method($prototype, 'prepend', 0, fn(JsNode $self, array $arguments) => $this->insertAll($self->node, $arguments, $self->node->children[0] ?? null));
        $this->method($prototype, 'replaceChildren', 0, fn(JsNode $self, array $arguments) => $this->host->tree->replaceChildren($self->node, $this->toFragment($arguments)));
    }

    /** @param list<mixed> $values */
    private function toFragment(array $values): Node
    {
        if (count($values) === 1) {
            return $values[0] instanceof JsNode ? $values[0]->node : Node::text($this->string($values[0]));
        }
        $fragment = new Node(Node::FRAGMENT);
        foreach ($values as $value) {
            if ($value instanceof JsNode) {
                $this->host->tree->remove($value->node);
            }
            $fragment->append($value instanceof JsNode ? $value->node : Node::text($this->string($value)));
        }

        return $fragment;
    }

    /** @param list<mixed> $values */
    private function insertAll(?Node $parent, array $values, ?Node $reference): void
    {
        if ($parent !== null && $values !== []) {
            $content = $this->toFragment($values);
            $this->host->checkInsertion($parent, $content, null);
            $this->host->tree->insert($parent, $content, $reference);
        }
    }

    private function installChildMethods(JsObject $prototype): void
    {
        $this->method($prototype, 'remove', 0, fn(JsNode $self) => $this->host->tree->remove($self->node));
        $this->method($prototype, 'before', 0, fn(JsNode $self, array $arguments) => $this->insertAll($self->node->parent, $arguments, $self->node));
        $this->method($prototype, 'after', 0, fn(JsNode $self, array $arguments) => $this->insertAll($self->node->parent, $arguments, $self->node->sibling(1)));
        $this->method($prototype, 'replaceWith', 0, function (JsNode $self, array $arguments): void {
            $this->insertAll($self->node->parent, $arguments, $self->node);
            in_array($self, $arguments, true) || $this->host->tree->remove($self->node);
        });
    }

    private function installQueries(JsObject $prototype): void
    {
        $this->method($prototype, 'querySelector', 1, fn(JsNode $self, array $arguments) => $this->wrap($self->node->findDescendant($this->selectorTest($arguments[0] ?? null))));
        $this->method($prototype, 'querySelectorAll', 1, fn(JsNode $self, array $arguments) => $this->host->wrappers->staticList(self::search($self->node, $this->selectorTest($arguments[0] ?? null))));
    }

    private function installIdLookup(JsObject $prototype): void
    {
        $this->method($prototype, 'getElementById', 1, function (JsNode $self, array $arguments): mixed {
            $id = $this->string($arguments[0] ?? null);
            return $this->wrap($id === '' ? null : $self->node->findDescendant(static fn(Node $node) => ($node->attributes['id'] ?? null) === $id));
        });
    }

    private function installLiveQueries(JsObject $prototype): void
    {
        $this->method($prototype, 'getElementsByTagName', 1, function (JsNode $self, array $arguments): JsObject {
            $tag = strtolower($this->string($arguments[0] ?? null));
            return $this->host->wrappers->collection(static fn() => self::search($self->node, static fn(Node $node) => $node->isElement() && ($tag === '*' || strtolower($node->tag) === $tag)));
        });
        $this->method($prototype, 'getElementsByTagNameNS', 2, function (JsNode $self, array $arguments): JsObject {
            $namespace = $this->string($arguments[0] ?? null);
            $tag = $this->string($arguments[1] ?? null);
            return $this->host->wrappers->collection(static fn() => self::search($self->node, static fn(Node $node) => $node->isElement() && ($tag === '*' || $node->tag === $tag) && ($namespace === '*' || $node->namespace === $namespace)));
        });
        $this->method($prototype, 'getElementsByClassName', 1, function (JsNode $self, array $arguments): JsObject {
            $classes = array_flip(preg_split('/\s+/', $this->string($arguments[0] ?? null), -1, PREG_SPLIT_NO_EMPTY));
            return $this->host->wrappers->collection(static fn() => $classes === [] ? [] : self::search($self->node, static fn(Node $node) => isset($node->attributes['class']) && array_diff_key($classes, $node->classes()) === []));
        });
    }
}
