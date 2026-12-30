<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\Viewport;
use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\Png;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Layout\HitTester;
use Phpromium\Net\HttpClient;
use Phpromium\Net\Request;
use Phpromium\Net\Url;
use Phpromium\Platform\Display;
use Phpromium\Platform\TimingDisplay;
use Phpromium\Shell\Command;
use Phpromium\Shell\CommandKind;
use Phpromium\Shell\Shell;
use Phpromium\Shell\Tabs\Tab;
use Phpromium\Web\ScriptHost;
use Phpromium\Web\Storage\StorageAreas;
use RuntimeException;

final class Browser
{
    private const IDLE_WAIT = 60.0;
    private const LONGEST_RESTYLE = 0.25;
    private const IMAGE_REPAINT_INTERVAL = 1.0;
    private const SCREENSHOT_TIMEOUT = 20.0;
    private const SCRIPT_SETTLE_TIME = 3.0;
    private const SCRIPT_LOAD_TIME = 60.0;
    private const FIRST_PAINT_TIME = 0.4;
    private const REPAINT_COST_FACTOR = 2;
    private const BUSY_REPAINT_INTERVAL = 1.0;
    private const BUSY_REPAINT_COST_FACTOR = 32;
    private const IMAGE_TIME = 0.15;
    private const BUSY_IMAGE_TIME = 0.05;
    private const BUSY_IMAGE_INTERVAL = 0.1;
    private const MAX_SCRIPT_REDIRECTS = 5;
    private const WHEEL_STEP = 70;
    private const ARROW_STEP = 50;
    private const PAGE_OVERLAP = 40;
    private const LEFT_BUTTON = 1;
    private const MIDDLE_BUTTON = 2;
    private const WHEEL_UP = 4;
    private const WHEEL_DOWN = 5;
    private const WHEEL_LEFT = 6;
    private const WHEEL_RIGHT = 7;

    private readonly PageLoader $loader;
    private readonly HttpClient $client;
    private readonly Shell $shell;
    private Tab $tab;
    private History $history {
        get => $this->tab->history;
    }
    private string $loadTime = '';
    private Canvas $canvas;
    private ?Display $window = null;
    private ?EventQueue $events = null;
    private ?Page $page = null;
    private ?ScriptHost $scripts = null;
    private ?PageInput $input = null;
    private readonly StorageAreas $storage;
    private float $nextRepaint = 0;
    private float $lastUpdateCost = 0;
    private float $nextBusyRepaint = 0;
    private float $nextBusyImages = 0;
    private float $scroll = 0;
    private ?float $restoredScroll = null;
    private bool $isRunning = false;
    private bool $isShellBusy = false;
    private bool $isFetching = false;
    private bool $needsRestyle = false;
    private bool $hasNewPage = false;

    public function __construct(private int $width, int $height, private readonly bool $isScripting, ?Shell $shell = null)
    {
        $this->shell = $shell ?? new Shell($width, $height);
        $this->tab = $this->shell->tabs->active;
        $this->client = new HttpClient();
        $this->loader = new PageLoader($this->client, $isScripting, $this->shell->internalPages);
        $this->storage = new StorageAreas();
        $this->useViewport();
    }

    private function useViewport(): void
    {
        $this->width = $this->shell->viewportWidth;
        $this->canvas = new Canvas($this->width, $this->shell->viewportHeight);
        Viewport::$width = $this->width;
        Viewport::$height = $this->viewHeight();
    }

    private function viewHeight(): int
    {
        return $this->canvas->height;
    }

