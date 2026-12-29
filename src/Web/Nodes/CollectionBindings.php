<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Web\Bindings;
use Phpromium\Web\Elements\JsTokenList;

final class CollectionBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $this->installNodeLists();
        $this->installTokenList($this->interface('DOMTokenList'));
        $this->installAttributes();
    }

    private function installNodeLists(): void
    {
        $nodeList = $this->interface('NodeList');
        $this->interface('RadioNodeList', 'NodeList');
        $collection = $this->interface('HTMLCollection');
        $this->interface('HTMLOptionsCollection', 'HTMLCollection');
        $this->interface('HTMLFormControlsCollection', 'HTMLCollection');
        foreach ([$nodeList, $collection] as $prototype) {
            $this->getter($prototype, 'length', static fn(JsNodeList $self) => count($self->nodes()));
            $this->method($prototype, 'item', 1, fn(JsNodeList $self, array $arguments) => $this->wrap($self->nodes()[$this->integer($arguments[0] ?? null)] ?? null));
            $this->installIteration($prototype, ['values']);
        }
        $this->installIteration($nodeList, ['keys', 'entries', 'forEach']);
        $this->method($collection, 'namedItem', 1, fn(JsNodeList $self, array $arguments) => $this->wrap($self->named($this->string($arguments[0] ?? null))));
    }

    /** @param list<string> $methods */
    private function installIteration(JsObject $prototype, array $methods): void
    {
        $array = $this->engine->realm->arrayPrototype;
        foreach ($methods as $name) {
            $prototype->define($name === 'values' ? JsSymbol::ITERATOR : $name, $array->get($name), JsObject::HIDDEN);
        }
        if (in_array('keys', $methods, true)) {
            $prototype->define('values', $array->get('values'), JsObject::HIDDEN);
        }
    }

    private function installTokenList(JsObject $prototype): void
    {
        $strings = fn(array $values) => array_map($this->token(...), $values);
        $this->getter($prototype, 'length', static fn(JsTokenList $self) => count($self->tokens()));
        $this->getter($prototype, 'value', static fn(JsTokenList $self) => $self->value(), fn(JsTokenList $self, mixed $value) => $self->replaceValue($this->string($value)));
        $this->method($prototype, 'item', 1, fn(JsTokenList $self, array $arguments) => $self->tokens()[$this->integer($arguments[0] ?? null)] ?? JsNull::Null);
        $this->method($prototype, 'contains', 1, fn(JsTokenList $self, array $arguments) => $self->contains($this->string($arguments[0] ?? null)));
        $this->method($prototype, 'add', 0, static fn(JsTokenList $self, array $arguments) => $self->change($strings($arguments), []));
        $this->method($prototype, 'remove', 0, static fn(JsTokenList $self, array $arguments) => $self->change([], $strings($arguments)));
        $this->method($prototype, 'toggle', 1, function (JsTokenList $self, array $arguments): bool {
            $token = $this->token($arguments[0] ?? null);
            $isPresent = ($arguments[1] ?? null) === null ? !$self->contains($token) : Conversions::truthy($arguments[1]);
            $isPresent ? $self->change([$token], []) : $self->change([], [$token]);
            return $isPresent;
        });
        $this->method($prototype, 'replace', 2, function (JsTokenList $self, array $arguments): bool {
            [$old, $new] = [$this->token($arguments[0] ?? null), $this->token($arguments[1] ?? null)];
            if (!$self->contains($old)) {
                return false;
            }
            $self->replaceValue(implode(' ', array_unique(array_map(static fn(string $token) => $token === $old ? $new : $token, $self->tokens()))));
            return true;
        });
        $this->method($prototype, 'supports', 1, static fn() => true);
        $this->method($prototype, 'toString', 0, static fn(JsTokenList $self) => $self->value());
        $this->installIteration($prototype, ['values', 'keys', 'entries', 'forEach']);
    }

    private function token(mixed $value): string
    {
        $token = $this->string($value);
        if ($token === '' || preg_match('/\s/', $token)) {
            $this->host->exceptions->throw($token === '' ? 'SyntaxError' : 'InvalidCharacterError', "The token provided ('$token') is not valid.");
        }

        return $token;
    }

    private function installAttributes(): void
    {
        $attribute = $this->interface('Attr', 'Node');
        foreach (['name', 'localName', 'nodeName'] as $name) {
            $this->getter($attribute, $name, static fn(JsAttribute $self) => $self->name);
        }
        $write = function (JsAttribute $self, mixed $value): void {
            $self->owner === null ? $self->setDetachedValue($this->string($value)) : $this->host->tree->setAttribute($self->owner, $self->name, $this->string($value));
        };
        foreach (['value', 'nodeValue', 'textContent'] as $name) {
            $this->getter($attribute, $name, static fn(JsAttribute $self) => $self->value(), $write);
        }
        $this->getter($attribute, 'nodeType', static fn() => 2);
        $this->getter($attribute, 'specified', static fn() => true);
        $this->getter($attribute, 'namespaceURI', static fn() => JsNull::Null);
        $this->getter($attribute, 'prefix', static fn() => JsNull::Null);
        $this->getter($attribute, 'ownerElement', fn(JsAttribute $self) => $this->wrap($self->owner));
        $this->installAttributeMap($this->interface('NamedNodeMap'), $attribute);
    }

    private function installAttributeMap(JsObject $prototype, JsObject $attribute): void
    {
        $read = fn(Closure $find) => fn(JsAttributeMap $self, array $arguments) => $find($self, $arguments) ?? JsNull::Null;
        $this->getter($prototype, 'length', static fn(JsAttributeMap $self) => count($self->node->attributes));
        $this->method($prototype, 'item', 1, $read(fn(JsAttributeMap $self, array $arguments) => $self->at($this->integer($arguments[0] ?? null))));
        $this->method($prototype, 'getNamedItem', 1, $read(fn(JsAttributeMap $self, array $arguments) => $self->named($this->string($arguments[0] ?? null))));
        $this->installIteration($prototype, ['values']);
        $element = $this->prototype('Element');
        $map = fn(JsNode $self) => $self->facet('attributes', fn() => new JsAttributeMap($prototype, $attribute, $self->node));
        $this->getter($element, 'attributes', $map);
        $this->method($element, 'getAttributeNode', 1, fn(JsNode $self, array $arguments) => $map($self)->named(strtolower($this->string($arguments[0] ?? null))) ?? JsNull::Null);
        $this->method($this->prototype('Document'), 'createAttribute', 1, fn(JsNode $self, array $arguments) => new JsAttribute($attribute, strtolower($this->string($arguments[0] ?? null)), null));
        $attach = function (Node $node, mixed $source): mixed {
            if (!$source instanceof JsAttribute) {
                $this->fail('TypeError', "parameter is not of type 'Attr'.");
            }
            $value = $source->value();
            $source->owner = $node;
            $this->host->tree->setAttribute($node, $source->name, $value);
            return JsNull::Null;
        };
        $detach = function (Node $node, mixed $source): mixed {
            if ($source instanceof JsAttribute && $source->owner === $node) {
                $source->detach();
                $this->host->tree->setAttribute($node, $source->name, null);
            }
            return $source;
        };
        $this->method($element, 'setAttributeNode', 1, static fn(JsNode $self, array $arguments) => $attach($self->node, $arguments[0] ?? null));
        $this->method($element, 'removeAttributeNode', 1, static fn(JsNode $self, array $arguments) => $detach($self->node, $arguments[0] ?? null));
        $this->method($prototype, 'setNamedItem', 1, static fn(JsAttributeMap $self, array $arguments) => $attach($self->node, $arguments[0] ?? null));
        $this->method($prototype, 'removeNamedItem', 1, fn(JsAttributeMap $self, array $arguments) => $detach($self->node, $self->named($this->string($arguments[0] ?? null))));
    }
}
