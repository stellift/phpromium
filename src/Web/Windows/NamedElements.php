<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\ScriptHost;

final class NamedElements
{
    private const NAMED_TAGS = ['embed' => true, 'form' => true, 'img' => true, 'object' => true];

    public function __construct(private readonly ScriptHost $host) {}

    public function find(string $name): ?JsObject
    {
        if (!isset(Node::$usedNames[$name])) {
            return null;
        }
        $nodes = $this->search($name);

        return match (count($nodes)) {
            0 => null,
            1 => $this->host->wrappers->wrap($nodes[0]),
            default => $this->host->wrappers->collection(fn() => $this->search($name)),
        };
    }

    /** @return list<Node> */
    private function search(string $name): array
    {
        return array_values(array_filter($this->host->page->document->descendants(), static fn(Node $node) => ($node->attributes['id'] ?? null) === $name
            || (isset(self::NAMED_TAGS[$node->tag]) && ($node->attributes['name'] ?? null) === $name)));
    }
}