    public function screenshot(string $url, string $file): void
    {
        $this->navigate(new Request($url));
        $this->page->loadImages(microtime(true) + self::SCREENSHOT_TIMEOUT);
        $this->scripts?->settle(self::SCRIPT_SETTLE_TIME);
        $this->followScriptNavigation();
        $this->page->refresh();
        $this->page->loadImages(microtime(true) + self::SCREENSHOT_TIMEOUT);
        $this->scrollTo($this->scripts?->takeScrollRequest() ?? $this->scroll);
        $this->scrollToAnchor();
        $this->shell->settle($this->tab, $this->page);
        $start = microtime(true);
        $this->paint();
        $paintTime = (microtime(true) - $start) * 1000;
        if (@file_put_contents($file, self::encode($this->shell->compose())) === false) {
            throw new RuntimeException("Could not write $file");
        }
        fprintf(
            STDERR,
            "%s: load %s, paint %d ms, height %d px, peak memory %.1f MB\n",
            $this->page->url,
            $this->loadTime,
            $paintTime,
            $this->page->layout->height,
            memory_get_peak_usage(true) / 1048576,
        );
    }

    /** @param list<string> $rows */
    private static function encode(array $rows): string
    {
        return Png::encode(intdiv(strlen($rows[0]), 4), $rows);
    }

    public function run(string $url, Display $display): void
    {
        $this->window = $display;
        $this->tab = $this->shell->tabs->active;
        $this->tab->url = $url;
        $this->shell->attach($display);
        Url::isHttp($url) || $this->shell->tick();
        $this->client->onWait = $this->keepShellAlive(...);
        $this->events = new EventQueue($this->window);
        $this->window->setTitle('phpromium');
        $this->isRunning = true;
        $this->navigate(new Request($url));
        $this->paint();
        $hasPendingImages = true;
        $hasNewImages = false;
        $lastRepaint = microtime(true);
        while ($this->isRunning) {
            $hasInput = $this->processEvents($hasPendingImages && !$this->shell->isInTransition ? 0 : min($this->timeUntilWork(), $this->shell->timeUntilFrame()));
            $this->shell->tick();
            if ($this->shell->isInTransition && $this->page !== null) {
                $this->continueTransition($hasInput);
                continue;
            }
            $this->nextBusyRepaint = max($this->nextBusyRepaint, microtime(true) + self::BUSY_REPAINT_INTERVAL);
            $this->scripts?->runDueTasks();
            $this->followScriptNavigation();
            $this->obeyShell();
            if ($this->page === null) {
                $this->isRunning && $this->reload();
                continue;
            }
            $hasInput = $this->followViewport() || $this->restyleLate() || $hasInput || $this->hasNewPage;
            $this->hasNewPage = false;
            $hasPendingImages = $this->page->loadArrivedImages($this->scroll, self::IMAGE_TIME);
            $hasNewImages = $this->page->takeNewResources() || $hasNewImages;
            $layout = $this->page->layout;
            $isDirty = ($hasInput || microtime(true) >= $this->nextRepaint) && $this->update() || $hasInput;
            $hasNewImages = $hasNewImages && $layout === $this->page->layout;
            if (!$isDirty) {
                $hasPendingImages = $this->page->loadNextImage($this->scroll);
                $hasPendingImages || $this->shell->settle($this->tab, $this->page);
                $hasPendingImages = $hasPendingImages || $this->shell->loadIcon();
                $hasNewImages = $this->page->takeNewResources() || $hasNewImages;
            }
            if ($hasNewImages && (!$hasPendingImages || microtime(true) - $lastRepaint > self::IMAGE_REPAINT_INTERVAL)) {
                $this->page->relayout();
                $this->restoredScroll === null || $this->scrollTo($this->restoredScroll);
                $hasNewImages = false;
                $isDirty = true;
                $lastRepaint = microtime(true);
            }
            if ($isDirty) {
                $hasPendingImages = true;
                $this->paint();
            }
        }
    }

    private function continueTransition(bool $hasInput): void
    {
        $this->obeyShell();
        if ($hasInput && $this->page !== null) {
            $this->update();
            $this->paint();
        }
    }

