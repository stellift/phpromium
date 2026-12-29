<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Exception;

final class JsThrow extends Exception
{
    public function __construct(public readonly mixed $value)
    {
        parent::__construct('JavaScript exception');
    }
}
