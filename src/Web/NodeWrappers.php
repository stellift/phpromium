<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Dom\Node;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use WeakMap;

final class NodeWrappers
{
    public readonly JsObject $eventTargetPrototype;
    public readonly JsObject $nodePrototype;
    public readonly JsObject $textPrototype;
    public readonly JsObject $fragmentPrototype;
    public readonly JsObject $documentPrototype;
    public readonly JsObject $elementPrototype;
    public readonly JsObject $htmlElementPrototype;

    private const TAG_INTERFACES = [
        'a' => 'Anchor', 'body' => 'Body', 'button' => 'Button', 'canvas' => 'Canvas', 'div' => 'Div', 'form' => 'Form', 'iframe' => 'IFrame',
        'img' => 'Image', 'input' => 'Input', 'li' => 'LI', 'link' => 'Link', 'option' => 'Option', 'p' => 'Paragraph', 'script' => 'Script',
        'select' => 'Select', 'span' => 'Span', 'style' => 'Style', 'table' => 'Table', 'template' => 'Template', 'textarea' => 'TextArea',
        'ul' => 'UList', 'video' => 'Video',
    ];

    /** @var array<string,JsObject> */
    public readonly array $tagPrototypes;
    /** @var WeakMap<Node,JsNode> */
    private WeakMap $wrappers;

    public function __construct(private readonly Engine $engine)
    {
        $this->wrappers = new WeakMap();
        $this->eventTargetPrototype = $engine->newObject();
        $this->nodePrototype = new JsObject($this->eventTargetPrototype);
        $this->textPrototype = new JsObject($this->nodePrototype);
        $this->fragmentPrototype = new JsObject($this->nodePrototype);
        $this->documentPrototype = new JsObject($this->nodePrototype);
        $this->elementPrototype = new JsObject($this->nodePrototype);
        $this->htmlElementPrototype = new JsObject($this->elementPrototype);
        $this->tagPrototypes = array_map(fn() => new JsObject($this->htmlElementPrototype), self::TAG_INTERFACES);
    }

    public static function interfaceName(string $tag): string
    {
        return 'HTML' . self::TAG_INTERFACES[$tag] . 'Element';
    }

    public function wrap(?Node $node): JsNode|JsNull
    {
        if ($node === null) {
            return JsNull::Null;
        }

        return $this->wrappers[$node] ??= new JsNode($this->prototypeOf($node), $node);
    }

    private function prototypeOf(Node $node): JsObject
    {
        return match ($node->tag) {
            Node::TEXT => $this->textPrototype,
            Node::DOCUMENT => $this->documentPrototype,
            Node::FRAGMENT => $this->fragmentPrototype,
            default => $this->tagPrototypes[$node->tag] ?? $this->htmlElementPrototype,
        };
    }

    /** @param list<Node> $nodes */
    public function wrapAll(array $nodes): JsArray
    {
        return $this->engine->newArray(array_map($this->wrap(...), $nodes));
    }
}
