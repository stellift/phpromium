<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Closure;
use Phpromium\Browser\History;
use Phpromium\Browser\Page;
use Phpromium\Dom\Node;
use Phpromium\Js\Bytecode\Background\BackgroundCompiler;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsError;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\ScriptAborted;
use Phpromium\Net\Request;
use Phpromium\Net\Transfer;
use Phpromium\Web\Elements\CustomElements;
use Phpromium\Web\Elements\JsTokenList;
use Phpromium\Web\Events\EventDispatcher;
use Phpromium\Web\Events\EventInterfaces;
use Phpromium\Web\Events\JsEvent;
use Phpromium\Web\Network\NetworkBindings;
use Phpromium\Web\Network\ScriptFetcher;
use Phpromium\Web\Nodes\NodeWrappers;
use Phpromium\Web\Observers\MutationObservers;
use Phpromium\Web\Observers\RenderingObservers;
use Phpromium\Web\Scheduling\FrameScheduler;
use Phpromium\Web\Scheduling\TaskQueue;
use Phpromium\Web\Scripts\DocumentLoader;
use Phpromium\Web\Scripts\ModuleLoader;
use Phpromium\Web\Scripts\ResourceElements;
use Phpromium\Web\Scripts\ScriptModules;
use Phpromium\Web\Scripts\ScriptRunner;
use Phpromium\Web\Storage\StorageAreas;
use Phpromium\Web\Windows\NativeBindings;

final class ScriptHost
{
    private const TASK_TIME_LIMIT = 30.0;
    private const MAX_ABORTED_TASKS = 3;
    private const TIME_SLICE = 0.05;
    private const EARLY_PAINT_TIME = 0.05;
    private const NETWORK_POLL_INTERVAL = 0.01;
    private const BUSY_INTERVAL = 0.03;
    private const BUSY_COST_FACTOR = 4;
    private const MAX_SETTLE_TIME = 120.0;
    private const INERT_LOADING_TIME = 0.002;
    private const BINDINGS = [
        Events\EventBindings::class, Nodes\NodeBindings::class, Nodes\CharacterDataBindings::class, Documents\DocumentBindings::class,
        Elements\ElementBindings::class, Nodes\ContainerBindings::class, Elements\HtmlElementBindings::class, Elements\TableBindings::class,
        Elements\InteractiveElementBindings::class,
        Nodes\CollectionBindings::class, Styles\StyleBindings::class, Layout\GeometryBindings::class, Forms\FormBindings::class,
        Documents\DocumentFactoryBindings::class, Traversal\TraversalBindings::class, Observers\ObserverBindings::class,
        Elements\CustomElementBindings::class, Embedded\EmbeddedBindings::class, Embedded\MediaElementBindings::class, Windows\WindowBindings::class,
        Windows\TimerBindings::class, Windows\LocationBindings::class, Windows\UrlBindings::class, Windows\CryptoBindings::class, Storage\StorageBindings::class,
    ];

    public readonly Engine $engine;
    public readonly InterfaceRegistry $interfaces;
    public readonly DomExceptions $exceptions;
    public readonly NodeWrappers $wrappers;
    public readonly EventDispatcher $events;
    public readonly Activation $activation;
    public readonly CustomElements $customElements;
    public readonly MutationObservers $mutations;
    public readonly RenderingObservers $renderingObservers;
    public readonly TreeMutator $tree;
    public readonly TaskQueue $tasks;
    public readonly FrameScheduler $frames;
    public readonly PageTimings $timings;
    public readonly ScriptFetcher $fetcher;
    public readonly ScriptModules $modules;
    public readonly ModuleLoader $moduleLoader;
    public readonly ScriptRunner $scripts;
    public readonly ResourceElements $resources;
    public readonly DocumentLoader $loader;
    public string $readyState = 'loading';
    public float $scroll = 0;
    public bool $hasUserActivation = false;

    public private(set) bool $isChanged = false;
    private bool $needsRefresh = true;
    private string|int|Request|null $navigation = null;
    private bool $isReplacingEntry = false;
    private ?float $scrollRequest = null;
    private int $abortedTasks = 0;
    private bool $isReportingError = false;
    /** @var ?Closure():void */
    public ?Closure $onBusy = null;
    /** @var ?Closure():void */
    public ?Closure $onMediaChange = null;
    private float $nextBreath = 0;

