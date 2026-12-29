<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Web\Nodes\JsNode;

final class CustomElementDefinition
{
    /** @var list<?JsNode> */
    public array $constructionStack = [];

    /**
     * @param array<string,JsFunction> $callbacks
     * @param array<string,int> $observedAttributes
     */
    public function __construct(
        public readonly string $name,
        public readonly string $localName,
        public readonly JsFunction $constructor,
        public readonly array $callbacks,
        public readonly array $observedAttributes,
    ) {}
}
