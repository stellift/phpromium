<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Dom\Node;
use Phpromium\Html\Text;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Net\Transfer;
use Phpromium\Web\ScriptHost;
use WeakMap;

final class ScriptRunner
{
    private const SCRIPT_TYPES = [
        '', 'text/javascript', 'application/javascript', 'text/ecmascript', 'application/x-javascript', 'application/ecmascript', 'text/jscript', 'text/x-javascript',
    ];

    public ?Node $current = null;
    public int $pending = 0;
    /** @var WeakMap<Node,true> */
    private WeakMap $started;
    /** @var WeakMap<Node,true> */
    private WeakMap $ordered;
    /** @var list<array{Node,Transfer}> */
    private array $queue = [];

    public function __construct(private readonly ScriptHost $host)
    {
        $this->started = new WeakMap();
        $this->ordered = new WeakMap();
    }

    public function disable(Node $root): void
    {
        foreach ($root->composedDescendants() as $node) {
            if ($node->tag === 'script') {
                $this->started[$node] = true;
            }
        }
    }

    public function preserveOrder(Node $script, bool $isOrdered): void
    {
        if ($isOrdered) {
            $this->ordered[$script] = true;
        } else {
            unset($this->ordered[$script]);
        }
    }

    public function isAsync(Node $script): bool
    {
        return $script->attribute('async') !== null || (!isset($this->started[$script]) && !isset($this->ordered[$script]));
    }

    public function claim(Node $script): bool
    {
        $type = strtolower(trim(explode(';', $script->attribute('type') ?? '')[0]));
        $isEmpty = $script->attribute('src') === null && $script->textContent() === '';
        if (isset($this->started[$script]) || $isEmpty || !$this->host->isConnected($script) || !in_array($type, self::SCRIPT_TYPES, true)) {
            return false;
        }

        return $this->started[$script] = true;
    }

    public function scheduleInserted(Node $script): void
    {
        if (!$this->claim($script)) {
            return;
        }
        if ($script->attribute('src') === null) {
            $this->runNested($script);
            return;
        }
        $transfer = $this->fetch($script);
        if (isset($this->ordered[$script]) && $script->attribute('async') === null) {
            $this->queue[] = [$script, $transfer];
            $transfer->whenDone(fn() => $this->host->tasks->schedule($this->runQueue(...), 0));
        } else {
            $this->runWhenLoaded($script, $transfer);
        }
    }

    public function runWhenLoaded(Node $script, Transfer $transfer): void
    {
        $this->pending++;
        $transfer->whenDone(fn() => $this->host->tasks->schedule(function () use ($script, $transfer): void {
            $this->pending--;
            $this->runLoaded($script, $transfer);
        }, 0));
    }

    private function runQueue(): void
    {
        while ($this->queue !== [] && $this->queue[0][1]->isDone()) {
            $this->runLoaded(...array_shift($this->queue));
        }
    }

    public function fetch(Node $script): Transfer
    {
        return $this->host->fetchResource($script->attribute('src') ?? '', 'script');
    }

    public function runLoaded(Node $script, Transfer $transfer): void
    {
        $response = $transfer->response;
        if ($response === null || $response->status >= 400) {
            $this->host->engine->log('error', $transfer->error?->getMessage() ?? "HTTP {$response->status} at {$response->url}");
            $this->host->fire($script, 'error');
            return;
        }
        $this->host->guard(fn() => $this->execute($script, Text::toUtf8($response->body)));
        $this->host->fire($script, 'load');
    }

    public function runInline(Node $script): void
    {
        $this->host->guard(fn() => $this->runNested($script));
    }

    public function runNested(Node $script): void
    {
        $this->execute($script, $script->textContent());
    }

    private function execute(Node $script, string $source): void
    {
        $previous = $this->current;
        $this->current = $script->root()->host === null ? $script : null;
        try {
            $this->host->engine->compile($source)->call($this->host->engine->realm->global, []);
        } catch (JsThrow $thrown) {
            $this->host->engine->reportUnhandled($thrown->value);
        } finally {
            $this->current = $previous;
        }
    }
}