    public function __construct(public readonly Page $page, public readonly History $history, public readonly StorageAreas $storage = new StorageAreas())
    {
        $this->engine = new Engine(static function (string $level, string $message): void {
            fwrite(STDERR, "js $level: $message\n");
        }, self::TASK_TIME_LIMIT);
        $this->engine->onUncaught = $this->reportToWindow(...);
        $this->engine->onInterrupt = BackgroundCompiler::$onWait = $this->keepAlive(...);
        $this->engine->onUnhandledRejection = $this->reportRejection(...);
        $this->interfaces = new InterfaceRegistry($this->engine);
        $this->exceptions = new DomExceptions($this->engine, $this->interfaces);
        $this->wrappers = new NodeWrappers($this->interfaces);
        $this->events = new EventDispatcher($this->engine, $this->wrappers);
        $this->activation = new Activation($this);
        $this->customElements = new CustomElements($this);
        $this->mutations = new MutationObservers($this);
        $this->renderingObservers = new RenderingObservers($this);
        $this->tree = new TreeMutator($this, $this->customElements, $this->mutations);
        $this->tasks = new TaskQueue();
        $this->frames = new FrameScheduler($this);
        $this->timings = new PageTimings($page->startTime, $page->responseTime);
        $this->fetcher = new ScriptFetcher($this);
        $this->moduleLoader = new ModuleLoader($this);
        $this->scripts = new ScriptRunner($this);
        $this->resources = new ResourceElements($this);
        $this->installGlobals($this->engine->realm->global);
        $this->loader = new DocumentLoader($this, $page->markup);
    }

    private function installGlobals(JsObject $global): void
    {
        $native = $this->engine->newObject();
        (new NativeBindings($this))->install($native);
        (new NetworkBindings($this))->install($native);
        $this->modules = new ScriptModules($this->engine, $native);
        $this->modules->install($global);
        foreach (self::BINDINGS as $class) {
            (new $class($this))->install($global);
        }
    }

    public function loadUntilPaintable(float $timeLimit): void
    {
        $this->load($timeLimit, microtime(true) + self::EARLY_PAINT_TIME);
    }

    public function load(float $timeLimit, float $earlyPaint = INF): void
    {
        $deadline = microtime(true) + $timeLimit;
        while (!$this->loader->isComplete && $this->navigation === null && microtime(true) < $deadline) {
            $this->runDueTasks($earlyPaint);
            if (microtime(true) >= $earlyPaint && $this->loader->canPaintBeforeScript()) {
                return;
            }
            $this->waitForWork(self::NETWORK_POLL_INTERVAL);
        }
    }

    private function waitForWork(float $limit): void
    {
        $wait = min($limit, $this->timeUntilNextTask() ?? $limit);
        if ($wait <= 0) {
            return;
        }
        if ($this->page->client->isActive()) {
            $this->page->client->poll($wait);
        } else {
            usleep((int) ($wait * 1e6));
        }
    }

    public function changeReadyState(string $state): void
    {
        $this->readyState = $state;
        $this->fire($this->page->document, 'readystatechange');
    }

    public function now(): float
    {
        return $this->timings->now();
    }

    public function isConnected(Node $node): bool
    {
        return $node->composedRoot() === $this->page->document;
    }

    public function isInert(Node $node): bool
    {
        $document = $node->document();

        return $document !== null && $document !== $this->page->document;
    }

    public function checkInsertion(Node $parent, Node $child, ?Node $reference = null): void
    {
        $canHoldChildren = $parent->isElement() || in_array($parent->tag, [Node::DOCUMENT, Node::FRAGMENT, Node::SHADOW_ROOT], true);
        if (!$canHoldChildren || $child->tag === Node::DOCUMENT || $child->tag === Node::SHADOW_ROOT || ($child->children !== [] && $child->containsComposed($parent))) {
            $this->exceptions->throw('HierarchyRequestError', 'The new child element contains the parent or cannot be inserted here.');
        }
        if ($reference !== null && $reference->parent !== $parent) {
            $this->exceptions->throw('NotFoundError', 'The node before which the new node is to be inserted is not a child of this node.');
        }
    }

    public function tokenList(Node $node, string $attribute): JsTokenList
    {
        return new JsTokenList($this->interfaces->prototype('DOMTokenList'), $node, $attribute, $this->tree);
    }

    public function elementChanged(Node $node, string $name): void
    {
        $this->resources->attributeChanged($node, $name);
    }

