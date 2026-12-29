<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Closure;

interface LoadingScript
{
    public function isReady(): bool;

    /** @param Closure(): void $listener */
    public function whenReady(Closure $listener): void;

    public function run(): void;
}
