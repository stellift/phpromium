<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Inspector;
use Phpromium\Web\ScriptHost;

final class ModuleScript implements LoadingScript
{
    public function __construct(private readonly ScriptHost $host, private readonly Node $element, private readonly ModuleGraphLoad $graph) {}

    public function isReady(): bool
    {
        return $this->graph->isReady();
    }

    public function whenReady(Closure $listener): void
    {
        $this->graph->whenReady($listener);
    }

    public function run(): void
    {
        $failure = $this->graph->failure;
        if ($failure?->isUnavailable) {
            $this->host->engine->log('error', Inspector::format($failure->error));
            $this->host->fire($this->element, 'error');
            return;
        }
        $this->host->guard(fn() => $failure === null
            ? $this->host->moduleLoader->evaluate($this->graph)->subscribe(static fn() => null, $this->host->engine->reportUnhandled(...))
            : $this->host->engine->reportUnhandled($failure->error));
        if ($this->element->attribute('src') !== null) {
            $this->host->fire($this->element, 'load');
        }
    }
}
