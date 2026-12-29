<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Web\InterfaceRegistry;

final class NodeWrappers
{
    private const INTERFACES = [
        Node::TEXT => 'Text', Node::COMMENT => 'Comment', Node::DOCTYPE => 'DocumentType', Node::DOCUMENT => 'HTMLDocument',
        Node::FRAGMENT => 'DocumentFragment', Node::SHADOW_ROOT => 'ShadowRoot',
    ];

    /** @var array<string,true> */
    private readonly array $plainTags;

    public function __construct(private readonly InterfaceRegistry $interfaces)
    {
        $this->plainTags = array_fill_keys(HtmlInterfaces::PLAIN_TAGS, true);
    }

    public static function isCustomName(string $tag): bool
    {
        return str_contains($tag, '-') && preg_match('/^[a-z][^A-Z\s\/>\0]*$/', $tag) === 1;
    }

    public function wrap(?Node $node): JsNode|JsNull
    {
        if ($node === null) {
            return JsNull::Null;
        }

        return $node->wrapper ??= new JsNode($this->interfaces->prototype($this->interfaceOf($node)), $node);
    }

    private function interfaceOf(Node $node): string
    {
        return match (true) {
            !$node->isElement() => self::INTERFACES[$node->tag],
            $node->isHtml() => HtmlInterfaces::TAGS[$node->tag] ?? (isset($this->plainTags[$node->tag]) || self::isCustomName($node->tag) ? 'HTMLElement' : 'HTMLUnknownElement'),
            $node->namespace === Node::SVG_NAMESPACE => HtmlInterfaces::SVG_TAGS[$node->tag] ?? 'SVGElement',
            default => 'Element',
        };
    }

    /** @param Closure(): list<Node> $source */
    public function nodeList(Closure $source): JsNodeList
    {
        return new JsNodeList($this->interfaces->prototype('NodeList'), $this, $source, false);
    }

    /** @param list<Node> $nodes */
    public function staticList(array $nodes): JsNodeList
    {
        return $this->nodeList(static fn() => $nodes);
    }

    /** @param Closure(): list<Node> $source */
    public function collection(Closure $source, string $interface = 'HTMLCollection'): JsNodeList
    {
        return new JsNodeList($this->interfaces->prototype($interface), $this, $source, true);
    }
}
