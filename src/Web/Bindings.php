<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Closure;
use Phpromium\Css\Selector;
use Phpromium\Dom\Node;
use Phpromium\Js\Builtins\BuiltinSet;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Nodes\JsNode;

abstract class Bindings extends BuiltinSet
{
    /** @var array<string,list<Selector>> */
    private static array $selectors = [];

    public function __construct(protected readonly ScriptHost $host)
    {
        parent::__construct($host->engine);
    }

    protected function interface(string $name, ?string $parent = null, ?Closure $construct = null, int $arity = 0): JsObject
    {
        return $this->host->interfaces->define($name, $parent, $construct, $arity);
    }

    protected function prototype(string $name): JsObject
    {
        return $this->host->interfaces->prototype($name);
    }

    protected function wrap(?Node $node): JsNode|JsNull
    {
        return $this->host->wrappers->wrap($node);
    }

    protected function requireNode(mixed $value): Node
    {
        return $value instanceof JsNode ? $value->node : $this->fail('TypeError', "parameter is not of type 'Node'.");
    }

    protected function optionalNode(mixed $value): ?Node
    {
        return $value === null || $value === JsNull::Null ? null : $this->requireNode($value);
    }

    protected static function nullable(?string $value): string|JsNull
    {
        return $value ?? JsNull::Null;
    }

    /** @return Closure(Node): bool */
    protected function selectorTest(mixed $source): Closure
    {
        $text = $this->string($source);
        $selectors = self::$selectors[$text] ??= $this->parseSelectors($text);

        return static fn(Node $node) => $node->isElement() && array_any($selectors, static fn(Selector $selector) => $selector->matches($node));
    }

    /** @return non-empty-list<Selector> */
    private function parseSelectors(string $source): array
    {
        $selectors = Selector::parseList($source);
        if ($selectors === null || $selectors === []) {
            $this->host->exceptions->throw('SyntaxError', "'$source' is not a valid selector.");
        }

        return $selectors;
    }

    /**
     * @param Closure(Node): bool $test
     * @return list<Node>
     */
    protected static function search(Node $root, Closure $test): array
    {
        return array_values(array_filter(array_slice($root->descendants(), 1), $test));
    }
}
