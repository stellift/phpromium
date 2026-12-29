<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Shell\Icons\Icon;

final class Suggestion
{
    public function __construct(
        public readonly Icon $icon,
        public readonly string $title,
        public readonly string $detail,
        public readonly string $action,
        public readonly string $url,
        public readonly ?int $tab = null,
    ) {}
}
