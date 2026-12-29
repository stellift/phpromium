<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Html\Serializer;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Net\Url;

final class ElementBindings extends Bindings
{
    private const REFLECTED = [
        'id' => 'id', 'className' => 'class', 'title' => 'title', 'lang' => 'lang', 'dir' => 'dir', 'alt' => 'alt', 'name' => 'name', 'rel' => 'rel',
        'type' => 'type', 'placeholder' => 'placeholder', 'target' => 'target', 'htmlFor' => 'for', 'media' => 'media', 'method' => 'method',
    ];
    private const REFLECTED_BOOLEANS = ['checked' => 'checked', 'disabled' => 'disabled', 'hidden' => 'hidden', 'selected' => 'selected', 'readOnly' => 'readonly', 'async' => 'async', 'defer' => 'defer', 'multiple' => 'multiple'];
    private const EVENT_HANDLERS = [
        'click', 'dblclick', 'mousedown', 'mouseup', 'mousemove', 'mouseover', 'mouseout', 'mouseenter', 'mouseleave', 'keydown', 'keyup', 'keypress',
        'input', 'change', 'submit', 'reset', 'focus', 'blur', 'scroll', 'load', 'error', 'touchstart', 'touchend', 'touchmove', 'wheel',
    ];
    private const URL_ATTRIBUTES = ['href', 'src', 'action'];

    private readonly JsObject $stylePrototype;
    private readonly JsObject $classListPrototype;

    public function install(JsObject $global): void
    {
        $wrappers = $this->host->wrappers;
        $this->stylePrototype = $this->engine->newObject();
        $this->classListPrototype = $this->engine->newObject();
        $this->interface($global, 'Element', $wrappers->elementPrototype);
        $this->interface($global, 'HTMLElement', $wrappers->htmlElementPrototype);
        foreach ($wrappers->tagPrototypes as $tag => $tagPrototype) {
            $this->interface($global, NodeWrappers::interfaceName($tag), $tagPrototype);
        }
        foreach (self::EVENT_HANDLERS as $type) {
            $wrappers->htmlElementPrototype->define("on$type", JsNull::Null, JsObject::HIDDEN);
        }
        $this->interface($global, 'CSSStyleDeclaration', $this->stylePrototype);
        $this->interface($global, 'DOMTokenList', $this->classListPrototype);
        $prototype = $wrappers->elementPrototype;
        $this->installAttributes($prototype);
        $this->installMarkup($prototype);
        $this->installQueries($prototype);
        $this->installMatching($prototype);
        $this->installStyle($prototype, $global);
        $this->installClassList($prototype);
        $this->installGeometry($prototype);
        $this->installForms($prototype);
        $this->installActions($prototype);
    }

    private function installAttributes(JsObject $prototype): void
    {
        $name = fn(mixed $value) => strtolower($this->string($value));
        $this->getter($prototype, 'tagName', static fn(JsNode $self) => strtoupper($self->node->tag));
        $this->getter($prototype, 'localName', static fn(JsNode $self) => $self->node->tag);
        $this->method($prototype, 'getAttribute', 1, static fn(JsNode $self, array $arguments) => $self->node->attribute($name($arguments[0] ?? null)) ?? JsNull::Null);
        $this->method($prototype, 'hasAttribute', 1, static fn(JsNode $self, array $arguments) => $self->node->attribute($name($arguments[0] ?? null)) !== null);
        $this->method($prototype, 'setAttribute', 2, function (JsNode $self, array $arguments) use ($name): void {
            $self->node->setAttribute($name($arguments[0] ?? null), $this->string($arguments[1] ?? null));
            $this->host->markChanged();
        });
        $this->method($prototype, 'removeAttribute', 1, fn(JsNode $self, array $arguments) => $this->toggleAttribute($self->node, $name($arguments[0] ?? null), false));
        $this->method($prototype, 'toggleAttribute', 2, function (JsNode $self, array $arguments) use ($name): bool {
            $attribute = $name($arguments[0] ?? null);
            $isPresent = array_key_exists(1, $arguments) ? Conversions::truthy($arguments[1]) : $self->node->attribute($attribute) === null;
            $this->toggleAttribute($self->node, $attribute, $isPresent);
            return $isPresent;
        });
        $this->method($prototype, 'getAttributeNames', 0, fn(JsNode $self) => $this->engine->newArray(array_map(strval(...), array_keys($self->node->attributes))));
        $this->getter($prototype, 'attributes', fn(JsNode $self) => $this->engine->newArray(array_map(
            fn(string|int $key, string $value) => $this->engine->newObject(['name' => (string) $key, 'value' => $value]),
            array_keys($self->node->attributes),
            $self->node->attributes,
        )));
        foreach (self::REFLECTED as $property => $attribute) {
            $this->reflect($prototype, $property, $attribute);
        }
        foreach (self::REFLECTED_BOOLEANS as $property => $attribute) {
            $this->reflectBoolean($prototype, $property, $attribute);
        }
        foreach (self::URL_ATTRIBUTES as $attribute) {
            $this->getter($prototype, $attribute, function (JsNode $self) use ($attribute): string {
                $value = $self->node->attribute($attribute);
                return $value === null ? '' : Url::resolve($this->host->page->baseUrl, $value);
            }, function (JsNode $self, mixed $value) use ($attribute): void {
                $self->node->setAttribute($attribute, $this->string($value));
                $this->host->markChanged();
            });
        }
    }

