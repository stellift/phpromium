<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class PendingValue
{
    public function __construct(public string $property, public string $source) {}
}
