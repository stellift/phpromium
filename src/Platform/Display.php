<?php

declare(strict_types=1);

namespace Phpromium\Platform;

use Phpromium\Graphics\Canvas;

interface Display
{
    public int $width { get; }
    public int $height { get; }

    public function setTitle(string $title): void;

    public function present(Canvas $canvas): void;

    /** @return list<string|int>|null */
    public function nextEvent(float $wait): ?array;
}
