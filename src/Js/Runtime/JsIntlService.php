<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsIntlService extends JsObject
{
    public ?NativeFunction $boundMethod = null;

    public function __construct(?JsObject $prototype, public readonly object $service)
    {
        parent::__construct($prototype);
    }
}
