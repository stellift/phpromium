<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsArrayBuffer extends JsObject
{
    public function __construct(?JsObject $prototype, public string $bytes)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'ArrayBuffer';
    }
}
