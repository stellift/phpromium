<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Net\Url;
use Phpromium\Web\Bindings;
use Phpromium\Web\Events\EventInterfaces;
use Phpromium\Web\Nodes\HtmlInterfaces;
use Phpromium\Web\Nodes\JsNode;

final class HtmlElementBindings extends Bindings
{
    private const FOCUSABLE = ['a', 'button', 'iframe', 'input', 'select', 'textarea', 'summary'];

    public function install(JsObject $global): void
    {
        $prototype = $this->interface('HTMLElement', 'Element', fn(mixed $self, array $arguments, ?JsObject $newTarget) => $this->host->customElements->constructBase($newTarget));
        $svg = $this->interface('SVGElement', 'Element');
        $this->defineInterfaces();
        foreach (ReflectedAttributes::BY_INTERFACE as $interface => $attributes) {
            foreach ($attributes as $property => $descriptor) {
                [$attribute, $type, $default] = (is_array($descriptor) ? $descriptor : [strtolower($property), $descriptor]) + [2 => 0];
                $this->reflect($this->prototype($interface), $property, $attribute, $type, $default);
            }
        }
        $this->installAria($this->prototype('Element'));
        foreach ([$prototype, $svg] as $target) {
            $this->installFocus($target);
            $this->installHandlers($target, EventInterfaces::HANDLERS);
            $this->getter($target, 'dataset', fn(JsNode $self) => $self->facet('dataset', fn() => new JsDataset($this->prototype('DOMStringMap'), $self->node, $this->host->tree)));
        }
        $this->installContent($prototype);
        $this->installState($prototype);
        $this->installHandlers($this->prototype('Document'), [...EventInterfaces::HANDLERS, ...EventInterfaces::DOCUMENT_HANDLERS]);
        $this->installWindowHandlers($global);
    }

    private function defineInterfaces(): void
    {
        $this->interface('DOMStringMap');
        $this->interface('HTMLUnknownElement', 'HTMLElement');
        $this->interface('HTMLMediaElement', 'HTMLElement');
        foreach (array_unique(HtmlInterfaces::TAGS) as $name) {
            $this->interface($name, $name === 'HTMLVideoElement' || $name === 'HTMLAudioElement' ? 'HTMLMediaElement' : 'HTMLElement');
        }
        $this->interface('SVGGraphicsElement', 'SVGElement');
        $this->interface('SVGGeometryElement', 'SVGGraphicsElement');
        foreach (HtmlInterfaces::SVG_TAGS as $tag => $name) {
            $this->interface($name, in_array($tag, HtmlInterfaces::SVG_GRAPHICS, true) ? 'SVGGraphicsElement' : 'SVGElement');
        }
    }

    private function reflect(JsObject $prototype, string $property, string $attribute, string $type, int $default): void
    {
        $read = match ($type) {
            ReflectedAttributes::BOOLEAN => static fn(JsNode $self) => $self->node->attribute($attribute) !== null,
            ReflectedAttributes::INTEGER => static fn(JsNode $self) => is_numeric($self->node->attribute($attribute)) ? (int) $self->node->attribute($attribute) : $default,
            ReflectedAttributes::URL => function (JsNode $self) use ($attribute): string {
                $value = $self->node->attribute($attribute);
                return $value === null ? '' : Url::resolve($this->host->page->baseUrl, $value);
            },
            default => static fn(JsNode $self) => $self->node->attribute($attribute) ?? '',
        };
        $this->getter($prototype, $property, $read, function (JsNode $self, mixed $value) use ($attribute, $type): void {
            $text = $type === ReflectedAttributes::BOOLEAN ? (Conversions::truthy($value) ? '' : null) : $this->string($value);
            $this->host->tree->setAttribute($self->node, $attribute, $text);
        });
    }

    private function installAria(JsObject $prototype): void
    {
        $names = ['role' => 'role'];
        foreach (ReflectedAttributes::ARIA as $name) {
            $names["aria$name"] = 'aria-' . strtolower($name);
        }
        foreach ($names as $property => $attribute) {
            $this->getter($prototype, $property, static fn(JsNode $self) => self::nullable($self->node->attribute($attribute)), function (JsNode $self, mixed $value) use ($attribute): void {
                $this->host->tree->setAttribute($self->node, $attribute, $value === null || $value === JsNull::Null ? null : $this->string($value));
            });
        }
    }

