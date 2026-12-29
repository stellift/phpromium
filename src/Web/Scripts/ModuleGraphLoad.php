<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Closure;
use Phpromium\Js\Modules\Module;

final class ModuleGraphLoad
{
    private int $pending = 0;
    /** @var array<int,ModuleLoad> */
    private array $loads = [];
    /** @var list<Closure(): void> */
    private array $listeners = [];
    public private(set) ?ModuleLoad $failure = null;

    public function __construct(private readonly ModuleLoad $root)
    {
        $this->visit($root);
    }

    private function visit(ModuleLoad $load): void
    {
        if (isset($this->loads[spl_object_id($load)])) {
            return;
        }
        $this->loads[spl_object_id($load)] = $load;
        $this->pending++;
        $load->whenSettled(function () use ($load): void {
            if ($load->module === null) {
                $this->failure ??= $load;
            }
            array_map($this->visit(...), $load->dependencies);
            if (--$this->pending === 0) {
                $this->finish();
            }
        });
    }

    private function finish(): void
    {
        if ($this->failure === null) {
            foreach ($this->loads as $load) {
                $load->module->dependencies = array_map(static fn(ModuleLoad $dependency) => $dependency->module, $load->dependencies);
            }
        }
        [$listeners, $this->listeners] = [$this->listeners, []];
        foreach ($listeners as $listener) {
            $listener();
        }
    }

    public function isReady(): bool
    {
        return $this->pending === 0;
    }

    /** @param Closure(): void $listener */
    public function whenReady(Closure $listener): void
    {
        $this->isReady() ? $listener() : $this->listeners[] = $listener;
    }

    public function module(): Module
    {
        return $this->root->module;
    }
}
