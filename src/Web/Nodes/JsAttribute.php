<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;

final class JsAttribute extends JsObject
{
    public function __construct(?JsObject $prototype, public readonly string $name, public ?Node $owner, private string $detachedValue = '')
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'Attr';
    }

    public function value(): string
    {
        return $this->owner?->attribute($this->name) ?? $this->detachedValue;
    }

    public function detach(): void
    {
        $this->detachedValue = $this->value();
        $this->owner = null;
    }

    public function setDetachedValue(string $value): void
    {
        $this->detachedValue = $value;
    }
}