    private function installMarkup(JsObject $prototype): void
    {
        $this->getter($prototype, 'innerHTML', static fn(JsNode $self) => Serializer::inner($self->node), function (JsNode $self, mixed $value): void {
            $self->node->removeChildren();
            $self->node->append($this->parseInert($value === JsNull::Null ? '' : $this->string($value)));
            $this->host->markChanged();
        });
        $this->getter($prototype, 'outerHTML', static fn(JsNode $self) => Serializer::outer($self->node), function (JsNode $self, mixed $value): void {
            $self->node->parent?->insertBefore($this->parseInert($this->string($value)), $self->node);
            $self->node->detach();
            $this->host->markChanged();
        });
        $this->method($prototype, 'insertAdjacentHTML', 2, fn(JsNode $self, array $arguments) => $this->insertAdjacent($self->node, $this->string($arguments[0] ?? null), $this->parseInert($this->string($arguments[1] ?? null))));
        $this->method($prototype, 'insertAdjacentElement', 2, function (JsNode $self, array $arguments): mixed {
            $this->insertAdjacent($self->node, $this->string($arguments[0] ?? null), $arguments[1]->node);
            return $arguments[1];
        });
        $this->getter($prototype, 'content', fn(JsNode $self) => $self->node->tag === 'template'
            ? $this->host->wrappers->wrap($this->parseInert($self->node->textContent()))
            : $self->node->attribute('content') ?? '');
    }

    private function parseInert(string $markup): Node
    {
        $fragment = Parser::parseFragment($markup);
        $this->host->disableScripts($fragment);

        return $fragment;
    }

    private function insertAdjacent(Node $element, string $position, Node $content): void
    {
        match (strtolower($position)) {
            'beforebegin' => $element->parent?->insertBefore($content, $element),
            'afterbegin' => $element->insertBefore($content, $element->children[0] ?? null),
            'beforeend' => $element->append($content),
            'afterend' => $element->parent?->insertBefore($content, $element->sibling(1)),
            default => $this->fail('SyntaxError', "Invalid position: $position"),
        };
        $this->host->markChanged();
    }

    private function installMatching(JsObject $prototype): void
    {
        $this->method($prototype, 'matches', 1, fn(JsNode $self, array $arguments) => $this->selectorTest($arguments[0] ?? null)($self->node));
        $this->method($prototype, 'closest', 1, function (JsNode $self, array $arguments): mixed {
            $test = $this->selectorTest($arguments[0] ?? null);
            for ($node = $self->node; $node !== null && !$test($node); $node = $node->parent);
            return $this->host->wrappers->wrap($node);
        });
    }

