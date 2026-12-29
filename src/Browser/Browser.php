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
use Phpromium\Web\ScriptHost;
use Phpromium\Web\Storage\StorageAreas;
use RuntimeException;

final class Browser
{
    private const IDLE_WAIT = 60.0;
    private const IMAGE_REPAINT_INTERVAL = 1.0;
    private const SCREENSHOT_TIMEOUT = 20.0;
    private const SCRIPT_SETTLE_TIME = 3.0;
    private const SCRIPT_LOAD_TIME = 60.0;
    private const FIRST_PAINT_TIME = 0.4;
    private const REPAINT_COST_FACTOR = 2;
    private const BUSY_REPAINT_INTERVAL = 1.0;
    private const BUSY_REPAINT_COST_FACTOR = 32;
    private const BUSY_IMAGE_TIME = 0.03;
    private const MAX_SCRIPT_REDIRECTS = 5;
    private const WHEEL_STEP = 70;
    private const ARROW_STEP = 50;
    private const PAGE_OVERLAP = 40;
    private const LEFT_BUTTON = 1;
    private const WHEEL_UP = 4;
    private const WHEEL_DOWN = 5;
    private const WHEEL_LEFT = 6;
    private const WHEEL_RIGHT = 7;
    private const BACK_BUTTON = 8;
    private const FORWARD_BUTTON = 9;

    private readonly PageLoader $loader;
    private readonly History $history;
    private readonly Toolbar $toolbar;
    private Canvas $canvas;
    private ?Display $window = null;
    private ?EventQueue $events = null;
    private ?Page $page = null;
    private ?ScriptHost $scripts = null;
    private ?PageInput $input = null;
    private readonly StorageAreas $storage;
    private float $nextRepaint = 0;
    private float $nextBusyRepaint = 0;
    private float $scroll = 0;
    private bool $isRunning = false;

    public function __construct(private int $width, private int $height, private readonly bool $isScripting)
    {
        $this->loader = new PageLoader(new HttpClient(), $isScripting);
        $this->history = new History();
        $this->storage = new StorageAreas();
        $this->toolbar = new Toolbar();
        $this->useSize($width, $height);
    }

    private function useSize(int $width, int $height): void
    {
        $this->width = $width;
        $this->height = $height;
        $this->canvas = new Canvas($width, $height);
        Viewport::$width = $width;
        Viewport::$height = $this->viewHeight();
    }

    private function viewHeight(): int
    {
        return $this->height - Toolbar::HEIGHT;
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
        $start = microtime(true);
        $this->paint();
        $paintTime = (microtime(true) - $start) * 1000;
        if (@file_put_contents($file, Png::encode($this->width, $this->canvas->rows)) === false) {
            throw new RuntimeException("Could not write $file");
        }
        fprintf(
            STDERR,
            "%s: load %s, paint %d ms, height %d px, peak memory %.1f MB\n",
            $this->page->url,
            $this->toolbar->status,
            $paintTime,
            $this->page->layout->height,
            memory_get_peak_usage(true) / 1048576,
        );
    }