    private function timeUntilWork(): float
    {
        if ($this->shell->isInTransition) {
            return self::IDLE_WAIT;
        }
        $wait = min(self::IDLE_WAIT, $this->scripts?->timeUntilNextTask() ?? INF);

        return $this->scripts?->isChanged ? max(0, min($wait, $this->nextRepaint - microtime(true))) : $wait;
    }

    private function processEvents(float $wait): bool
    {
        $isDirty = false;
        $motion = null;
        for ($event = $this->events->next($wait); $event !== null && $this->isRunning; $event = $this->events->next(0)) {
            if ($event[0] !== 'move' && $motion !== null) {
                $this->movePointer(...$motion);
                $motion = null;
            }
            if (!in_array($event[0], ['key', 'press', 'release', 'move'], true) && $this->shell->handle($event)) {
                $this->obeyShell();
                continue;
            }
            match ($event[0]) {
                'key' => $this->pressKey(new Key($event[1], $event[2])),
                'press' => $this->press($event[1], $event[2], $event[3]),
                'release' => $this->release($event[1], $event[2], $event[3]),
                'move' => $motion = [$event[1], $event[2]],
                'paste' => $this->input->paste($event[1]),
                default => null,
            };
            $isDirty = $isDirty || (!$this->isShellBusy && in_array($event[0], ['key', 'press', 'paste'], true));
        }
        $motion === null || $this->movePointer(...$motion);

        return $isDirty;
    }

    private function followViewport(): bool
    {
        if ($this->shell->viewportWidth === $this->canvas->width && $this->shell->viewportHeight === $this->canvas->height) {
            return false;
        }
        $this->useViewport();
        $this->shell->internalPages->dress($this->page);
        $this->page->resize($this->width);
        $this->scripts?->dispatchToWindow('resize');
        $this->scrollTo($this->scroll);

        return true;
    }

    private function keepShellAlive(): void
    {
        $this->events->handleArrived($this->shell->handle(...));
        $this->postponeRestyle();
        $this->shell->tick();
        if ($this->isFetching && $this->isLeavingPage()) {
            throw new LoadInterrupted('Page load stopped by the user');
        }
    }

    private function isLeavingPage(): bool
    {
        return $this->shell->isLeavingPage() || $this->shell->tabs->active !== $this->tab;
    }

    private function obeyShell(): void
    {
        while ($this->isRunning || $this->window === null) {
            $command = $this->shell->takeCommand();
            $this->hasNewPage = $this->hasNewPage || $command !== null || $this->isLeavingPage();
            if ($this->shell->tabs->active !== $this->tab) {
                $this->switchTab($this->shell->tabs->active);
            } elseif ($command !== null) {
                $this->obey($command);
            } else {
                return;
            }
        }
    }

    private function obey(Command $command): void
    {
        match ($command->kind) {
            CommandKind::Open => $this->navigate(new Request($command->url)),
            CommandKind::Travel => $this->travel($command->steps),
            CommandKind::Reload => $this->reload(),
            CommandKind::Stop => $this->stop(),
            CommandKind::Restyle => $this->restyle(),
            CommandKind::Quit => $this->quit(),
        };
    }

    private function stop(): void
    {
        $this->page === null ? $this->navigate(new Request(PageLoader::HOME_URL)) : $this->shell->stopLoading($this->tab, $this->page->url);
    }

    private function restyle(): void
    {
        $this->needsRestyle = $this->page !== null && $this->page->expectedSchemeTime > self::LONGEST_RESTYLE;
        if ($this->needsRestyle || $this->page === null) {
            $this->shell->revealWithoutPage();
            return;
        }
        $this->applyColorScheme();
        $this->paint();
    }

    private function postponeRestyle(): void
    {
        if ($this->shell->takeRestyle()) {
            $this->needsRestyle = true;
            $this->shell->revealWithoutPage();
        }
    }

    private function restyleLate(): bool
    {
        if (!$this->needsRestyle || $this->shell->isRevealing) {
            return false;
        }
        $this->needsRestyle = false;
        $this->shell->expectPageChange();
        $this->applyColorScheme();

        return true;
    }

