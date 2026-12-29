<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;

final class JsNode extends JsObject
{
    public function __construct(?JsObject $prototype, public readonly Node $node)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return match ($this->node->tag) {
            Node::DOCUMENT => 'HTMLDocument',
            Node::TEXT => 'Text',
            default => 'HTMLElement',
        };
    }
}
