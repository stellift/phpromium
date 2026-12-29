<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

final class Subgrid
{
    public function __construct(public readonly ?InheritedTracks $rows = null, public readonly ?InheritedTracks $columns = null) {}
}
