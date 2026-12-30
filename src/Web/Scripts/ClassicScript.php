<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Html\Text;
use Phpromium\Net\Transfer;
use Phpromium\Web\ScriptHost;

final class ClassicScript implements LoadingScript
{
    private const POLL_INTERVAL = 0.005;

    public function __construct(private readonly ScriptHost $host, private readonly Node $element, private readonly Transfer $transfer)
    {
        $transfer->whenDone(static fn(Transfer $transfer) => ScriptCompilation::start($transfer, ScriptCompilation::SCRIPT));
    }

    public function isReady(): bool
    {
        return $this->transfer->isDone() && !ScriptCompilation::isRunning($this->transfer);
    }

    public function whenReady(Closure $listener): void
    {
        $this->transfer->whenDone(fn() => $this->waitForCompilation($listener));
    }

    private function waitForCompilation(Closure $listener): void
    {
        if ($this->isReady()) {
            $listener();
        } else {
            $this->host->tasks->schedule(fn() => $this->waitForCompilation($listener), self::POLL_INTERVAL);
        }
    }

    public function run(): void
    {
        $response = $this->transfer->response;
        if ($response === null || $response->status >= 400) {
            $this->host->engine->log('error', $this->transfer->error?->getMessage() ?? "HTTP {$response->status} at {$response->url}");
            $this->host->fire($this->element, 'error');
            return;
        }
        $this->host->guard(fn() => $this->host->scripts->execute($this->element, Text::toUtf8($response->body), $response->url));
        $this->host->fire($this->element, 'load');
    }
}
