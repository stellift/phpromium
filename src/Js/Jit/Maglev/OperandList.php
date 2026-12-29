<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

final readonly class OperandList
{
    /** @param array<int|string,mixed> $values */
    public function __construct(public array $values) {}
}