    private function installFocus(JsObject $prototype): void
    {
        $this->method($prototype, 'focus', 0, function (JsNode $self): void {
            if (self::isFocusable($self->node) && $this->host->isConnected($self->node)) {
                $this->host->moveFocus($self->node);
            }
        });
        $this->method($prototype, 'blur', 0, function (JsNode $self): void {
            if ($this->host->page->focused === $self->node) {
                $this->host->moveFocus(null);
            }
        });
        $this->getter($prototype, 'tabIndex', static fn(JsNode $self) => (int) ($self->node->attribute('tabindex') ?? (in_array($self->node->tag, self::FOCUSABLE, true) ? 0 : -1)), function (JsNode $self, mixed $value): void {
            $this->host->tree->setAttribute($self->node, 'tabindex', (string) $this->integer($value));
        });
    }

    private static function isFocusable(Node $node): bool
    {
        return $node->attribute('disabled') === null && (in_array($node->tag, self::FOCUSABLE, true) || $node->attribute('tabindex') !== null || $node->attribute('contenteditable') !== null);
    }

    /** @param list<string> $types */
    private function installHandlers(JsObject $prototype, array $types): void
    {
        foreach ($types as $type) {
            $this->getter(
                $prototype,
                "on$type",
                fn(JsObject $self) => $this->host->events->handler($self, $type) ?? JsNull::Null,
                fn(JsObject $self, mixed $value) => $this->host->events->setHandler($self, $type, $value),
            );
        }
    }

    private function installWindowHandlers(JsObject $global): void
    {
        foreach ([$global, $this->prototype('HTMLBodyElement')] as $target) {
            foreach ($target === $global ? [...EventInterfaces::HANDLERS, ...EventInterfaces::WINDOW_HANDLERS] : ['load', 'error', 'blur', 'focus', 'resize', 'scroll', ...EventInterfaces::WINDOW_HANDLERS] as $type) {
                $this->getter(
                    $target,
                    "on$type",
                    fn() => $this->host->events->handler($global, $type) ?? JsNull::Null,
                    fn(mixed $self, mixed $value) => $this->host->events->setHandler($global, $type, $value),
                );
            }
        }
    }

    private function installContent(JsObject $prototype): void
    {
        $write = function (JsNode $self, mixed $value): void {
            $lines = explode("\n", $value === JsNull::Null ? '' : $this->string($value));
            $fragment = new Node(Node::FRAGMENT);
            foreach ($lines as $index => $line) {
                $index === 0 || $fragment->append(new Node('br'));
                $line === '' || $fragment->append(Node::text($line));
            }
            $this->host->tree->replaceChildren($self->node, $fragment);
        };
        foreach (['innerText', 'outerText'] as $name) {
            $this->getter($prototype, $name, function (JsNode $self): string {
                $this->host->isConnected($self->node) && $this->host->refreshLayout();
                return $this->host->isConnected($self->node) ? RenderedText::of($self->node) : $self->node->textContent();
            }, $write);
        }
        $this->getter($prototype, 'isContentEditable', static fn(JsNode $self) => in_array($self->node->attribute('contenteditable'), ['', 'true'], true));
        $this->getter($prototype, 'contentEditable', static fn(JsNode $self) => $self->node->attribute('contenteditable') ?? 'inherit', function (JsNode $self, mixed $value): void {
            $this->host->tree->setAttribute($self->node, 'contenteditable', $this->string($value));
        });
    }

    private function installState(JsObject $prototype): void
    {
        foreach (['draggable' => 'false', 'spellcheck' => 'true', 'translate' => 'yes'] as $name => $default) {
            $this->getter($prototype, $name, static fn(JsNode $self) => in_array($self->node->attribute($name) ?? $default, ['true', 'yes', ''], true), function (JsNode $self, mixed $value) use ($name): void {
                $this->host->tree->setAttribute($self->node, $name, Conversions::truthy($value) ? 'true' : 'false');
            });
        }
        $this->method($prototype, 'click', 0, function (JsNode $self): void {
            if ($self->node->attribute('disabled') === null) {
                $this->host->activation->dispatch($self, $this->host->createEvent('click', ['bubbles' => true, 'cancelable' => true, 'composed' => true, 'view' => $this->engine->realm->global]));
            }
        });
        foreach (['showPopover', 'hidePopover', 'togglePopover'] as $name) {
            $this->method($prototype, $name, 0, function (JsNode $self) use ($name): void {
                $isOpen = $self->node->attribute('data-popover-open') !== null;
                $isOpening = $name === 'showPopover' || ($name === 'togglePopover' && !$isOpen);
                if ($isOpening === $isOpen || $self->node->attribute('popover') === null) {
                    return;
                }
                $states = ['oldState' => $isOpen ? 'open' : 'closed', 'newState' => $isOpening ? 'open' : 'closed'];
                $this->host->fire($self->node, 'beforetoggle', $states + ['cancelable' => $isOpening]);
                $this->host->tree->setAttribute($self->node, 'data-popover-open', $isOpening ? '' : null);
                $this->host->tasks->schedule(fn() => $this->host->fire($self->node, 'toggle', $states), 0);
            });
        }
    }
}
