<?php

declare(strict_types=1);

namespace Phpromium\Web\Traversal;

use Phpromium\Dom\Node;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Nodes\NodeWrappers;

final readonly class NodeFilter
{
    public const ACCEPT = 1;
    public const REJECT = 2;
    public const SKIP = 3;
    private const NODE_TYPES = [Node::TEXT => 3, Node::COMMENT => 8, Node::DOCUMENT => 9, Node::DOCTYPE => 10, Node::FRAGMENT => 11, Node::SHADOW_ROOT => 11];

    public function __construct(private Engine $engine, private NodeWrappers $wrappers, public int $whatToShow, public mixed $callback) {}

    public function test(Node $node): int
    {
        $type = self::NODE_TYPES[$node->tag] ?? 1;
        if (($this->whatToShow & (1 << ($type - 1))) === 0) {
            return self::SKIP;
        }
        if (!$this->callback instanceof JsObject) {
            return self::ACCEPT;
        }
        $wrapper = $this->wrappers->wrap($node);
        $result = $this->callback instanceof JsFunction
            ? $this->callback->call(null, [$wrapper])
            : $this->engine->call($this->callback->get('acceptNode'), $this->callback, [$wrapper], 'acceptNode');

        return $this->engine->conversions->toInteger($result);
    }
}
