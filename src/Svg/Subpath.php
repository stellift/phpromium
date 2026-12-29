<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class Subpath
{
    /** @param list<array{float,float}> $points */
    public function __construct(public array $points, public bool $isClosed = false) {}
}
