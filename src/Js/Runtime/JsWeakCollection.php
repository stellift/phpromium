<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use WeakMap;

final class JsWeakCollection extends JsObject
{
    /** @var WeakMap<object,array{mixed}> */
    public readonly WeakMap $entries;

    public function __construct(?JsObject $prototype, private readonly string $className)
    {
        parent::__construct($prototype);
        $this->entries = new WeakMap();
    }

    public function className(): string
    {
        return $this->className;
    }
}