    public function run(string $url, Display $display): void
    {
        $this->window = $display;
        $this->events = new EventQueue($this->window);
        $this->window->setTitle('phpromium');
        $this->isRunning = true;
        $this->navigate(new Request($url));
        $this->paint();
        $hasPendingImages = true;
        $hasNewImages = false;
        $lastRepaint = microtime(true);
        while ($this->isRunning) {
            $hasInput = $this->processEvents($hasPendingImages ? 0 : $this->timeUntilWork());
            $this->nextBusyRepaint = max($this->nextBusyRepaint, microtime(true) + self::BUSY_REPAINT_INTERVAL);
            $this->scripts?->runDueTasks();
            $this->followScriptNavigation();
            $isDirty = ($hasInput || microtime(true) >= $this->nextRepaint) && $this->update() || $hasInput;
            if (!$isDirty) {
                $hasPendingImages = $this->page->loadNextImage($this->scroll);
                $hasNewImages = $this->page->takeNewResources() || $hasNewImages;
            }
            if ($hasNewImages && (!$hasPendingImages || microtime(true) - $lastRepaint > self::IMAGE_REPAINT_INTERVAL)) {
                $this->page->relayout();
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

    private function timeUntilWork(): float
    {
        $wait = min(self::IDLE_WAIT, $this->scripts?->timeUntilNextTask() ?? INF);

        return $this->scripts?->isChanged ? max(0, min($wait, $this->nextRepaint - microtime(true))) : $wait;
    }

    private function processEvents(float $wait): bool
    {
        $isDirty = $isResized = false;
        $motion = null;
        for ($event = $this->events->next($wait); $event !== null && $this->isRunning; $event = $this->events->next(0)) {
            if ($event[0] !== 'move' && $motion !== null) {
                $this->movePointer(...$motion);
                $motion = null;
            }
            match ($event[0]) {
                'quit' => $this->isRunning = false,
                'resize' => $isResized = true,
                'key' => $this->pressKey(new Key($event[1], $event[2])),
                'press' => $this->press($event[1], $event[2], $event[3]),
                'release' => $this->release($event[1], $event[2], $event[3]),
                'move' => $motion = [$event[1], $event[2]],
                default => null,
            };
            $isDirty = $isDirty || !in_array($event[0], ['none', 'move', 'release'], true);
        }
        $motion === null || $this->movePointer(...$motion);
        if ($isResized) {
            $this->useSize(max(200, $this->window->width), max(120, $this->window->height));
            $this->page->resize($this->width);
            $this->scripts?->dispatchToWindow('resize');
            $this->scrollTo($this->scroll);
        }

        return $isDirty;
    }

    private function stayResponsive(): void
    {
        $isDirty = false;
        $isLeaving = false;
        $this->events->handleArrived(function (array $event) use (&$isDirty, &$isLeaving): bool {
            $isLeaving = $isLeaving || $this->leavesPage($event);
            $isConsumed = !$isLeaving && $this->handleWithoutScripts($event);
            $isDirty = $isDirty || $isConsumed;

            return $isConsumed;
        });
        $isDirty = $this->updateWhileBusy() || $isDirty;
        $isDirty && $this->paint();
        $isLeaving && $this->scripts->interrupt('Script stopped because the page is being left');
    }

    private function updateWhileBusy(): bool
    {
        $start = microtime(true);
        if ($start < $this->nextBusyRepaint) {
            return false;
        }
        while ($this->page->loadNextImage($this->scroll) && microtime(true) - $start < self::BUSY_IMAGE_TIME);
        $isUpdated = $this->update();
        if ($this->page->takeNewResources()) {
            $this->page->relayout();
            $isUpdated = true;
        }
        $end = microtime(true);
        $this->nextBusyRepaint = $end + max(self::BUSY_REPAINT_INTERVAL, ($end - $start) * self::BUSY_REPAINT_COST_FACTOR);

        return $isUpdated;
    }

    /** @param list<string|int> $event */
    private function leavesPage(array $event): bool
    {
        if ($event[0] === 'press' && $event[1] === self::LEFT_BUTTON && $event[3] < Toolbar::HEIGHT) {
            return Toolbar::controlAt($event[2]) === Toolbar::RELOAD;
        }
        $key = $event[0] === 'key' ? new Key($event[1], $event[2]) : null;

        return $event[0] === 'quit' || ($key !== null && match (true) {
            $key->hasControl => $key->is('q') || $key->is('w') || $key->is('r'),
            $key->symbol === Key::F5 => true,
            default => $this->toolbar->isFocused && $key->isEnter(),
        });
    }

    /** @param list<string|int> $event */
    private function handleWithoutScripts(array $event): bool
    {
        if ($event[0] === 'expose') {
            return true;
        }
        if ($event[0] === 'press' && $event[1] >= self::WHEEL_UP && $event[1] <= self::WHEEL_RIGHT) {
            $this->press($event[1], $event[2], $event[3]);
            return true;
        }
        if ($event[0] === 'press' && $event[1] === self::LEFT_BUTTON && $event[3] < Toolbar::HEIGHT && Toolbar::controlAt($event[2]) === Toolbar::ADDRESS) {
            $this->toolbar->focus();
            return true;
        }
        $key = $event[0] === 'key' ? new Key($event[1], $event[2]) : null;
        if ($key === null || $key->hasControl || $key->hasAlt || !$this->toolbar->isFocused) {
            return false;
        }
        $this->typeInToolbar($key);

        return true;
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
        if (!$this->toolbar->isFocused) {
            $this->toolbar->address = $this->page->url;
        }
        $end = microtime(true);
        $this->nextRepaint = $end + ($end - $start) * self::REPAINT_COST_FACTOR;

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
        $this->toolbar->address = $request->url;
        $this->toolbar->blur();
        if ($this->window !== null && $this->page !== null) {
            $this->toolbar->status = 'Loading…';
            $this->paint();
        }
        $referrer = $this->page !== null && Url::isHttp($this->page->url) ? $this->page->url : '';
        $this->scripts?->dispatchToWindow('pagehide');
        $this->input?->forgetPointer();
        $this->scripts = null;
        $this->page = $this->loader->load($request, $this->width, $referrer);
        $this->window instanceof TimingDisplay && $this->window->report('HTML received');
        $isNewEntry ? $this->history->push($this->page->url, $this->page) : $this->history->replace($this->page->url, $this->page);
        $this->scroll = 0;
        $this->nextRepaint = 0;
        $this->nextBusyRepaint = microtime(true) + self::FIRST_PAINT_TIME;
        if ($this->isScripting) {
            $this->scripts = new ScriptHost($this->page, $this->history, $this->storage);
            $this->scripts->onBusy = $this->events === null ? null : $this->stayResponsive(...);
            $this->input = new PageInput($this->page, $this->scripts);
            $this->window === null ? $this->scripts->load(self::SCRIPT_LOAD_TIME) : $this->scripts->loadUntilPaintable(self::FIRST_PAINT_TIME);
        } else {
            $this->input = new PageInput($this->page, null);
        }
        $this->update();
        $this->toolbar->address = $this->page->url;
        $this->toolbar->status = sprintf('%d ms', (microtime(true) - $start) * 1000);
        $this->window?->setTitle("{$this->page->title} - phpromium");
        $this->scrollToAnchor();
        $this->followScriptNavigation();
    }

    private function reload(): void
    {
        $this->navigate(new Request($this->page->url), false);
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
        if (!$entry->belongsTo($this->page)) {
            $this->navigate(new Request($entry->url), false);
            return;
        }
        $previous = $this->page->url;
        $this->page->url = $this->toolbar->address = $entry->url;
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
            $this->toolbar->status = 'unsupported';
            return;
        }
        if (!str_contains($url, '#') || Url::withoutFragment($url) !== Url::withoutFragment($previous)) {
            $isReplacing && $this->history->replace($url);
            $this->navigate(new Request($url), !$isReplacing);
            return;
        }
        $this->page->url = $this->toolbar->address = $url;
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
            (new Painter($this->canvas, Toolbar::HEIGHT))->paint($this->page, $this->scroll);
        }
        $this->toolbar->paint($this->canvas, $this->history);
        $this->window?->present($this->canvas);
    }

    private function pressKey(Key $key): void
    {
        if ($key->hasControl) {
            $this->pressShortcut($key);
        } elseif ($key->hasAlt && ($key->symbol === Key::LEFT || $key->symbol === Key::RIGHT)) {
            $this->travel($key->symbol === Key::LEFT ? -1 : 1);
        } elseif ($key->symbol === Key::F5) {
            $this->reload();
        } elseif ($this->toolbar->isFocused) {
            $this->typeInToolbar($key);
        } else {
            $this->pressKeyInPage($key);
        }
    }

    private function pressShortcut(Key $key): void
    {
        if ($key->is('q') || $key->is('w')) {
            $this->isRunning = false;
        } elseif ($key->is('l')) {
            $this->input->focus(null);
            $this->toolbar->focus();
        } elseif ($key->is('r')) {
            $this->reload();
        } else {
            $this->input->keyDown($key);
        }
    }

    private function typeInToolbar(Key $key): void
    {
        if ($key->isEnter()) {
            $this->navigate(new Request(Url::fromUserInput($this->toolbar->address)));
        } elseif ($key->symbol === Key::ESCAPE) {
            $this->toolbar->blur();
            $this->toolbar->address = $this->page->url;
        } elseif ($key->symbol === Key::BACKSPACE) {
            $this->toolbar->erase();
        } else {
            $this->toolbar->type($key->text);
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
            $this->scrollTo($this->scroll + $distance);
            $this->scripts?->announceScroll($this->page->document);
        }
    }

    private function press(int $button, int $x, int $y): void
    {
        match ($button) {
            self::LEFT_BUTTON => $y < Toolbar::HEIGHT ? $this->pressToolbar($x) : $this->pressPage($x, $y - Toolbar::HEIGHT),
            self::WHEEL_UP => $this->turnWheel($x, $y, 0, -self::WHEEL_STEP),
            self::WHEEL_DOWN => $this->turnWheel($x, $y, 0, self::WHEEL_STEP),
            self::WHEEL_LEFT => $this->turnWheel($x, $y, -self::WHEEL_STEP, 0),
            self::WHEEL_RIGHT => $this->turnWheel($x, $y, self::WHEEL_STEP, 0),
            self::BACK_BUTTON => $this->travel(-1),
            self::FORWARD_BUTTON => $this->travel(1),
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
        if ($y >= Toolbar::HEIGHT) {
            $y -= Toolbar::HEIGHT;
            $this->input->move($this->nodeAt($x, $y), $this->position($x, $y));
        }
    }

    private function pressPage(int $x, int $y): void
    {
        $this->toolbar->blur();
        $this->input->press($this->nodeAt($x, $y), $this->position($x, $y));
        $this->followScriptNavigation();
        $this->update();
    }

    private function release(int $button, int $x, int $y): void
    {
        if ($button !== self::LEFT_BUTTON || $y < Toolbar::HEIGHT) {
            return;
        }
        $y -= Toolbar::HEIGHT;
        $clicked = $this->input->release($this->nodeAt($x, $y), $this->position($x, $y));
        if ($clicked !== null && $this->scripts === null) {
            $this->activate($clicked);
        }
        $this->followScriptNavigation();
        $this->update();
    }

    private function turnWheel(int $x, int $y, float $dx, float $dy): void
    {
        $target = $y < Toolbar::HEIGHT ? null : $this->nodeAt($x, $y - Toolbar::HEIGHT);
        $scroller = $target === null ? null : $this->page->layout->scrollInnermost($target, $dx, $dy);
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

    private function pressToolbar(int $x): void
    {
        $this->input->focus(null);
        match (Toolbar::controlAt($x)) {
            Toolbar::BACK => $this->travel(-1),
            Toolbar::FORWARD => $this->travel(1),
            Toolbar::RELOAD => $this->reload(),
            Toolbar::ADDRESS => $this->toolbar->focus(),
        };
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
