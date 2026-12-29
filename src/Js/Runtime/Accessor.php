<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class Accessor
{
    public function __construct(
        public readonly ?JsFunction $getter,
        public readonly ?JsFunction $setter,
    ) {}
}
