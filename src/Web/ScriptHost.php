<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Closure;
use Phpromium\Browser\History;
use Phpromium\Browser\Page;
use Phpromium\Dom\Node;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\ScriptAborted;
use Phpromium\Layout\HitTester;
use RuntimeException;
use WeakMap;

final class ScriptHost
{
    private const SCRIPT_TYPES = ['', 'text/javascript', 'application/javascript', 'text/ecmascript', 'application/x-javascript'];
    private const SCRIPT_TIMEOUT = 8;
    private const BINDINGS = [EventBindings::class, NodeBindings::class, ElementBindings::class, DocumentBindings::class, WindowBindings::class];

    public readonly Engine $engine;
    public readonly NodeWrappers $wrappers;
    public readonly EventDispatcher $events;
    public readonly TaskQueue $tasks;
    public readonly JsObject $eventPrototype;
    public ?Node $currentScript = null;
    public string $readyState = 'loading';
    public float $scroll = 0;

    /** @var WeakMap<Node,true> */
    private WeakMap $startedScripts;
    private bool $isChanged = false;
    private bool $needsRefresh = false;
    private string|int|null $navigation = null;
    private ?float $scrollRequest = null;
    private bool $isAborted = false;

    public function __construct(public readonly Page $page, public readonly History $history)
    {
        $this->engine = new Engine(static function (string $level, string $message): void {
            fwrite(STDERR, "js $level: $message\n");
        });
        $this->wrappers = new NodeWrappers($this->engine);
        $this->events = new EventDispatcher($this->engine, $this->wrappers);
        $this->tasks = new TaskQueue();
        $this->eventPrototype = $this->engine->newObject();
        $this->startedScripts = new WeakMap();
        foreach (self::BINDINGS as $class) {
            (new $class($this))->install($this->engine->realm->global);
        }
    }

    public function runPageScripts(): void
    {
        $scripts = array_values(array_filter($this->page->document->descendants(), static fn(Node $node) => $node->tag === 'script'));
        $isDeferred = static fn(Node $node) => $node->attribute('src') !== null && ($node->attribute('defer') !== null || $node->attribute('async') !== null);
        foreach ([...array_filter($scripts, static fn(Node $node) => !$isDeferred($node)), ...array_filter($scripts, $isDeferred)] as $script) {
            $this->startScript($script);
        }
        $this->readyState = 'interactive';
        $this->dispatch($this->page->document, 'DOMContentLoaded', ['cancelable' => false]);
        $this->readyState = 'complete';
        $this->dispatchToWindow('load');
    }

    public function disableScripts(Node $root): void
    {
        foreach ($root->descendants() as $node) {
            if ($node->tag === 'script') {
                $this->startedScripts[$node] = true;
            }
        }
    }

    public function scheduleInsertedScripts(Node $root): void
    {
        foreach ($root->descendants() as $node) {
            if ($node->tag === 'script' && !isset($this->startedScripts[$node])) {
                $this->tasks->schedule(fn() => $this->startScript($node), 0);
            }
        }
    }

    private function startScript(Node $script): void
    {
        $type = strtolower(trim($script->attribute('type') ?? ''));
        $isAttached = $this->page->document->contains($script);
        if (isset($this->startedScripts[$script]) || !$isAttached || !in_array($type, self::SCRIPT_TYPES, true)) {
            return;
        }
        $this->startedScripts[$script] = true;
        $source = $script->attribute('src');
        try {
            $code = $source === null ? $script->textContent() : $this->page->resources->load($this->page->baseUrl, $source, self::SCRIPT_TIMEOUT)->body;
        } catch (RuntimeException $error) {
            $this->engine->log('error', $error->getMessage());
            $this->dispatch($script, 'error', ['bubbles' => false]);
            return;
        }
        $this->currentScript = $script;
        $this->guard(fn() => $this->engine->evaluate($code));
        $this->currentScript = null;
        if ($source !== null) {
            $this->dispatch($script, 'load', ['bubbles' => false]);
        }
    }

    public function guard(Closure $task): mixed
    {
        if ($this->isAborted) {
            return null;
        }
        try {
            return $this->engine->runTask($task);
        } catch (JsThrow $thrown) {
            $this->engine->reportUnhandled($thrown->value);
        } catch (ScriptAborted $aborted) {
            $this->isAborted = true;
            $this->engine->log('error', $aborted->getMessage());
        }

        return null;
    }

    /** @param array<string,mixed> $properties */
    public function dispatch(Node $target, string $type, array $properties = []): bool
    {
        $wrapper = $this->wrappers->wrap($target);
        $event = new JsEvent($this->eventPrototype, $type, $properties + ['bubbles' => true, 'cancelable' => true, 'isTrusted' => true]);
        $this->guard(fn() => $this->events->dispatch($wrapper, $event));

        return !$event->isDefaultPrevented;
    }

    public function dispatchToWindow(string $type): void
    {
        $event = new JsEvent($this->eventPrototype, $type, ['isTrusted' => true]);
        $this->guard(fn() => $this->events->dispatch($this->engine->realm->global, $event));
    }

    public function runDueTasks(): void
    {
        $this->tasks->runDue($this->guard(...));
    }

    public function timeUntilNextTask(): ?float
    {
        return $this->isAborted ? null : $this->tasks->timeUntilNext();
    }

    public function settle(float $limit): void
    {
        $deadline = microtime(true) + $limit;
        while (($wait = $this->timeUntilNextTask()) !== null && microtime(true) + $wait < $deadline) {
            usleep((int) ($wait * 1e6));
            $this->runDueTasks();
        }
    }

    public function markChanged(): void
    {
        $this->isChanged = $this->needsRefresh = true;
    }

    public function consumeChanges(): bool
    {
        $isChanged = $this->isChanged || $this->scrollRequest !== null;
        $this->isChanged = $this->needsRefresh = false;

        return $isChanged;
    }

    public function refreshLayout(): void
    {
        if ($this->needsRefresh) {
            $this->needsRefresh = false;
            $this->page->refresh();
        }
    }

    /** @return array{float,float,float,float} */
    public function bounds(Node $element): array
    {
        $this->refreshLayout();

        return HitTester::bounds($this->page->layout->items, $element);
    }

    public function navigate(string|int $destination): void
    {
        $this->navigation = $destination;
    }

    public function takeNavigation(): string|int|null
    {
        [$navigation, $this->navigation] = [$this->navigation, null];

        return $navigation;
    }

    public function requestScroll(float $position): void
    {
        $this->scroll = max(0, $position);
        $this->scrollRequest = $this->scroll;
    }

    public function takeScrollRequest(): ?float
    {
        [$request, $this->scrollRequest] = [$this->scrollRequest, null];

        return $request;
    }

    public function updateScroll(float $scroll): void
    {
        $this->scroll = $scroll;
    }

    public function unwrap(mixed $value): ?Node
    {
        if ($value === null || $value === JsNull::Null) {
            return null;
        }

        return $value instanceof JsNode ? $value->node : $this->engine->throwError('TypeError', 'parameter is not of type Node');
    }
}
