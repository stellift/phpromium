<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Html\Serializer;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class ElementBindings extends Bindings
{
    private const SHADOW_HOSTS = [
        'article', 'aside', 'blockquote', 'body', 'div', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'main', 'nav', 'p', 'section', 'span',
    ];

    public function install(JsObject $global): void
    {
        $prototype = $this->interface('Element', 'Node');
        $this->installNames($prototype);
        $this->installAttributes($prototype);
        $this->installMarkup($prototype);
        $this->installMatching($prototype);
        $this->installShadow($prototype);
    }

    private function installNames(JsObject $prototype): void
    {
        $this->getter($prototype, 'tagName', static fn(JsNode $self) => $self->node->isHtml() ? strtoupper($self->node->tag) : $self->node->tag);
        $this->getter($prototype, 'localName', static fn(JsNode $self) => $self->node->tag);
        $this->getter($prototype, 'namespaceURI', static fn(JsNode $self) => $self->node->namespace);
        $this->getter($prototype, 'prefix', static fn() => JsNull::Null);
        foreach (['id' => 'id', 'className' => 'class', 'slot' => 'slot'] as $property => $attribute) {
            $this->getter($prototype, $property, static fn(JsNode $self) => $self->node->attribute($attribute) ?? '', function (JsNode $self, mixed $value) use ($attribute): void {
                $this->host->tree->setAttribute($self->node, $attribute, $this->string($value));
            });
        }
        $this->getter($prototype, 'classList', fn(JsNode $self) => $self->facet('classList', fn() => $this->host->tokenList($self->node, 'class')), function (JsNode $self, mixed $value): void {
            $this->host->tree->setAttribute($self->node, 'class', $this->string($value));
        });
        $this->getter($prototype, 'part', fn(JsNode $self) => $self->facet('part', fn() => $this->host->tokenList($self->node, 'part')));
    }

    private function attributeName(JsNode $element, mixed $name): string
    {
        $name = $this->string($name);

        return $element->node->isHtml() ? strtolower($name) : $name;
    }

    private function installAttributes(JsObject $prototype): void
    {
        $this->method($prototype, 'getAttribute', 1, fn(JsNode $self, array $arguments) => self::nullable($self->node->attribute($this->attributeName($self, $arguments[0] ?? null))));
        $this->method($prototype, 'getAttributeNS', 2, fn(JsNode $self, array $arguments) => self::nullable($self->node->attribute($this->string($arguments[1] ?? null))));
        $this->method($prototype, 'hasAttribute', 1, fn(JsNode $self, array $arguments) => $self->node->attribute($this->attributeName($self, $arguments[0] ?? null)) !== null);
        $this->method($prototype, 'hasAttributeNS', 2, fn(JsNode $self, array $arguments) => $self->node->attribute($this->string($arguments[1] ?? null)) !== null);
        $this->method($prototype, 'hasAttributes', 0, static fn(JsNode $self) => $self->node->attributes !== []);
        $this->method($prototype, 'setAttribute', 2, function (JsNode $self, array $arguments): void {
            $name = $this->attributeName($self, $arguments[0] ?? null);
            if (preg_match('/^[^\s\/>=\0]+$/', $name) !== 1) {
                $this->host->exceptions->throw('InvalidCharacterError', "'$name' is not a valid attribute name.");
            }
            $this->host->tree->setAttribute($self->node, $name, $this->string($arguments[1] ?? null));
        });
        $this->method($prototype, 'setAttributeNS', 3, function (JsNode $self, array $arguments): void {
            $this->host->tree->setAttribute($self->node, $this->string($arguments[1] ?? null), $this->string($arguments[2] ?? null));
        });
        $this->method($prototype, 'removeAttribute', 1, fn(JsNode $self, array $arguments) => $this->host->tree->setAttribute($self->node, $this->attributeName($self, $arguments[0] ?? null), null));
        $this->method($prototype, 'removeAttributeNS', 2, fn(JsNode $self, array $arguments) => $this->host->tree->setAttribute($self->node, $this->string($arguments[1] ?? null), null));
        $this->method($prototype, 'toggleAttribute', 1, function (JsNode $self, array $arguments): bool {
            $name = $this->attributeName($self, $arguments[0] ?? null);
            $wasPresent = $self->node->attribute($name) !== null;
            $isPresent = ($arguments[1] ?? null) === null ? !$wasPresent : Conversions::truthy($arguments[1]);
            if ($isPresent !== $wasPresent) {
                $this->host->tree->setAttribute($self->node, $name, $isPresent ? '' : null);
            }
            return $isPresent;
        });
        $this->method($prototype, 'getAttributeNames', 0, fn(JsNode $self) => $this->engine->newArray(array_map(strval(...), array_keys($self->node->attributes))));
    }

    private function installMarkup(JsObject $prototype): void
    {
        $shadowRoot = $this->prototype('ShadowRoot');
        foreach ([$prototype, $shadowRoot] as $target) {
            $this->getter($target, 'innerHTML', static fn(JsNode $self) => Serializer::inner($self->node), function (JsNode $self, mixed $value): void {
                $markup = $value === JsNull::Null ? '' : $this->string($value);
                $this->host->tree->replaceChildren($self->node->content ?? $self->node, $markup === '' ? null : $this->parse($markup, $self->node->host ?? $self->node));
            });
            $this->method($target, 'setHTMLUnsafe', 1, static fn(JsNode $self, array $arguments) => $self->set('innerHTML', $arguments[0] ?? null));
        }
        $this->getter($prototype, 'outerHTML', static fn(JsNode $self) => Serializer::outer($self->node), function (JsNode $self, mixed $value): void {
            $parent = $self->node->parent;
            if ($parent !== null) {
                $this->host->tree->insert($parent, $this->parse($this->string($value), $parent), $self->node);
                $this->host->tree->remove($self->node);
            }
        });
        $this->method($prototype, 'insertAdjacentHTML', 2, function (JsNode $self, array $arguments): void {
            $position = strtolower($this->string($arguments[0] ?? null));
            $context = $position === 'beforebegin' || $position === 'afterend' ? $self->node->parent : $self->node;
            $this->insertAdjacent($self->node, $position, $this->parse($this->string($arguments[1] ?? null), $context ?? $self->node));
        });
        $this->method($prototype, 'insertAdjacentElement', 2, function (JsNode $self, array $arguments): mixed {
            $this->insertAdjacent($self->node, strtolower($this->string($arguments[0] ?? null)), $this->requireNode($arguments[1] ?? null));
            return $arguments[1];
        });
        $this->method($prototype, 'insertAdjacentText', 2, fn(JsNode $self, array $arguments) => $this->insertAdjacent($self->node, strtolower($this->string($arguments[0] ?? null)), Node::text($this->string($arguments[1] ?? null))));
    }

    private function parse(string $markup, Node $context): Node
    {
        $fragment = Parser::parseFragment($markup, $context->isElement() ? $context : null);
        if (stripos($markup, '<script') !== false) {
            $this->host->scripts->disable($fragment);
        }

        return $fragment;
    }

    private function insertAdjacent(Node $element, string $position, Node $content): void
    {
        [$parent, $reference] = match ($position) {
            'beforebegin' => [$element->parent, $element],
            'afterbegin' => [$element, $element->children[0] ?? null],
            'beforeend' => [$element, null],
            'afterend' => [$element->parent, $element->sibling(1)],
            default => $this->host->exceptions->throw('SyntaxError', "The value provided ('$position') is not a valid position."),
        };
        if ($parent !== null) {
            $this->host->tree->insert($parent, $content, $reference);
        }
    }

    private function installMatching(JsObject $prototype): void
    {
        foreach (['matches', 'webkitMatchesSelector'] as $name) {
            $this->method($prototype, $name, 1, fn(JsNode $self, array $arguments) => $this->selectorTest($arguments[0] ?? null)($self->node));
        }
        $this->method($prototype, 'closest', 1, function (JsNode $self, array $arguments): mixed {
            $test = $this->selectorTest($arguments[0] ?? null);
            for ($node = $self->node; $node !== null && !$test($node); $node = $node->parent);

            return $this->wrap($node);
        });
    }

    private function installShadow(JsObject $prototype): void
    {
        $this->method($prototype, 'attachShadow', 1, function (JsNode $self, array $arguments): mixed {
            $node = $self->node;
            if (!in_array($node->tag, self::SHADOW_HOSTS, true) && !$this->host->customElements->isValidName($node->tag)) {
                $this->host->exceptions->throw('NotSupportedError', 'This element does not support attachShadow');
            }
            if ($node->shadowRoot?->attribute('declarative') !== null) {
                unset($node->shadowRoot->attributes['declarative']);
                $this->host->tree->replaceChildren($node->shadowRoot, null);
                return $this->wrap($node->shadowRoot);
            }
            if ($node->shadowRoot !== null) {
                $this->host->exceptions->throw('NotSupportedError', 'Shadow root cannot be created on a host which already hosts a shadow tree.');
            }
            $options = $arguments[0] ?? null;
            $mode = $options instanceof JsObject && $options->get('mode') === 'closed' ? 'closed' : 'open';
            $node->shadowRoot = new Node(Node::SHADOW_ROOT, ['mode' => $mode]);
            $node->shadowRoot->host = $node;
            Node::$version++;
            $this->host->isConnected($node) && $this->host->markChanged();
            return $this->wrap($node->shadowRoot);
        });
        $this->getter($prototype, 'shadowRoot', fn(JsNode $self) => $this->wrap($self->node->shadowRoot?->attribute('mode') === 'open' ? $self->node->shadowRoot : null));
        $this->getter($prototype, 'assignedSlot', fn(JsNode $self) => $this->wrap($self->node->assignedSlot()));
        $shadowRoot = $this->prototype('ShadowRoot');
        $this->getter($shadowRoot, 'host', fn(JsNode $self) => $this->wrap($self->node->host));
        $this->getter($shadowRoot, 'mode', static fn(JsNode $self) => $self->node->attribute('mode'));
        $this->getter($shadowRoot, 'activeElement', fn(JsNode $self) => $this->wrap($self->node->contains($this->host->page->focused ?? $this->host->page->document) ? $this->host->page->focused : null));
    }
}