    private function applyColorScheme(): void
    {
        $isDressed = $this->shell->internalPages->dress($this->page);
        $this->scripts === null ? $this->page->applyColorScheme() : $this->scripts->applyColorScheme();
        $isDressed && $this->page->relayout();
        $this->scrollTo($this->scroll);
    }

    private function quit(): void
    {
        $this->isRunning = false;
        $this->shell->close();
    }

    private function switchTab(Tab $tab): void
    {
        if ($this->page !== null) {
            $this->tab->scroll = $this->scroll;
            $this->shell->suspend($this->tab, $this->canvas);
            $this->scripts?->dispatchToWindow('pagehide');
            $this->input?->forgetPointer();
        }
        $this->tab = $tab;
        $this->scripts = $this->input = $this->page = null;
        $this->shell->showSnapshot($tab);
        $this->shell->tick();
        gc_collect_cycles();
        $scroll = $tab->scroll;
        $this->navigate(new Request($tab->url), $tab->history->length() === 0);
        if ($this->tab === $tab && $this->page !== null && $scroll > 0) {
            $this->restoreScroll($scroll);
        }
    }

    private function restoreScroll(float $scroll): void
    {
        $this->restoredScroll = $scroll;
        $this->scrollTo($scroll);
    }

    private function stayResponsive(): void
    {
        $isDirty = false;
        $this->events->handleArrived(function (array $event) use (&$isDirty): bool {
            if ($this->shell->handle($event)) {
                return true;
            }
            $isScrolling = $event[0] === 'press' && $event[1] >= self::WHEEL_UP && $event[1] <= self::WHEEL_RIGHT;
            $isScrolling && $this->press($event[1], $event[2], $event[3]);
            $isDirty = $isDirty || $isScrolling;

            return $isScrolling;
        });
        $this->postponeRestyle();
        $isDirty = (!$this->shell->isInTransition && $this->updateWhileBusy()) || $isDirty;
        $isDirty && $this->paint();
        $this->shell->tick();
        while ($this->shell->isInTransition && !$this->isLeavingPage()) {
            $this->events->handleArrived($this->shell->handle(...), $this->shell->timeUntilFrame());
            $this->postponeRestyle();
            $this->shell->tick();
        }
        $this->isLeavingPage() && $this->scripts->interrupt('Script stopped because the page is being left');
    }

    private function updateWhileBusy(): bool
    {
        $start = microtime(true);
        if ($start >= $this->nextBusyImages) {
            $this->page->loadArrivedImages($this->scroll, self::BUSY_IMAGE_TIME);
            $this->nextBusyImages = microtime(true) + self::BUSY_IMAGE_INTERVAL;
        }
        if ($start < $this->nextBusyRepaint) {
            return false;
        }
        $isUpdated = $this->update();
        if ($this->page->takeNewResources()) {
            $this->page->relayout();
            $isUpdated = true;
        }
        $end = microtime(true);
        $this->nextBusyRepaint = $end + max(self::BUSY_REPAINT_INTERVAL, ($end - $start) * self::BUSY_REPAINT_COST_FACTOR);

        return $isUpdated;
    }

    private function update(): bool
    {
        $isChanged = $this->scripts?->consumeChanges() ?? false;
        if (!$isChanged && !$this->input->needsRefresh) {
            return false;
        }
        $start = microtime(true);
        if ($this->input->needsRefresh) {
            $this->input->needsRefresh = false;
            $this->scripts === null ? $this->page->refresh() : $this->scripts->invalidateLayout();
        }
        $this->scripts?->refreshLayout();
        $this->scrollTo($this->scripts?->takeScrollRequest() ?? $this->scroll);
        $this->window?->setTitle("{$this->page->title} - phpromium");
        $this->shell->describe($this->tab, $this->page);
        $end = microtime(true);
        $this->nextRepaint = $end + min($end - $start, $this->lastUpdateCost) * self::REPAINT_COST_FACTOR;
        $this->lastUpdateCost = $end - $start;

        return true;
    }

