<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;

final class NodeBindings extends Bindings
{
    private const NODE_TYPES = [Node::TEXT => 3, Node::COMMENT => 8, Node::DOCUMENT => 9, Node::DOCTYPE => 10, Node::FRAGMENT => 11, Node::SHADOW_ROOT => 11];
    private const CONSTANTS = [
        'ELEMENT_NODE' => 1, 'ATTRIBUTE_NODE' => 2, 'TEXT_NODE' => 3, 'CDATA_SECTION_NODE' => 4, 'PROCESSING_INSTRUCTION_NODE' => 7, 'COMMENT_NODE' => 8,
        'DOCUMENT_NODE' => 9, 'DOCUMENT_TYPE_NODE' => 10, 'DOCUMENT_FRAGMENT_NODE' => 11, 'DOCUMENT_POSITION_DISCONNECTED' => 1,
        'DOCUMENT_POSITION_PRECEDING' => 2, 'DOCUMENT_POSITION_FOLLOWING' => 4, 'DOCUMENT_POSITION_CONTAINS' => 8,
        'DOCUMENT_POSITION_CONTAINED_BY' => 16, 'DOCUMENT_POSITION_IMPLEMENTATION_SPECIFIC' => 32,
    ];

    public function install(JsObject $global): void
    {
        $prototype = $this->interface('Node', 'EventTarget');
        $this->interface('DocumentFragment', 'Node', fn() => $this->wrap(new Node(Node::FRAGMENT)));
        $this->interface('ShadowRoot', 'DocumentFragment');
        $this->constants($prototype, self::CONSTANTS);
        $this->constants($this->host->interfaces->constructor('Node'), self::CONSTANTS);
        $this->installIdentity($prototype);
        $this->installRelations($prototype);
        $this->installTraversal($prototype);
        $this->installMutation($prototype);
        $this->installText($prototype);
    }

    private function installIdentity(JsObject $prototype): void
    {
        $this->getter($prototype, 'nodeType', static fn(JsNode $self) => self::NODE_TYPES[$self->node->tag] ?? 1);
        $this->getter($prototype, 'nodeName', static fn(JsNode $self) => match (true) {
            $self->node->isElement() => $self->node->isHtml() ? strtoupper($self->node->tag) : $self->node->tag,
            $self->node->tag === Node::DOCTYPE => $self->node->attribute('name'),
            $self->node->tag === Node::SHADOW_ROOT => Node::FRAGMENT,
            default => $self->node->tag,
        });
        $this->getter($prototype, 'baseURI', fn() => $this->host->page->baseUrl);
        $this->getter($prototype, 'isConnected', static fn(JsNode $self) => $self->node->composedRoot()->tag === Node::DOCUMENT);
        $this->getter($prototype, 'ownerDocument', fn(JsNode $self) => $self->node->tag === Node::DOCUMENT ? JsNull::Null : $this->wrap($self->node->document() ?? $this->host->page->document));
        $this->method($prototype, 'getRootNode', 0, function (JsNode $self, array $arguments): mixed {
            $isComposed = ($arguments[0] ?? null) instanceof JsObject && Conversions::truthy($arguments[0]->get('composed'));
            return $this->wrap($isComposed ? $self->node->composedRoot() : $self->node->root());
        });
        $this->method($prototype, 'cloneNode', 0, function (JsNode $self, array $arguments): mixed {
            $copy = $self->node->copy(Conversions::truthy($arguments[0] ?? null));
            $copy->ownerDocument = $self->node->document();
            $this->host->isInert($copy) || $this->host->customElements->upgradeTree($copy);
            return $this->wrap($copy);
        });
        $this->method($prototype, 'normalize', 0, fn(JsNode $self) => $this->normalize($self->node));
    }

    private function normalize(Node $root): void
    {
        foreach (self::search($root, static fn(Node $node) => $node->tag === Node::TEXT) as $node) {
            $previous = $node->sibling(-1);
            if ($node->text === '') {
                $this->host->tree->remove($node);
            } elseif ($previous?->tag === Node::TEXT) {
                $this->host->tree->setText($previous, $previous->text . $node->text);
                $this->host->tree->remove($node);
            }
        }
    }

    private function installRelations(JsObject $prototype): void
    {
        $this->method($prototype, 'contains', 1, fn(JsNode $self, array $arguments) => ($other = $this->optionalNode($arguments[0] ?? null)) !== null && $self->node->contains($other));
        $this->method($prototype, 'isSameNode', 1, static fn(JsNode $self, array $arguments) => $self === ($arguments[0] ?? null));
        $this->method($prototype, 'isEqualNode', 1, fn(JsNode $self, array $arguments) => ($other = $this->optionalNode($arguments[0] ?? null)) !== null && self::isEqual($self->node, $other));
        $this->method($prototype, 'compareDocumentPosition', 1, fn(JsNode $self, array $arguments) => self::comparePosition($self->node, $this->requireNode($arguments[0] ?? null)));
    }

