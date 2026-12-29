<?php

declare(strict_types=1);

namespace Phpromium\Web\Styles;

use Phpromium\Css\SupportsQuery;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class StyleBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $this->installDeclaration($this->interface('CSSStyleDeclaration'));
        $style = $this->prototype('CSSStyleDeclaration');
        foreach (['HTMLElement', 'SVGElement'] as $interface) {
            $create = fn(JsNode $self) => $self->facet('style', fn() => new JsStyle($style, $self->node, $this->host->tree));
            $this->getter($this->prototype($interface), 'style', $create, static fn(JsNode $self, mixed $value) => $create($self)->set('cssText', $value));
        }
        $this->method($global, 'getComputedStyle', 1, function (mixed $self, array $arguments) use ($style): JsStyle {
            $node = $this->requireNode($arguments[0] ?? null);
            $pseudo = is_string($arguments[1] ?? null) ? ltrim($arguments[1], ':') : '';

            return new JsStyle($style, $node, $this->host->tree, function () use ($node, $pseudo): Node {
                $this->host->refreshLayout();

                return match ($pseudo) {
                    'before' => $node->before,
                    'after' => $node->after,
                    default => $node,
                } ?? new Node('span');
            });
        });
        $this->installSheets();
        $this->installSupport($global);
    }

    private function installDeclaration(JsObject $prototype): void
    {
        $this->getter($prototype, 'cssText', static fn(JsStyle $self) => $self->text(), static fn(JsStyle $self, mixed $value) => $self->set('cssText', $value));
        $this->getter($prototype, 'length', static fn(JsStyle $self) => count($self->names()));
        $this->getter($prototype, 'parentRule', static fn() => JsNull::Null);
        $name = fn(mixed $value) => str_starts_with($this->string($value), '--') ? $this->string($value) : strtolower($this->string($value));
        $this->method($prototype, 'item', 1, fn(JsStyle $self, array $arguments) => $self->names()[$this->integer($arguments[0] ?? null)] ?? '');
        $this->method($prototype, 'getPropertyValue', 1, static fn(JsStyle $self, array $arguments) => $self->read($name($arguments[0] ?? null)));
        $this->method($prototype, 'getPropertyPriority', 1, static fn(JsStyle $self, array $arguments) => $self->priority($name($arguments[0] ?? null)));
        $this->method($prototype, 'setProperty', 2, function (JsStyle $self, array $arguments) use ($name): void {
            $value = $arguments[1] ?? null;
            $self->write($name($arguments[0] ?? null), $value === null || $value === JsNull::Null ? '' : $this->string($value), ($arguments[2] ?? '') === 'important' ? 'important' : '');
        });
        $this->method($prototype, 'removeProperty', 1, static function (JsStyle $self, array $arguments) use ($name): string {
            $previous = $self->read($name($arguments[0] ?? null));
            $self->write($name($arguments[0] ?? null), '');
            return $previous;
        });
    }

    private function installSheets(): void
    {
        $this->interface('StyleSheet');
        $prototype = $this->interface('CSSStyleSheet', 'StyleSheet', fn() => $this->createSheet(JsNull::Null, ''));
        $this->interface('CSSRule');
        $this->interface('CSSStyleRule', 'CSSRule');
        $rules = fn(JsStyleSheet $self) => $this->engine->newArray(array_map(fn(string $text) => $this->createRule($text, $self), $self->rules()));
        foreach (['cssRules', 'rules'] as $name) {
            $this->getter($prototype, $name, $rules);
        }
        $this->getter($prototype, 'ownerNode', static fn(JsStyleSheet $self) => $self->owner);
        $this->getter($prototype, 'type', static fn() => 'text/css');
        $this->getter($prototype, 'href', static fn(JsStyleSheet $self) => $self->owner instanceof JsNode && $self->owner->node->tag === 'link' ? $self->owner->get('href') : JsNull::Null);
        $this->getter($prototype, 'disabled', static fn(JsStyleSheet $self) => $self->isDisabled, static function (JsStyleSheet $self, mixed $value): void {
            $self->isDisabled = Conversions::truthy($value);
            $self->notify();
        });
        $this->method($prototype, 'insertRule', 1, function (JsStyleSheet $self, array $arguments): int {
            $index = $this->integer($arguments[1] ?? 0);
            $self->insert($this->string($arguments[0] ?? null), $index);
            return $index;
        });
        foreach (['deleteRule', 'removeRule'] as $name) {
            $this->method($prototype, $name, 1, fn(JsStyleSheet $self, array $arguments) => $self->remove($this->integer($arguments[0] ?? 0)));
        }
        $this->method($prototype, 'addRule', 2, fn(JsStyleSheet $self, array $arguments) => $self->insert("{$this->string($arguments[0] ?? '')} { {$this->string($arguments[1] ?? '')} }", count($self->rules())));
        $this->method($prototype, 'replaceSync', 1, fn(JsStyleSheet $self, array $arguments) => $self->replace($this->string($arguments[0] ?? '')));
        $this->method($prototype, 'replace', 1, function (JsStyleSheet $self, array $arguments): JsPromise {
            $self->replace($this->string($arguments[0] ?? ''));
            return JsPromise::resolved($this->engine, $self);
        });
        $this->installOwners();
    }

    private function createSheet(mixed $owner, string $text): JsStyleSheet
    {
        return new JsStyleSheet($this->prototype('CSSStyleSheet'), $owner, $text);
    }

    private function createRule(string $text, JsStyleSheet $sheet): JsObject
    {
        $isGroup = str_starts_with($text, '@');

        return $this->engine->newObject([
            'cssText' => $text, 'selectorText' => $isGroup ? null : trim(explode('{', $text, 2)[0]), 'type' => $isGroup ? 4 : 1,
            'parentStyleSheet' => $sheet, 'parentRule' => JsNull::Null,
        ], $this->prototype($isGroup ? 'CSSRule' : 'CSSStyleRule'));
    }

    private function installOwners(): void
    {
        foreach (['HTMLStyleElement', 'HTMLLinkElement'] as $interface) {
            $this->getter($this->prototype($interface), 'sheet', fn(JsNode $self) => $this->host->isConnected($self->node) ? $this->sheetOf($self) : JsNull::Null);
        }
        $document = $this->prototype('Document');
        foreach ([$document, $this->prototype('ShadowRoot')] as $prototype) {
            $this->getter($prototype, 'styleSheets', fn(JsNode $self) => $this->engine->newArray(array_map(
                fn(Node $node) => $this->sheetOf($this->wrap($node)),
                self::search($self->node, static fn(Node $node) => $node->tag === 'style' || ($node->tag === 'link' && strtolower($node->attribute('rel') ?? '') === 'stylesheet')),
            )));
            $this->getter($prototype, 'adoptedStyleSheets', fn(JsNode $self) => $self->facet('adoptedStyleSheets', fn() => $this->engine->newArray()), $this->adopt(...));
        }
    }

    private function sheetOf(JsNode $owner): JsStyleSheet
    {
        $text = $owner->node->tag === 'style' ? $owner->node->textContent() : '';

        return $owner->facet('sheet:' . md5($text), function () use ($owner, $text): JsStyleSheet {
            $sheet = $this->createSheet($owner, $text);
            $sheet->adopters[] = function () use ($owner, $sheet): void {
                $owner->node->styleText = $sheet->text();
                $this->host->markChanged();
            };
            return $sheet;
        });
    }

    private function adopt(JsNode $self, mixed $value): void
    {
        $sheets = array_filter($this->engine->iteration->toList($value), static fn(mixed $sheet) => $sheet instanceof JsStyleSheet);
        $update = function () use ($self, $sheets): void {
            $self->node->adoptedStyles = array_values(array_map(static fn(JsStyleSheet $sheet) => $sheet->text(), $sheets));
            $this->host->markChanged();
        };
        $current = $self->facet('adoptedStyleSheets', fn() => $this->engine->newArray());
        $current->replaceElements(array_values($sheets));
        foreach ($sheets as $sheet) {
            $sheet->adopters[spl_object_id($self)] = $update;
        }
        $update();
    }

    private function installSupport(JsObject $global): void
    {
        $css = $this->engine->newObject();
        $global->define('CSS', $css, JsObject::HIDDEN);
        $this->method($css, 'escape', 1, fn(mixed $self, array $arguments) => preg_replace('/^(-?)(\d)/', '$1\\\\3$2 ', preg_replace('/[^\w\-\x80-\xff]/', '\\\\$0', $this->string($arguments[0] ?? null))));
        $this->method($css, 'supports', 1, function (mixed $self, array $arguments): bool {
            $condition = $this->string($arguments[0] ?? null);
            return isset($arguments[1]) ? SupportsQuery::supports($condition, $this->string($arguments[1])) : SupportsQuery::matches($condition);
        });
    }
}
