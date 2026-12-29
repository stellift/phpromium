<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsDate extends JsObject
{
    public function __construct(?JsObject $prototype, public int|float $time)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'Date';
    }
}
