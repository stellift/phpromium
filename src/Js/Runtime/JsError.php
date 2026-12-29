<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsError extends JsObject
{
    public function className(): string
    {
        return 'Error';
    }
}
