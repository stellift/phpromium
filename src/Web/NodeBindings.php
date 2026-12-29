<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;

final class NodeBindings extends Bindings
{
    private const NODE_TYPES = [Node::TEXT => 3, Node::DOCUMENT => 9, Node::FRAGMENT => 11];

    public function install(JsObject $global): void
    {
        $wrappers = $this->host->wrappers;
        $this->interface($global, 'Node', $wrappers->nodePrototype);
        $this->interface($global, 'Text', $wrappers->textPrototype);
        $this->interface($global, 'DocumentFragment', $wrappers->fragmentPrototype);
        $this->constants($global->get('Node'), ['ELEMENT_NODE' => 1, 'TEXT_NODE' => 3, 'COMMENT_NODE' => 8, 'DOCUMENT_NODE' => 9, 'DOCUMENT_FRAGMENT_NODE' => 11]);
        $this->installIdentity($wrappers->nodePrototype);
        $this->installTraversal($wrappers->nodePrototype);
        $this->installMutation($wrappers->nodePrototype);
        $this->installText($wrappers);
        $this->installQueries($wrappers->fragmentPrototype);
    }

    private function installIdentity(JsObject $prototype): void
    {
        $this->getter($prototype, 'nodeType', static fn(JsNode $self) => self::NODE_TYPES[$self->node->tag] ?? 1);
        $this->getter($prototype, 'nodeName', static fn(JsNode $self) => $self->node->isElement() ? strtoupper($self->node->tag) : $self->node->tag);
        $this->getter($prototype, 'isConnected', fn(JsNode $self) => $this->host->page->document->contains($self->node));
        $this->getter($prototype, 'ownerDocument', fn() => $this->host->wrappers->wrap($this->host->page->document));
        $this->method($prototype, 'contains', 1, fn(JsNode $self, array $arguments) => ($other = $this->host->unwrap($arguments[0] ?? null)) !== null && $self->node->contains($other));
        $this->method($prototype, 'cloneNode', 1, fn(JsNode $self, array $arguments) => $this->host->wrappers->wrap($self->node->copy(($arguments[0] ?? false) === true)));
    }

    private function installTraversal(JsObject $prototype): void
    {
        $wrap = $this->host->wrappers->wrap(...);
        $this->getter($prototype, 'parentNode', static fn(JsNode $self) => $wrap($self->node->parent));
        $this->getter($prototype, 'parentElement', static fn(JsNode $self) => $self->node->parent?->isElement() ? $wrap($self->node->parent) : JsNull::Null);
        $this->getter($prototype, 'childNodes', fn(JsNode $self) => $this->host->wrappers->wrapAll($self->node->children));
        $this->getter($prototype, 'children', fn(JsNode $self) => $this->host->wrappers->wrapAll($self->node->elements()));
        $this->getter($prototype, 'childElementCount', static fn(JsNode $self) => count($self->node->elements()));
        $this->getter($prototype, 'firstChild', static fn(JsNode $self) => $wrap($self->node->children[0] ?? null));
        $this->getter($prototype, 'lastChild', static fn(JsNode $self) => $wrap(array_last($self->node->children)));
        $this->getter($prototype, 'firstElementChild', static fn(JsNode $self) => $wrap($self->node->elements()[0] ?? null));
        $this->getter($prototype, 'lastElementChild', static fn(JsNode $self) => $wrap(array_last($self->node->elements())));
        $this->getter($prototype, 'nextSibling', static fn(JsNode $self) => $wrap($self->node->sibling(1)));
        $this->getter($prototype, 'previousSibling', static fn(JsNode $self) => $wrap($self->node->sibling(-1)));
        $this->getter($prototype, 'nextElementSibling', static fn(JsNode $self) => $wrap(self::elementSibling($self->node, 1)));
        $this->getter($prototype, 'previousElementSibling', static fn(JsNode $self) => $wrap(self::elementSibling($self->node, -1)));
        $this->method($prototype, 'hasChildNodes', 0, static fn(JsNode $self) => $self->node->children !== []);
    }

    private static function elementSibling(Node $node, int $direction): ?Node
    {
        $siblings = $node->parent?->elements() ?? [];
        $index = array_search($node, $siblings, true);

        return $index === false ? null : $siblings[$index + $direction] ?? null;
    }

