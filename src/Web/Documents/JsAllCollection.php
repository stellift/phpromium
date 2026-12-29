<?php

declare(strict_types=1);

namespace Phpromium\Web\Documents;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\UndetectableObject;
use Phpromium\Web\Nodes\JsNodeList;

final class JsAllCollection extends JsObject implements UndetectableObject
{
    public function __construct(?JsObject $prototype, private readonly JsNodeList $elements)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'HTMLAllCollection';
    }

    /** @return list<Node> */
    public function nodes(): array
    {
        return $this->elements->nodes();
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        return $this->elements->hasOwn($key) ? $this->elements->get($key) : parent::get($key, $receiver);
    }

    public function hasOwn(string|int $key): bool
    {
        return $this->elements->hasOwn($key);
    }

    /** @return list<string|int> */
    public function ownKeys(): array
    {
        return $this->elements->ownKeys();
    }
}