    public function fetchResource(string $reference, string $initiator, ?string $scriptKind = null): Transfer
    {
        $start = $this->now();
        $transfer = $this->page->resources->start($this->page->baseUrl, $reference, scriptKind: $scriptKind);
        $transfer->whenDone(fn() => $this->timings->addResource($transfer->request->url, $initiator, $start, strlen($transfer->response->body ?? ''), $transfer->response->status ?? 0));

        return $transfer;
    }

    /** @param array<string,mixed> $details */
    public function createEvent(string $type, array $details = []): JsEvent
    {
        $interface = EventInterfaces::TRUSTED_TYPES[$type] ?? 'Event';
        $event = new JsEvent($this->interfaces->prototype($interface), $type, $details + EventInterfaces::defaults($interface), $this->now());
        $event->isTrusted = true;

        return $event;
    }

    /** @param array<string,mixed> $details */
    public function fire(Node $target, string $type, array $details = []): bool
    {
        $event = $this->createEvent($type, $details);
        $this->events->dispatch($this->wrappers->wrap($target), $event);

        return !$event->isDefaultPrevented;
    }

    public function scheduleEvent(Node $target, string $type): void
    {
        $this->tasks->schedule(fn() => $this->fire($target, $type, ['bubbles' => $target === $this->page->document]), 0);
    }

    /** @param array<string,mixed> $details */
    public function dispatch(Node $target, string $type, array $details = []): bool
    {
        $this->hasUserActivation = true;
        $event = $this->createEvent($type, $details + ['bubbles' => true, 'cancelable' => true, 'composed' => true, 'view' => $this->engine->realm->global]);
        $this->guard(fn() => $this->activation->dispatch($this->wrappers->wrap($target), $event));
        $this->hasUserActivation = false;

        return !$event->isDefaultPrevented;
    }

    /** @param array<string,mixed> $details */
    public function dispatchToWindow(string $type, array $details = []): void
    {
        $this->guard(fn() => $this->events->dispatch($this->engine->realm->global, $this->createEvent($type, $details)));
    }

    private function reportToWindow(mixed $error): bool
    {
        if ($this->isReportingError) {
            return false;
        }
        $this->isReportingError = true;
        try {
            $event = $this->createEvent('error', ['message' => 'Uncaught ' . ($error instanceof JsError ? Inspector::formatError($error) : Inspector::summary($error)), 'filename' => $this->page->url, 'error' => $error, 'cancelable' => true]);
            $this->events->dispatch($this->engine->realm->global, $event);
        } finally {
            $this->isReportingError = false;
        }

        return $event->isDefaultPrevented;
    }

    private function keepAlive(): void
    {
        $now = microtime(true);
        if ($now < $this->nextBreath) {
            return;
        }
        $this->page->client->isActive() && $this->page->client->poll(0);
        if ($this->onBusy !== null) {
            ($this->onBusy)();
        }
        $end = microtime(true);
        $this->nextBreath = $end + max(self::BUSY_INTERVAL, ($end - $now) * self::BUSY_COST_FACTOR);
    }

    public function interrupt(string $reason): never
    {
        throw new ScriptAborted($reason);
    }

    private function reportRejection(JsPromise $promise): bool
    {
        $event = $this->createEvent('unhandledrejection', ['promise' => $promise, 'reason' => $promise->result, 'cancelable' => true]);
        $this->guard(fn() => $this->events->dispatch($this->engine->realm->global, $event));

        return $event->isDefaultPrevented;
    }

    public function guard(Closure $task): mixed
    {
        if ($this->hasStopped()) {
            return null;
        }
        try {
            return $this->engine->runTask($task);
        } catch (JsThrow $thrown) {
            $this->engine->reportUnhandled($thrown->value);
        } catch (ScriptAborted $aborted) {
            $this->abortedTasks++;
            $this->engine->log('error', $aborted->getMessage());
        }

        return null;
    }

    private function hasStopped(): bool
    {
        return $this->abortedTasks >= self::MAX_ABORTED_TASKS;
    }

    public function runDueTasks(float $earlyPaint = INF): void
    {
        $this->page->client->isActive() && $this->page->client->poll(0);
        $deadline = microtime(true) + self::TIME_SLICE;
        do {
            $hasAdvanced = $this->loader->step();
        } while ($hasAdvanced && microtime(true) < $deadline && !(microtime(true) >= $earlyPaint && $this->loader->canPaintBeforeScript()));
        $this->tasks->runDue($this->guard(...), self::TIME_SLICE);
    }

