<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class AsyncYield
{
    public function __construct(public readonly mixed $value) {}
}
