<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Web\Elements\CustomElementDefinition;

final class JsNode extends JsObject
{
    public ?CustomElementDefinition $definition = null;
    public bool $hasFailedUpgrade = false;
    public bool $isConnected = false;
    /** @var array<string,mixed> */
    public array $mediaState = [];
    /** @var array<string,JsObject> */
    private array $facets = [];

    public function __construct(?JsObject $prototype, public readonly Node $node)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        $tag = $this->get(JsSymbol::TO_STRING_TAG);

        return is_string($tag) ? $tag : 'HTMLElement';
    }

    /** @param Closure(): JsObject $create */
    public function facet(string $name, Closure $create): JsObject
    {
        return $this->facets[$name] ??= $create();
    }
}