    private function installStyle(JsObject $prototype, JsObject $global): void
    {
        $this->method($this->stylePrototype, 'getPropertyValue', 1, fn(JsStyle $self, array $arguments) => $self->read($this->string($arguments[0] ?? null)));
        $this->method($this->stylePrototype, 'setProperty', 2, fn(JsStyle $self, array $arguments) => $self->write($this->string($arguments[0] ?? null), $this->string($arguments[1] ?? '')));
        $this->method($this->stylePrototype, 'removeProperty', 1, fn(JsStyle $self, array $arguments) => $self->write($this->string($arguments[0] ?? null), ''));
        $this->getter(
            $prototype,
            'style',
            fn(JsNode $self) => new JsStyle($this->stylePrototype, $self->node, false, $this->host->markChanged(...)),
            fn(JsNode $self, mixed $value) => (new JsStyle($this->stylePrototype, $self->node, false, $this->host->markChanged(...)))->set('cssText', $value),
        );
        $this->getter($prototype, 'dataset', fn(JsNode $self) => new JsDataset($this->engine->realm->objectPrototype, $self->node, $this->host->markChanged(...)));
        $this->method($global, 'getComputedStyle', 1, function (mixed $self, array $arguments): JsStyle {
            $this->host->refreshLayout();
            return new JsStyle($this->stylePrototype, $arguments[0]->node, true, static fn() => null);
        });
    }

    private function installClassList(JsObject $prototype): void
    {
        $list = $this->classListPrototype;
        $this->getter($prototype, 'classList', static fn(JsNode $self) => new JsNode($list, $self->node));
        $this->method($list, 'contains', 1, fn(JsNode $self, array $arguments) => isset($self->node->classes()[$this->string($arguments[0] ?? null)]));
        $this->method($list, 'add', 1, fn(JsNode $self, array $arguments) => $this->changeClasses($self->node, $arguments, []));
        $this->method($list, 'remove', 1, fn(JsNode $self, array $arguments) => $this->changeClasses($self->node, [], $arguments));
        $this->method($list, 'toggle', 2, function (JsNode $self, array $arguments): bool {
            $isPresent = array_key_exists(1, $arguments) ? Conversions::truthy($arguments[1]) : !isset($self->node->classes()[$this->string($arguments[0] ?? null)]);
            $isPresent ? $this->changeClasses($self->node, [$arguments[0]], []) : $this->changeClasses($self->node, [], [$arguments[0]]);
            return $isPresent;
        });
        $this->method($list, 'replace', 2, fn(JsNode $self, array $arguments) => $this->changeClasses($self->node, [$arguments[1]], [$arguments[0]]));
        $this->method($list, 'toString', 0, static fn(JsNode $self) => $self->node->attribute('class') ?? '');
        $this->getter($list, 'length', static fn(JsNode $self) => count($self->node->classes()));
        $this->getter($list, 'value', static fn(JsNode $self) => $self->node->attribute('class') ?? '');
        $this->method($list, 'forEach', 1, function (JsNode $self, array $arguments): void {
            foreach (array_keys($self->node->classes()) as $index => $class) {
                $this->engine->call($arguments[0] ?? null, null, [(string) $class, $index]);
            }
        });
    }

    private function changeClasses(Node $node, array $added, array $removed): void
    {
        $current = array_map(strval(...), array_keys($node->classes()));
        $updated = array_diff(array_unique([...$current, ...array_map($this->string(...), $added)]), array_map($this->string(...), $removed));
        if (array_values($updated) !== $current) {
            $node->setAttribute('class', implode(' ', $updated));
            $this->host->markChanged();
        }
    }

    private function installGeometry(JsObject $prototype): void
    {
        $this->method($prototype, 'getBoundingClientRect', 0, function (JsNode $self): JsObject {
            [$x, $y, $width, $height] = array_map(Conversions::normalize(...), $this->host->bounds($self->node));
            $top = Conversions::normalize($y - $this->host->scroll);
            return $this->engine->newObject(['x' => $x, 'y' => $top, 'width' => $width, 'height' => $height, 'left' => $x, 'top' => $top, 'right' => $x + $width, 'bottom' => $top + $height]);
        });
        foreach (['offsetLeft' => 0, 'offsetTop' => 1, 'offsetWidth' => 2, 'offsetHeight' => 3, 'clientWidth' => 2, 'clientHeight' => 3, 'scrollWidth' => 2, 'scrollHeight' => 3] as $name => $index) {
            $this->getter($prototype, $name, fn(JsNode $self) => (int) round($this->measure($self->node, $name, $index)));
        }
        $this->getter($prototype, 'scrollTop', fn(JsNode $self) => $self->node->tag === 'html' ? Conversions::normalize($this->host->scroll) : 0, function (JsNode $self, mixed $value): void {
            if ($self->node->tag === 'html') {
                $this->host->requestScroll((float) $this->number($value));
            }
        });
        $this->method($prototype, 'scrollIntoView', 0, fn(JsNode $self) => $this->host->requestScroll($this->host->bounds($self->node)[1]));
    }

