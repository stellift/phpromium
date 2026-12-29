<?php

declare(strict_types=1);

namespace Phpromium\Shell;

final class Command
{
    public function __construct(public readonly CommandKind $kind, public readonly string $url = '', public readonly int $steps = 0) {}
}