    private function followScriptNavigation(): void
    {
        for ($count = 0; $count < self::MAX_SCRIPT_REDIRECTS; $count++) {
            $navigation = $this->scripts?->takeNavigation();
            if ($navigation === null) {
                return;
            }
            [$destination, $isReplacing] = $navigation;
            match (true) {
                is_int($destination) => $this->travel($destination),
                $destination instanceof Request => $this->navigate($destination, !$isReplacing),
                default => $this->follow($destination, $isReplacing),
            };
        }
    }

    private function navigate(Request $request, bool $isNewEntry = true): void
    {
        $start = microtime(true);
        $referrer = $this->page !== null && Url::isHttp($this->page->url) ? $this->page->url : '';
        $this->scripts?->dispatchToWindow('pagehide');
        $this->shell->startLoading($this->tab, $request->url);
        $page = $this->fetch($request, $referrer);
        if ($page === null) {
            return;
        }
        $this->input?->forgetPointer();
        $this->scripts = null;
        $this->page = $page;
        $this->needsRestyle = false;
        $this->restoredScroll = null;
        $this->window instanceof TimingDisplay && $this->window->report('HTML received');
        $isNewEntry ? $this->history->push($this->page->url, $this->page) : $this->history->replace($this->page->url, $this->page);
        $this->scroll = 0;
        $this->nextRepaint = 0;
        $this->nextBusyRepaint = microtime(true) + self::FIRST_PAINT_TIME;
        if ($this->isScripting) {
            $this->scripts = new ScriptHost($this->page, $this->history, $this->storage);
            $this->scripts->onBusy = $this->events === null ? null : $this->stayResponsive(...);
            $this->input = new PageInput($this->page, $this->scripts, $this->window);
            $this->window === null ? $this->scripts->load(self::SCRIPT_LOAD_TIME) : $this->scripts->loadUntilPaintable(self::FIRST_PAINT_TIME);
        } else {
            $this->input = new PageInput($this->page, null, $this->window);
        }
        $this->update();
        $this->loadTime = sprintf('%d ms', (microtime(true) - $start) * 1000);
        $this->shell->finishLoading($this->tab, $this->page, $this->loadTime);
        $this->window?->setTitle("{$this->page->title} - phpromium");
        $this->scrollToAnchor();
        $this->followScriptNavigation();
    }

    private function fetch(Request $request, string $referrer): ?Page
    {
        $this->isFetching = $this->window !== null;
        try {
            return $this->loader->load($request, $this->width, $referrer);
        } catch (LoadInterrupted) {
            $this->shell->stopLoading($this->tab, $this->page->url ?? $request->url);
            return null;
        } finally {
            $this->isFetching = false;
        }
    }

    private function reload(): void
    {
        [$previous, $scroll] = [$this->page, $this->scroll];
        $this->navigate(new Request($this->page->url ?? $this->tab->url), false);
        if ($previous !== null && $this->page !== $previous && $scroll > 0) {
            $this->restoreScroll($scroll);
        }
    }

    private function travel(int $steps): void
    {
        if ($steps === 0) {
            $this->reload();
            return;
        }
        $entry = $this->history->move($steps);
        if ($entry === null) {
            return;
        }
        if ($this->page === null || !$entry->belongsTo($this->page)) {
            $this->navigate(new Request($entry->url), false);
            return;
        }
        $previous = $this->page->url;
        $this->page->url = $entry->url;
        $this->scripts?->dispatchToWindow('popstate', ['state' => $entry->state ?? JsNull::Null]);
        $this->announceFragment($previous);
        $this->update();
    }

    private function announceFragment(string $previous): void
    {
        $current = $this->page->url;
        if (Url::fragment($previous) !== Url::fragment($current) && Url::withoutFragment($previous) === Url::withoutFragment($current)) {
            $this->scripts?->dispatchToWindow('hashchange', ['oldURL' => $previous, 'newURL' => $current]);
        }
    }

