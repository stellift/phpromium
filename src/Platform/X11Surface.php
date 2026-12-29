<?php

declare(strict_types=1);

namespace Phpromium\Platform;

interface X11Surface
{
    /** @param list<string> $rows */
    public function present(array $rows, int $left, int $top): void;

    public function arrange(int $width, int $height, FrameMargins $margins): void;

    public function dress(FrameLook $look): void;

    public function invalidate(): void;
}
