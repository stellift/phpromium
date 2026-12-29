<?php

declare(strict_types=1);

namespace Phpromium\Platform;

interface ManagedWindow
{
    public function minimize(): void;

    public function toggleMaximized(): void;

    public function toggleFullScreen(): void;

    public function startMove(): void;

    public function showMenu(): void;

    public function dress(FrameLook $look): void;
}
