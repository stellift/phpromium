<?php

declare(strict_types=1);

namespace Phpromium\Web\Layout;

use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Layout\HitTester;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class GeometryBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $this->installRectangle();
        $element = $this->prototype('Element');
        $this->method($element, 'getBoundingClientRect', 0, fn(JsNode $self) => $this->rectangle($self->node));
        $this->method($element, 'getClientRects', 0, function (JsNode $self): JsObject {
            $rectangle = $this->rectangle($self->node);
            return $this->engine->newArray($rectangle->get('width') === 0 && $rectangle->get('height') === 0 ? [] : [$rectangle]);
        });
        foreach (['Width', 'Height'] as $index => $dimension) {
            $this->getter($element, "client$dimension", fn(JsNode $self) => $this->clientLength($self->node, $index));
            $this->getter($element, "scroll$dimension", fn(JsNode $self) => $this->scrollLength($self->node, $index));
        }
        $this->getter($element, 'clientLeft', static fn() => 0);
        $this->getter($element, 'clientTop', static fn() => 0);
        $html = $this->prototype('HTMLElement');
        foreach (['offsetLeft' => 0, 'offsetTop' => 1, 'offsetWidth' => 2, 'offsetHeight' => 3] as $name => $index) {
            $this->getter($html, $name, fn(JsNode $self) => (int) round($this->offset($self->node, $index)));
        }
        $this->getter($html, 'offsetParent', fn(JsNode $self) => $this->host->isConnected($self->node) ? $this->wrap($this->offsetParent($self->node)) : JsNull::Null);
        $this->installScrolling($element);
        $document = $this->prototype('Document');
        $this->method($document, 'elementFromPoint', 2, fn(mixed $self, array $arguments) => $this->wrap($this->elementAt($arguments)));
        $this->method($document, 'elementsFromPoint', 2, fn(mixed $self, array $arguments) => $this->engine->newArray(array_map($this->wrap(...), $this->ancestry($this->elementAt($arguments)))));
    }

    private function installRectangle(): void
    {
        $create = fn(string $interface) => function (mixed $self, array $arguments) use ($interface): JsObject {
            [$x, $y, $width, $height] = array_map($this->number(...), $arguments + [0, 0, 0, 0]);
            return $this->createRectangle($x, $y, $width, $height, $interface);
        };
        $this->interface('DOMRectReadOnly', null, $create('DOMRectReadOnly'));
        $this->interface('DOMRect', 'DOMRectReadOnly', $create('DOMRect'));
        $this->method($this->prototype('DOMRectReadOnly'), 'toJSON', 0, fn(JsObject $self) => $this->engine->newObject($self->properties));
    }

    private function createRectangle(int|float $x, int|float $y, int|float $width, int|float $height, string $interface = 'DOMRect'): JsObject
    {
        return $this->engine->newObject(array_map(Conversions::normalize(...), [
            'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height, 'top' => $y, 'right' => $x + $width, 'bottom' => $y + $height, 'left' => $x,
        ]), $this->prototype($interface));
    }

    private function rectangle(Node $node): JsObject
    {
        [$x, $y, $width, $height] = $this->host->bounds($node);

        return $this->createRectangle($x, $width == 0 && $height == 0 ? $y : $y - $this->host->scroll, $width, $height);
    }

    private function offsetParent(Node $node): ?Node
    {
        for ($parent = $node->renderedParent(); $parent !== null; $parent = $parent->renderedParent()) {
            if ($parent->tag === 'body' || ($parent->style['position'] ?? 'static') !== 'static') {
                return $parent->isElement() ? $parent : null;
            }
        }

        return null;
    }

    private function offset(Node $node, int $index): float
    {
        $bounds = $this->host->bounds($node);
        $parent = $index < 2 ? $this->offsetParent($node) : null;

        return $bounds[$index] - ($parent === null || $parent->tag === 'body' ? 0 : $this->host->bounds($parent)[$index]);
    }

    private function clientLength(Node $node, int $index): int
    {
        if ($node->tag === 'html') {
            return (int) [Viewport::$width, Viewport::$height][$index];
        }
        $this->host->refreshLayout();

        return (int) round($this->host->page->layout->clientSize($node)[$index] ?? 0);
    }

    private function scrollLength(Node $node, int $index): int
    {
        $this->host->refreshLayout();
        if ($node->tag === 'html' || $node->tag === 'body') {
            return (int) round($index === 0 ? Viewport::$width : max(Viewport::$height, $this->host->page->layout->height));
        }

        return (int) round($this->host->page->layout->scrollSize($node)[$index] ?? 0);
    }

    private function installScrolling(JsObject $element): void
    {
        foreach (['scrollLeft' => 'scrollX', 'scrollTop' => 'scrollY'] as $name => $offset) {
            $this->getter($element, $name, fn(JsNode $self) => Conversions::normalize(match (true) {
                $self->node->tag !== 'html' => round($self->node->$offset),
                $name === 'scrollTop' => $this->host->scroll,
                default => 0,
            }), function (JsNode $self, mixed $value) use ($name): void {
                $position = (float) $this->number($value);
                $this->scroll($self->node, $name === 'scrollLeft' ? $position : null, $name === 'scrollTop' ? $position : null, false);
            });
        }
        foreach (['scrollTo' => false, 'scroll' => false, 'scrollBy' => true] as $name => $isRelative) {
            $this->method($element, $name, 2, function (JsNode $self, array $arguments) use ($isRelative): void {
                [$first, $second] = $arguments + [null, null];
                [$x, $y] = $first instanceof JsObject ? [$first->get('left'), $first->get('top')] : [$first, $second];
                $this->scroll($self->node, $x === null ? null : (float) $this->number($x), $y === null ? null : (float) $this->number($y), $isRelative);
            });
        }
        foreach (['scrollIntoView', 'scrollIntoViewIfNeeded'] as $name) {
            $this->method($element, $name, 0, fn(JsNode $self) => $this->reveal($self->node));
        }
    }

    private function scroll(Node $node, ?float $x, ?float $y, bool $isRelative): void
    {
        if ($node->tag === 'html') {
            $y === null || $this->host->requestScroll($y + ($isRelative ? $this->host->scroll : 0));
            return;
        }
        $this->host->refreshLayout();
        $left = ($x ?? $node->scrollX) + ($isRelative && $x !== null ? $node->scrollX : 0);
        $top = ($y ?? $node->scrollY) + ($isRelative && $y !== null ? $node->scrollY : 0);
        if ($this->host->page->layout->scrollTo($node, $left, $top)) {
            $this->host->markScrolled($node);
        }
    }

    private function reveal(Node $node): void
    {
        for ($parent = $node->renderedParent(); $parent !== null && $parent->isElement() && $parent->tag !== 'html'; $parent = $parent->renderedParent()) {
            $offset = $this->host->bounds($node)[1] - $this->host->bounds($parent)[1];
            $this->scroll($parent, null, $offset, true);
        }
        $this->host->requestScroll($this->host->bounds($node)[1]);
    }

    private function elementAt(array $arguments): ?Node
    {
        [$x, $y] = [(float) $this->number($arguments[0] ?? null), (float) $this->number($arguments[1] ?? null)];
        if ($x < 0 || $y < 0 || $x > Viewport::$width || $y > Viewport::$height) {
            return null;
        }
        $this->host->refreshLayout();

        return HitTester::find($this->host->page->layout->items, $x, $y + $this->host->scroll, $this->host->scroll) ?? $this->host->page->root();
    }

    /** @return list<Node> */
    private function ancestry(?Node $node): array
    {
        $nodes = [];
        for (; $node !== null && $node->isElement(); $node = $node->renderedParent()) {
            $nodes[] = $node;
        }

        return $nodes;
    }
}