    private function follow(string $reference, bool $isReplacing = false): void
    {
        $previous = $this->page->url;
        $url = Url::resolve($this->page->baseUrl, $reference);
        if (Url::isLocalFile($url) && !Url::isLocalFile($previous)) {
            return;
        }
        if (!preg_match('~^(https?|file|about|data):~i', $url)) {
            $this->shell->setStatus('unsupported');
            return;
        }
        if (!str_contains($url, '#') || Url::withoutFragment($url) !== Url::withoutFragment($previous)) {
            $isReplacing && $this->history->replace($url);
            $this->navigate(new Request($url), !$isReplacing);
            return;
        }
        $this->page->url = $url;
        $isReplacing || $url === $previous ? $this->history->replace($url, $this->page) : $this->history->push($url, $this->page);
        $this->scrollToAnchor();
        $this->announceFragment($previous);
    }

    private function scrollTo(float $position): void
    {
        $this->scroll = round(max(0, min($position, $this->page->layout->height - $this->viewHeight())));
        $this->scripts?->updateScroll($this->scroll);
    }

    private function scrollToAnchor(): void
    {
        $position = $this->page->anchorPosition();
        if ($position !== null) {
            $this->scrollTo($position);
        }
    }

    private function paint(): void
    {
        if ($this->page !== null) {
            (new Painter($this->canvas, 0))->paint($this->page, $this->scroll);
            $this->shell->describe($this->tab, $this->page);
            $this->shell->presentPage($this->canvas);
        }
    }

    private function pressKey(Key $key): void
    {
        $this->isShellBusy = $this->shell->pressKey($key);
        if ($this->isShellBusy) {
            $this->obeyShell();
        } elseif ($key->hasControl) {
            $this->input->keyDown($key) && $this->input->useShortcut($key);
            $this->update();
        } else {
            $this->pressKeyInPage($key);
        }
    }

    private function pressKeyInPage(Key $key): void
    {
        $page = $this->page;
        if ($this->input->keyDown($key)) {
            $this->input->isEditing() ? $this->typeInField($key) : $this->scrollWithKey($key);
        }
        if ($page === $this->page) {
            $this->input->keyUp($key);
        }
        $this->followScriptNavigation();
        $this->update();
    }

    private function typeInField(Key $key): void
    {
        $submitted = $this->input->type($key);
        $form = $submitted === null ? null : FormControl::owner($submitted);
        if ($form === null) {
            return;
        }
        $button = array_find($form->root()->descendants(), static fn(Node $node) => FormControl::isSubmitter($node) && FormControl::owner($node) === $form);
        if ($this->scripts === null) {
            $this->submit($form, $button);
        } elseif ($button !== null) {
            $this->scripts->dispatch($button, 'click');
        } else {
            $this->scripts->guard(fn() => $this->scripts->activation->submit($form, null));
        }
    }

    private function scrollWithKey(Key $key): void
    {
        $page = $this->viewHeight() - self::PAGE_OVERLAP;
        $distance = match ($key->symbol) {
            Key::UP => -self::ARROW_STEP,
            Key::DOWN => self::ARROW_STEP,
            Key::PAGE_UP => -$page,
            Key::PAGE_DOWN, Key::SPACE => $page,
            Key::HOME => -INF,
            Key::END => INF,
            default => 0,
        };
        $this->scrollBy($distance);
    }

    private function scrollBy(float $distance): void
    {
        if ($distance != 0) {
            $this->restoredScroll = null;
            $this->scrollTo($this->scroll + $distance);
            $this->scripts?->announceScroll($this->page->document);
        }
    }

