<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsDataView extends JsObject
{
    public function __construct(?JsObject $prototype, public readonly JsArrayBuffer $buffer, public readonly int $byteOffset, public readonly int $byteLength)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'DataView';
    }
}