    private function measure(Node $node, string $name, int $index): float
    {
        if ($node->tag === 'html' && str_starts_with($name, 'client')) {
            return $index === 2 ? \Phpromium\Css\Viewport::$width : \Phpromium\Css\Viewport::$height;
        }
        if (($node->tag === 'html' || $node->tag === 'body') && $name === 'scrollHeight') {
            $this->host->refreshLayout();
            return $this->host->page->layout->height;
        }

        return $this->host->bounds($node)[$index];
    }

    private function installForms(JsObject $prototype): void
    {
        $this->getter($prototype, 'value', static fn(JsNode $self) => match ($self->node->tag) {
            'option' => FormControl::optionValue($self->node),
            'input', 'textarea', 'select' => FormControl::value($self->node),
            default => $self->node->attribute('value') ?? '',
        }, function (JsNode $self, mixed $value): void {
            $text = $value === JsNull::Null ? '' : $this->string($value);
            if ($self->node->tag === 'select') {
                FormControl::select($self->node, array_find(FormControl::options($self->node), static fn(Node $option) => FormControl::optionValue($option) === $text));
            } else {
                $self->node->setAttribute('value', $text);
            }
            $this->host->markChanged();
        });
        $this->getter($prototype, 'form', fn(JsNode $self) => $this->host->wrappers->wrap($self->node->closest('form')));
        $this->getter($prototype, 'options', fn(JsNode $self) => $this->host->wrappers->wrapAll(FormControl::options($self->node)));
        $this->getter($prototype, 'selectedIndex', static fn(JsNode $self) => (int) array_search(FormControl::selectedOption($self->node), FormControl::options($self->node), true), function (JsNode $self, mixed $value): void {
            FormControl::select($self->node, FormControl::options($self->node)[$this->integer($value)] ?? null);
            $this->host->markChanged();
        });
        $this->getter($prototype, 'elements', fn(JsNode $self) => $this->host->wrappers->wrapAll(self::search($self->node, static fn(Node $node) => in_array($node->tag, ['input', 'select', 'textarea', 'button'], true))));
        $this->method($prototype, 'submit', 0, function (JsNode $self): void {
            $url = Url::resolve($this->host->page->baseUrl, $self->node->attribute('action') ?? '');
            if (strtolower($self->node->attribute('method') ?? '') === 'post') {
                $this->fail('Error', 'form.submit() with POST is not supported');
            }
            $this->host->navigate(preg_replace('/[?#].*/s', '', $url) . '?' . FormControl::encodeForm($self->node, null));
        });
    }

    private function installActions(JsObject $prototype): void
    {
        $this->method($prototype, 'click', 0, function (JsNode $self): void {
            $event = new JsEvent($this->host->eventPrototype, 'click', ['bubbles' => true, 'cancelable' => true]);
            $isTickable = FormControl::isTickable($self->node);
            if ($this->host->events->dispatch($self, $event) && $isTickable) {
                FormControl::tick($self->node, $this->host->page->document);
                $this->host->events->dispatch($self, new JsEvent($this->host->eventPrototype, 'change', ['bubbles' => true]));
                $this->host->markChanged();
            } elseif (!$event->isDefaultPrevented && $self->node->tag === 'a' && $self->node->attribute('href') !== null) {
                $this->host->navigate($self->node->attribute('href'));
            }
        });
        foreach (['focus', 'blur'] as $name) {
            $this->method($prototype, $name, 0, fn(JsNode $self) => $this->host->events->dispatch($self, new JsEvent($this->host->eventPrototype, $name, [])));
        }
    }
}
