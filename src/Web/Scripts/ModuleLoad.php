<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Closure;
use Phpromium\Js\Modules\Module;

final class ModuleLoad
{
    public private(set) ?Module $module = null;
    /** @var list<ModuleLoad> */
    public private(set) array $dependencies = [];
    public private(set) mixed $error = null;
    public private(set) bool $isUnavailable = false;
    public private(set) bool $isSettled = false;
    /** @var list<Closure(): void> */
    private array $listeners = [];

    /** @param list<ModuleLoad> $dependencies */
    public function succeed(Module $module, array $dependencies): void
    {
        $this->module = $module;
        $this->dependencies = $dependencies;
        $this->settle();
    }

    public function fail(mixed $error, bool $isUnavailable): void
    {
        $this->error = $error;
        $this->isUnavailable = $isUnavailable;
        $this->settle();
    }

    /** @param Closure(): void $listener */
    public function whenSettled(Closure $listener): void
    {
        $this->isSettled ? $listener() : $this->listeners[] = $listener;
    }

    private function settle(): void
    {
        $this->isSettled = true;
        [$listeners, $this->listeners] = [$this->listeners, []];
        foreach ($listeners as $listener) {
            $listener();
        }
    }
}
