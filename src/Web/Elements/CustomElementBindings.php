<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class CustomElementBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $prototype = $this->interface('CustomElementRegistry');
        $global->define('customElements', $this->engine->newObject([], $prototype));
        $elements = $this->host->customElements;
        $this->method($prototype, 'define', 2, function (mixed $self, array $arguments) use ($elements): void {
            $extends = ($arguments[2] ?? null) instanceof JsObject ? $arguments[2]->get('extends') : null;
            $constructor = $this->requireFunction($arguments[1] ?? null);
            if (!$constructor->isConstructor()) {
                $this->fail('TypeError', 'The provided value is not a constructor');
            }
            $elements->define($this->string($arguments[0] ?? null), $constructor, $extends === null ? null : $this->string($extends));
        });
        $this->method($prototype, 'get', 1, fn(mixed $self, array $arguments) => $elements->constructorOf($this->string($arguments[0] ?? null)));
        $this->method($prototype, 'getName', 1, static fn(mixed $self, array $arguments) => $elements->nameOf($arguments[0] ?? null) ?? JsNull::Null);
        $this->method($prototype, 'whenDefined', 1, function (mixed $self, array $arguments) use ($elements): JsObject {
            $name = $this->string($arguments[0] ?? null);
            return $elements->isValidName($name) ? $elements->whenDefined($name) : $this->host->exceptions->throw('SyntaxError', "'$name' is not a valid custom element name");
        });
        $this->method($prototype, 'upgrade', 1, fn(mixed $self, array $arguments) => $elements->upgradeTree($this->requireNode($arguments[0] ?? null)));
        $this->installSlot($this->prototype('HTMLSlotElement'));
    }

    private function installSlot(JsObject $prototype): void
    {
        foreach (['assignedNodes' => false, 'assignedElements' => true] as $name => $isElementsOnly) {
            $this->method($prototype, $name, 0, function (JsNode $self, array $arguments) use ($isElementsOnly): JsObject {
                $isFlattened = ($arguments[0] ?? null) instanceof JsObject && Conversions::truthy($arguments[0]->get('flatten'));
                $nodes = $isFlattened ? self::flatten($self->node) : $self->node->assignedNodes();
                $nodes = $isElementsOnly ? array_filter($nodes, static fn(Node $node) => $node->isElement()) : $nodes;
                return $this->engine->newArray(array_map($this->wrap(...), array_values($nodes)));
            });
        }
    }

    /** @return list<Node> */
    private static function flatten(Node $slot): array
    {
        $nodes = [];
        foreach ($slot->renderedChildren() as $node) {
            $isNested = $node->tag === 'slot' && $node->root()->host !== null;
            $nodes = [...$nodes, ...($isNested ? self::flatten($node) : [$node])];
        }

        return $nodes;
    }
}