    private function installMutation(JsObject $prototype): void
    {
        $this->method($prototype, 'appendChild', 1, function (JsNode $self, array $arguments): mixed {
            $this->insert($self->node, $this->requireNode($arguments[0] ?? null), null);
            return $arguments[0];
        });
        $this->method($prototype, 'insertBefore', 2, function (JsNode $self, array $arguments): mixed {
            $reference = $this->host->unwrap($arguments[1] ?? null);
            $this->insert($self->node, $this->requireNode($arguments[0] ?? null), $reference);
            return $arguments[0];
        });
        $this->method($prototype, 'removeChild', 1, function (JsNode $self, array $arguments): mixed {
            $child = $this->requireNode($arguments[0] ?? null);
            if ($child->parent !== $self->node) {
                $this->fail('Error', 'The node to be removed is not a child of this node');
            }
            $this->detach($child);
            return $arguments[0];
        });
        $this->method($prototype, 'replaceChild', 2, function (JsNode $self, array $arguments): mixed {
            $old = $this->requireNode($arguments[1] ?? null);
            $this->insert($self->node, $this->requireNode($arguments[0] ?? null), $old);
            $this->detach($old);
            return $arguments[1];
        });
        $this->method($prototype, 'remove', 0, fn(JsNode $self) => $this->detach($self->node));
        $this->method($prototype, 'append', 0, fn(JsNode $self, array $arguments) => $this->insertAll($self->node, $arguments, null));
        $this->method($prototype, 'prepend', 0, fn(JsNode $self, array $arguments) => $this->insertAll($self->node, $arguments, $self->node->children[0] ?? null));
        $this->method($prototype, 'before', 0, fn(JsNode $self, array $arguments) => $this->insertAll($self->node->parent, $arguments, $self->node));
        $this->method($prototype, 'after', 0, fn(JsNode $self, array $arguments) => $this->insertAll($self->node->parent, $arguments, $self->node->sibling(1)));
        $this->method($prototype, 'replaceWith', 0, function (JsNode $self, array $arguments): void {
            $this->insertAll($self->node->parent, $arguments, $self->node);
            $this->detach($self->node);
        });
        $this->method($prototype, 'replaceChildren', 0, function (JsNode $self, array $arguments): void {
            $self->node->removeChildren();
            $this->insertAll($self->node, $arguments, null);
            $this->host->markChanged();
        });
    }

    private function requireNode(mixed $value): Node
    {
        return $this->host->unwrap($value) ?? $this->fail('TypeError', 'parameter is not of type Node');
    }

    private function insert(Node $parent, Node $child, ?Node $reference): void
    {
        if ($child->contains($parent)) {
            $this->fail('Error', 'The new child element contains the parent');
        }
        if ($reference !== null && $reference->parent !== $parent) {
            $this->fail('Error', 'The reference node is not a child of this node');
        }
        if ($reference === $child) {
            return;
        }
        $inserted = $child->tag === Node::FRAGMENT ? $child->children : [$child];
        $parent->insertBefore($child, $reference);
        array_walk($inserted, $this->host->scheduleInsertedScripts(...));
        $this->host->markChanged();
    }

    private function insertAll(?Node $parent, array $values, ?Node $reference): void
    {
        foreach ($parent === null ? [] : $values as $value) {
            $this->insert($parent, $value instanceof JsNode ? $value->node : Node::text($this->string($value)), $reference);
        }
    }

    private function detach(Node $node): void
    {
        $node->detach();
        $this->host->markChanged();
    }

    private function installText(NodeWrappers $wrappers): void
    {
        $write = function (JsNode $self, mixed $value): void {
            $text = $value === JsNull::Null ? '' : $this->string($value);
            if ($self->node->tag === Node::TEXT) {
                $self->node->text = $text;
            } else {
                $self->node->removeChildren();
                $self->node->append(Node::text($text));
            }
            $this->host->markChanged();
        };
        $read = static fn(JsNode $self) => $self->node->textContent();
        $this->getter($wrappers->nodePrototype, 'textContent', $read, $write);
        $this->getter($wrappers->htmlElementPrototype, 'innerText', static fn(JsNode $self) => trim(preg_replace('/\s+/u', ' ', $self->node->textContent())), $write);
        foreach (['data', 'nodeValue'] as $name) {
            $this->getter($wrappers->textPrototype, $name, $read, $write);
        }
    }
}