    private function press(int $button, int $x, int $y): void
    {
        $this->isShellBusy = $this->shell->press($button, $x, $y);
        if ($this->isShellBusy) {
            $this->obeyShell();
            return;
        }
        $x -= $this->shell->page->left;
        $y -= $this->shell->page->top;
        match ($button) {
            self::LEFT_BUTTON => $this->pressPage($x, $y),
            self::MIDDLE_BUTTON => $this->openInBackground($x, $y),
            self::WHEEL_UP => $this->turnWheel($x, $y, 0, -self::WHEEL_STEP),
            self::WHEEL_DOWN => $this->turnWheel($x, $y, 0, self::WHEEL_STEP),
            self::WHEEL_LEFT => $this->turnWheel($x, $y, -self::WHEEL_STEP, 0),
            self::WHEEL_RIGHT => $this->turnWheel($x, $y, self::WHEEL_STEP, 0),
            default => null,
        };
    }

    /** @return array<string,int> */
    private function position(int $x, int $y): array
    {
        return ['clientX' => $x, 'clientY' => $y, 'screenX' => $x, 'screenY' => $y, 'pageX' => $x, 'pageY' => $y + (int) $this->scroll, 'button' => 0];
    }

    private function movePointer(int $x, int $y): void
    {
        if (!$this->shell->movePointer($x, $y)) {
            $x -= $this->shell->page->left;
            $y -= $this->shell->page->top;
            $this->input->move($this->nodeAt($x, $y), $this->position($x, $y));
        }
    }

    private function pressPage(int $x, int $y): void
    {
        $this->input->press($this->nodeAt($x, $y), $this->position($x, $y));
        $this->followScriptNavigation();
        $this->update();
    }

    private function release(int $button, int $x, int $y): void
    {
        if ($this->shell->release() || $button !== self::LEFT_BUTTON) {
            return;
        }
        $x -= $this->shell->page->left;
        $y -= $this->shell->page->top;
        $clicked = $this->input->release($this->nodeAt($x, $y), $this->position($x, $y));
        if ($clicked !== null && $this->scripts === null) {
            $this->activate($clicked);
        }
        $this->followScriptNavigation();
        $this->update();
    }

    private function turnWheel(int $x, int $y, float $dx, float $dy): void
    {
        $scroller = $this->page->layout->scrollInnermost($this->nodeAt($x, $y), $dx, $dy);
        if ($scroller === null) {
            $this->scrollBy($dy);
        } else {
            $this->scripts?->announceScroll($scroller);
        }
    }

    private function nodeAt(int $x, int $y): Node
    {
        return HitTester::find($this->page->layout->items, $x, $y + $this->scroll, $this->scroll) ?? $this->page->root();
    }

    private function openInBackground(int $x, int $y): void
    {
        $link = $this->nodeAt($x, $y)->closest('a');
        $reference = $link?->attribute('href');
        $url = $reference === null ? '' : Url::resolve($this->page->baseUrl, $reference);
        if (Url::isHttp($url) || (Url::isLocalFile($url) && Url::isLocalFile($this->page->url))) {
            $this->shell->open(new Tab($url, trim($link->textContent())), false);
        }
    }

    private function activate(Node $target): void
    {
        $control = $target->closest('a', 'button', 'input', 'label');
        if ($control?->tag === 'label') {
            $control = FormControl::labelled($control);
            $this->input->focus($control);
        }
        if ($control === null || $control->attribute('disabled') !== null) {
            return;
        }
        if ($control->tag === 'a') {
            $control->attribute('href') === null || $this->follow($control->attribute('href'));
        } elseif (FormControl::isSubmitter($control)) {
            $this->submit(FormControl::owner($control), $control);
        } elseif (FormControl::isTickable($control)) {
            FormControl::tick($control, $this->page->document);
            $this->input->needsRefresh = true;
        }
    }

    private function submit(?Node $form, ?Node $submitter): void
    {
        $request = $form === null ? null : FormControl::submission($form, $submitter, $this->page->baseUrl);
        if ($request !== null) {
            $this->navigate($request);
        }
    }
}
