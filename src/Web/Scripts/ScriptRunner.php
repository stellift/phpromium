<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Net\Url;
use Phpromium\Web\ScriptHost;
use WeakMap;

final class ScriptRunner
{
    private const SCRIPT_TYPES = [
        '', 'text/javascript', 'application/javascript', 'text/ecmascript', 'application/x-javascript', 'application/ecmascript', 'text/jscript', 'text/x-javascript',
    ];

    private const MODULE = 'module';
    private const IMPORT_MAP = 'importmap';

    public ?Node $current = null;
    public int $pending = 0;
    /** @var WeakMap<Node,true> */
    private WeakMap $started;
    /** @var WeakMap<Node,true> */
    private WeakMap $ordered;
    /** @var list<LoadingScript> */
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
        $type = self::typeOf($script);
        $isEmpty = $script->attribute('src') === null && $script->textContent() === '';
        $isSupported = $type === self::MODULE || $type === self::IMPORT_MAP || (in_array($type, self::SCRIPT_TYPES, true) && $script->attribute('nomodule') === null);
        if (isset($this->started[$script]) || $isEmpty || !$isSupported || !$this->host->isConnected($script)) {
            return false;
        }

        return $this->started[$script] = true;
    }

    private static function typeOf(Node $script): string
    {
        return strtolower(trim(explode(';', $script->attribute('type') ?? '')[0]));
    }

    public function isModule(Node $script): bool
    {
        return self::typeOf($script) === self::MODULE;
    }

    public function runsAtOnce(Node $script): bool
    {
        return self::typeOf($script) === self::IMPORT_MAP || ($script->attribute('src') === null && !$this->isModule($script));
    }

    public function scheduleInserted(Node $script): void
    {
        if (!$this->claim($script)) {
            return;
        }
        if ($this->runsAtOnce($script)) {
            $this->runNested($script);
            return;
        }
        $loading = $this->load($script);
        if (isset($this->ordered[$script]) && $script->attribute('async') === null) {
            $this->queue[] = $loading;
            $loading->whenReady(fn() => $this->host->tasks->schedule($this->runQueue(...), 0));
        } else {
            $this->runWhenLoaded($loading);
        }
    }

    public function runWhenLoaded(LoadingScript $script): void
    {
        $this->pending++;
        $script->whenReady(fn() => $this->host->tasks->schedule(function () use ($script): void {
            $this->pending--;
            $script->run();
        }, 0));
    }

    private function runQueue(): void
    {
        while ($this->queue !== [] && $this->queue[0]->isReady()) {
            array_shift($this->queue)->run();
        }
    }

    public function load(Node $script): LoadingScript
    {
        $reference = $script->attribute('src');
        $baseUrl = $this->host->page->baseUrl;
        if (!$this->isModule($script)) {
            return new ClassicScript($this->host, $script, $this->host->fetchResource($reference ?? '', 'script', ScriptCompilation::SCRIPT));
        }
        $modules = $this->host->moduleLoader;

        return new ModuleScript($this->host, $script, $reference === null ? $modules->loadInline($script->textContent(), $baseUrl) : $modules->load(Url::resolve($baseUrl, $reference)));
    }

    public function runInline(Node $script): void
    {
        $this->host->guard(fn() => $this->runNested($script));
    }

    public function runNested(Node $script): void
    {
        if (self::typeOf($script) === self::IMPORT_MAP) {
            $this->host->moduleLoader->importMap->add($script->textContent(), $this->host->page->baseUrl) || $this->host->engine->log('error', 'Import map is not valid JSON');
        } else {
            $this->execute($script, $script->textContent(), null);
        }
    }

    public function execute(Node $script, string $source, ?string $url): void
    {
        $previous = $this->current;
        $this->current = $script->root()->host === null ? $script : null;
        try {
            $this->host->engine->compile($source)->call($this->host->engine->realm->global, [$this->host->moduleLoader->importFunction($url)]);
        } catch (JsThrow $thrown) {
            $this->host->engine->reportUnhandled($thrown->value);
        } finally {
            $this->current = $previous;
        }
    }
}