    public function timeUntilNextTask(): ?float
    {
        if ($this->hasStopped()) {
            return null;
        }
        $next = $this->tasks->timeUntilNext();
        $isLoading = !$this->loader->isComplete;

        return $isLoading || $this->page->client->isActive() ? min($next ?? INF, $isLoading ? self::INERT_LOADING_TIME : self::NETWORK_POLL_INTERVAL) : $next;
    }

    public function settle(float $quietTime): void
    {
        $limit = microtime(true) + self::MAX_SETTLE_TIME;
        $idleTime = 0.0;
        $version = Node::$version;
        while (($wait = $this->timeUntilNextTask()) !== null && $this->navigation === null) {
            $now = microtime(true);
            if (!$this->loader->isComplete || $this->page->client->isActive() || $version !== Node::$version) {
                $idleTime = 0.0;
                $version = Node::$version;
            }
            if ($now + $wait > $limit || $idleTime + $wait > $quietTime) {
                return;
            }
            $this->waitForWork($quietTime);
            $idleTime += microtime(true) - $now;
            $this->runDueTasks();
        }
    }

    public function markChanged(): void
    {
        $this->isChanged = $this->needsRefresh = true;
        if ($this->renderingObservers->isActive()) {
            $this->frames->schedule();
        }
    }

    public function markAddressChanged(): void
    {
        $this->isChanged = true;
    }

    public function consumeChanges(): bool
    {
        $isChanged = $this->isChanged || $this->scrollRequest !== null;
        $this->isChanged = false;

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

        return $this->page->layout->bounds($element, $this->scroll);
    }

    public function moveFocus(?Node $target): void
    {
        $previous = $this->page->focused;
        if ($previous === $target) {
            return;
        }
        $this->page->focus($target);
        $this->markChanged();
        $wrap = $this->wrappers->wrap(...);
        if ($previous !== null) {
            $this->fire($previous, 'blur', ['relatedTarget' => $wrap($target), 'composed' => true]);
            $this->fire($previous, 'focusout', ['relatedTarget' => $wrap($target), 'composed' => true, 'bubbles' => true]);
        }
        if ($target !== null && $this->page->focused === $target) {
            $this->fire($target, 'focus', ['relatedTarget' => $wrap($previous), 'composed' => true]);
            $this->fire($target, 'focusin', ['relatedTarget' => $wrap($previous), 'composed' => true, 'bubbles' => true]);
        }
    }

    public function followLink(string $reference): void
    {
        if (preg_match('/^\s*javascript:(.*)$/is', $reference, $match) === 1) {
            $this->tasks->schedule(fn() => $this->engine->compile(rawurldecode($match[1]))->call(null, []), 0);
        } else {
            $this->navigate($reference);
        }
    }

    public function navigate(string|int|Request $destination, bool $isReplacing = false): void
    {
        $this->navigation = $destination;
        $this->isReplacingEntry = $isReplacing;
    }

    /** @return ?array{string|int|Request,bool} */
    public function takeNavigation(): ?array
    {
        $navigation = $this->navigation === null ? null : [$this->navigation, $this->isReplacingEntry];
        $this->navigation = null;

        return $navigation;
    }

    /** @param list<mixed> $arguments */
    public function scrollWindow(array $arguments, bool $isRelative): void
    {
        $first = $arguments[0] ?? null;
        $position = $first instanceof JsObject ? $first->get('top') : $arguments[1] ?? 0;
        if ($position !== null && $position !== JsNull::Null) {
            $this->requestScroll((float) $this->engine->conversions->toNumber($position) + ($isRelative ? $this->scroll : 0));
        }
    }

    public function requestScroll(float $position): void
    {
        $this->scroll = max(0, is_nan($position) ? 0 : $position);
        $this->scrollRequest = $this->scroll;
        $this->announceScroll($this->page->document);
    }

    public function markScrolled(Node $scroller): void
    {
        $this->isChanged = true;
        $this->announceScroll($scroller);
    }

    public function takeScrollRequest(): ?float
    {
        [$request, $this->scrollRequest] = [$this->scrollRequest, null];

        return $request;
    }

    public function announceScroll(Node $scroller): void
    {
        $this->scheduleEvent($scroller, 'scroll');
        $this->renderingObservers->isActive() && $this->frames->schedule();
    }

    public function applyColorScheme(): void
    {
        $this->refreshLayout();
        $this->page->applyColorScheme();
        $this->onMediaChange === null || $this->guard($this->onMediaChange);
    }

    public function invalidateLayout(): void
    {
        $this->needsRefresh = true;
    }

    public function updateScroll(float $scroll): void
    {
        $this->scroll = $scroll;
    }
}
