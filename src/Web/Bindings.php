<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Closure;
use Phpromium\Css\Selector;
use Phpromium\Dom\Node;
use Phpromium\Js\Builtins\BuiltinSet;
use Phpromium\Js\Runtime\JsObject;

abstract class Bindings extends BuiltinSet
{
    private const PSEUDO_CLASSES = [
        'active', 'after', 'any-link', 'before', 'checked', 'default', 'disabled', 'empty', 'enabled', 'first-child', 'first-letter', 'first-line',
        'first-of-type', 'focus', 'focus-visible', 'focus-within', 'has', 'hover', 'in-range', 'invalid', 'is', 'lang', 'last-child', 'last-of-type',
        'link', 'not', 'nth-child', 'nth-last-child', 'nth-last-of-type', 'nth-of-type', 'only-child', 'only-of-type', 'optional', 'out-of-range',
        'placeholder', 'read-only', 'read-write', 'required', 'root', 'scope', 'target', 'valid', 'visited', 'where',
    ];

    public function __construct(protected readonly ScriptHost $host)
    {
        parent::__construct($host->engine);
    }

    protected function interface(JsObject $global, string $name, JsObject $prototype): void
    {
        $this->constructor($global, $name, 0, $prototype, fn() => $this->fail('TypeError', 'Illegal constructor'));
    }

    protected function reflect(JsObject $prototype, string $property, string $attribute): void
    {
        $this->getter($prototype, $property, static fn(JsNode $self) => $self->node->attribute($attribute) ?? '', function (JsNode $self, mixed $value) use ($attribute): void {
            $self->node->setAttribute($attribute, $this->string($value));
            $this->host->markChanged();
        });
    }

    protected function reflectBoolean(JsObject $prototype, string $property, string $attribute): void
    {
        $this->getter(
            $prototype,
            $property,
            static fn(JsNode $self) => $self->node->attribute($attribute) !== null,
            fn(JsNode $self, mixed $value) => $this->toggleAttribute($self->node, $attribute, \Phpromium\Js\Runtime\Conversions::truthy($value)),
        );
    }

    protected function toggleAttribute(Node $node, string $attribute, bool $isPresent): void
    {
        $isPresent ? $node->setAttribute($attribute, '') : $node->removeAttribute($attribute);
        $this->host->markChanged();
    }

    /** @return Closure(Node): bool */
    protected function selectorTest(mixed $source): Closure
    {
        $selectors = self::hasUnknownPseudo($this->string($source)) ? null : Selector::parseList($this->string($source));
        if ($selectors === null || $selectors === []) {
            $this->fail('SyntaxError', "'{$this->string($source)}' is not a valid selector");
        }

        return static fn(Node $node) => $node->isElement() && array_any($selectors, static fn(Selector $selector) => $selector->matches($node));
    }

    private static function hasUnknownPseudo(string $selector): bool
    {
        $bare = preg_replace('/\\\\.|"[^"]*"|\'[^\']*\'|\[[^\]]*\]/s', '', $selector);
        preg_match_all('/::?([\w-]+)/', $bare, $matches);

        return array_diff(array_map(strtolower(...), $matches[1]), self::PSEUDO_CLASSES) !== [];
    }

    protected function installQueries(JsObject $prototype): void
    {
        $wrappers = $this->host->wrappers;
        $this->method($prototype, 'querySelector', 1, function (JsNode $self, array $arguments) use ($wrappers): mixed {
            $test = $this->selectorTest($arguments[0] ?? null);
            return $wrappers->wrap(array_find(array_slice($self->node->descendants(), 1), $test));
        });
        $this->method($prototype, 'querySelectorAll', 1, fn(JsNode $self, array $arguments) => $wrappers->wrapAll(self::search($self->node, $this->selectorTest($arguments[0] ?? null))));
        $this->method($prototype, 'getElementsByTagName', 1, function (JsNode $self, array $arguments) use ($wrappers): JsObject {
            $tag = strtolower($this->string($arguments[0] ?? null));
            return $wrappers->wrapAll(self::search($self->node, static fn(Node $node) => $node->isElement() && ($tag === '*' || $node->tag === $tag)));
        });
        $this->method($prototype, 'getElementsByClassName', 1, function (JsNode $self, array $arguments) use ($wrappers): JsObject {
            $classes = preg_split('/\s+/', $this->string($arguments[0] ?? null), -1, PREG_SPLIT_NO_EMPTY);
            return $wrappers->wrapAll(self::search($self->node, static fn(Node $node) => $classes !== [] && array_diff($classes, array_map(strval(...), array_keys($node->classes()))) === []));
        });
    }

    /** @return list<Node> */
    protected static function search(Node $root, Closure $test): array
    {
        return array_values(array_filter(array_slice($root->descendants(), 1), $test));
    }
}
