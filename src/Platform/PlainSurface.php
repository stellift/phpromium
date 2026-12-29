<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class PlainSurface implements X11Surface
{
    public function __construct(private readonly X11Drawable $window) {}

    public function present(array $rows, int $left, int $top): void
    {
        $this->window->put($rows, $left, $top);
    }

    public function arrange(int $width, int $height, FrameMargins $margins): void {}

    public function dress(FrameLook $look): void {}

    public function invalidate(): void {}
}