    private static function isEqual(Node $left, Node $right): bool
    {
        return $left->tag === $right->tag && $left->namespace === $right->namespace && $left->text === $right->text && $left->attributes == $right->attributes
            && count($left->children) === count($right->children)
            && array_all($left->children, static fn(Node $child, int $index) => self::isEqual($child, $right->children[$index]));
    }

    public static function comparePosition(Node $node, Node $other): int
    {
        if ($node === $other) {
            return 0;
        }
        if ($node->root() !== $other->root()) {
            return 1 | 32 | (spl_object_id($node) < spl_object_id($other) ? 4 : 2);
        }
        if ($node->contains($other)) {
            return 16 | 4;
        }
        if ($other->contains($node)) {
            return 8 | 2;
        }

        return self::treePath($node) < self::treePath($other) ? 4 : 2;
    }

    private static function treePath(Node $node): string
    {
        $path = '';
        for (; $node->parent !== null; $node = $node->parent) {
            $path = pack('N', $node->index()) . $path;
        }

        return $path;
    }

    private function installTraversal(JsObject $prototype): void
    {
        $this->getter($prototype, 'parentNode', fn(JsNode $self) => $this->wrap($self->node->parent));
        $this->getter($prototype, 'parentElement', fn(JsNode $self) => $this->wrap($self->node->parent?->isElement() ? $self->node->parent : null));
        $this->getter($prototype, 'childNodes', fn(JsNode $self) => $self->facet('childNodes', fn() => $this->host->wrappers->nodeList(static fn() => $self->node->children)));
        $this->getter($prototype, 'firstChild', fn(JsNode $self) => $this->wrap($self->node->children[0] ?? null));
        $this->getter($prototype, 'lastChild', fn(JsNode $self) => $this->wrap(array_last($self->node->children)));
        $this->getter($prototype, 'nextSibling', fn(JsNode $self) => $this->wrap($self->node->sibling(1)));
        $this->getter($prototype, 'previousSibling', fn(JsNode $self) => $this->wrap($self->node->sibling(-1)));
        $this->method($prototype, 'hasChildNodes', 0, static fn(JsNode $self) => $self->node->children !== []);
    }

    private function installMutation(JsObject $prototype): void
    {
        $this->method($prototype, 'appendChild', 1, function (JsNode $self, array $arguments): JsNode {
            $this->insert($self->node, $this->requireNode($arguments[0] ?? null), null);
            return $arguments[0];
        });
        $this->method($prototype, 'insertBefore', 2, function (JsNode $self, array $arguments): JsNode {
            $this->insert($self->node, $this->requireNode($arguments[0] ?? null), $this->optionalNode($arguments[1] ?? null));
            return $arguments[0];
        });
        $this->method($prototype, 'removeChild', 1, function (JsNode $self, array $arguments): JsNode {
            $child = $this->requireNode($arguments[0] ?? null);
            if ($child->parent !== $self->node) {
                $this->host->exceptions->throw('NotFoundError', 'The node to be removed is not a child of this node.');
            }
            $this->host->tree->remove($child);
            return $arguments[0];
        });
        $this->method($prototype, 'replaceChild', 2, function (JsNode $self, array $arguments): JsNode {
            $old = $this->requireNode($arguments[1] ?? null);
            if ($arguments[0] !== $arguments[1]) {
                $this->insert($self->node, $this->requireNode($arguments[0] ?? null), $old);
                $this->host->tree->remove($old);
            }
            return $arguments[1];
        });
    }

    private function insert(Node $parent, Node $child, ?Node $reference): void
    {
        $this->host->checkInsertion($parent, $child, $reference);
        $this->host->tree->insert($parent, $child, $reference);
    }

    private function installText(JsObject $prototype): void
    {
        $this->getter($prototype, 'textContent', static fn(JsNode $self) => match ($self->node->tag) {
            Node::DOCUMENT, Node::DOCTYPE => JsNull::Null,
            default => $self->node->textContent(),
        }, function (JsNode $self, mixed $value): void {
            $text = $value === JsNull::Null || $value === null ? '' : $this->string($value);
            if ($self->node->isCharacterData()) {
                $this->host->tree->setText($self->node, $text);
            } elseif ($self->node->tag !== Node::DOCUMENT) {
                $this->host->tree->replaceChildren($self->node, $text === '' ? null : Node::text($text));
            }
        });
        $this->getter($prototype, 'nodeValue', static fn(JsNode $self) => $self->node->isCharacterData() ? $self->node->text : JsNull::Null, function (JsNode $self, mixed $value): void {
            if ($self->node->isCharacterData()) {
                $this->host->tree->setText($self->node, $value === JsNull::Null ? '' : $this->string($value));
            }
        });
    }
}
