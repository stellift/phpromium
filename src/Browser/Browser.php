<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\InteractionState;
use Phpromium\Css\Viewport;
use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\Png;
use Phpromium\Layout\HitTester;
use Phpromium\Net\HttpClient;
use Phpromium\Net\Request;
use Phpromium\Net\Url;
use Phpromium\Platform\X11Window;
use Phpromium\Web\ScriptHost;
use RuntimeException;

final class Browser
{
    private const IDLE_WAIT = 60.0;
    private const IMAGE_REPAINT_INTERVAL = 1.0;
    private const SCREENSHOT_TIMEOUT = 20.0;
    private const SCRIPT_SETTLE_TIME = 3.0;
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
    private ?X11Window $window = null;
    private ?Page $page = null;
    private ?ScriptHost $scripts = null;
    private ?Node $focused = null;
    private float $scroll = 0;
    private bool $isRunning = false;

    public function __construct(private int $width, private int $height, private readonly bool $isScripting)
    {
        $this->loader = new PageLoader(new HttpClient(), $isScripting);
        $this->history = new History();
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
        $deadline = microtime(true) + self::SCREENSHOT_TIMEOUT;
        $this->page->loadImages($deadline);
        $this->scripts?->settle(self::SCRIPT_SETTLE_TIME);
        $this->page->refresh();
        $this->page->loadImages($deadline);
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

    public function run(string $url): void
    {
        $this->window = new X11Window($this->width, $this->height);
        $this->window->setTitle('phpromium');
        $this->isRunning = true;
        $this->navigate(new Request($url));
        $this->paint();
        $hasPendingImages = true;
        $hasNewImages = false;
        $lastRepaint = microtime(true);
        while ($this->isRunning) {
            $isDirty = $this->processEvents($hasPendingImages ? 0 : min(self::IDLE_WAIT, $this->scripts?->timeUntilNextTask() ?? INF));
            $isDirty = $this->runScripts() || $isDirty;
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

    private function processEvents(float $wait): bool
    {
        $isDirty = $isResized = false;
        for ($event = $this->window->nextEvent($wait); $event !== null && $this->isRunning; $event = $this->window->nextEvent(0)) {
            match ($event[0]) {
                'quit' => $this->isRunning = false,
                'resize' => $isResized = true,
                'key' => $this->pressKey(new Key($event[1], $event[2])),
                'click' => $this->click($event[1], $event[2], $event[3]),
                default => null,
            };
            $isDirty = $isDirty || $event[0] !== 'none';
        }
        if ($isResized) {
            $this->useSize(max(200, $this->window->width), max(120, $this->window->height));
            $this->page->resize($this->width);
            $this->scripts?->dispatchToWindow('resize');
            $this->scrollTo($this->scroll);
        }

        return $isDirty;
    }

    private function runScripts(): bool
    {
        if ($this->scripts === null) {
            return false;
        }
        $this->scripts->runDueTasks();
        $this->followScriptNavigation();

        return $this->refreshAfterScripts();
    }

    private function refreshAfterScripts(): bool
    {
        if ($this->scripts === null || !$this->scripts->consumeChanges()) {
            return false;
        }
        $this->page->refresh();
        $this->scrollTo($this->scripts->takeScrollRequest() ?? $this->scroll);
        $this->window?->setTitle("{$this->page->title} - phpromium");
        if (!$this->toolbar->isFocused) {
            $this->toolbar->address = $this->page->url;
        }

        return true;
    }

    private function followScriptNavigation(): void
    {
        for ($count = 0; $count < self::MAX_SCRIPT_REDIRECTS; $count++) {
            $navigation = $this->scripts?->takeNavigation();
            if ($navigation === null) {
                return;
            }
            is_int($navigation) ? $this->travel($navigation) : $this->follow($navigation);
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
        $this->focused = null;
        InteractionState::focus(null);
        InteractionState::hover(null);
        $this->scripts = null;
        $this->page = $this->loader->load($request, $this->width);
        if ($isNewEntry) {
            $this->history->push($this->page->url);
        }
        $this->scroll = 0;
        if ($this->isScripting) {
            $this->scripts = new ScriptHost($this->page, $this->history);
            $this->scripts->runPageScripts();
            $this->refreshAfterScripts();
        }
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
        $url = $this->history->move($steps);
        if ($url !== null) {
            $this->navigate(new Request($url), false);
        }
    }

    private function follow(string $reference): void
    {
        $url = Url::resolve($this->page->baseUrl, $reference);
        if (Url::isLocalFile($url) && !Url::isLocalFile($this->page->url)) {
            return;
        }
        if (!preg_match('~^(https?|file|about|data):~i', $url)) {
            $this->toolbar->status = 'unsupported';
            return;
        }
        if (str_contains($url, '#') && Url::withoutFragment($url) === Url::withoutFragment($this->page->url)) {
            $this->page->url = $this->toolbar->address = $url;
            $this->history->push($url);
            $this->scrollToAnchor();
            $this->scripts?->dispatchToWindow('hashchange');
        } else {
            $this->navigate(new Request($url));
        }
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
            $this->blur();
            $this->toolbar->focus();
        } elseif ($key->is('r')) {
            $this->reload();
        } else {
            $this->dispatch($this->focused, 'keydown', $key->toEventProperties());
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
        $isAllowed = $this->dispatch($this->focused, 'keydown', $key->toEventProperties());
        if ($isAllowed && $page === $this->page) {
            $this->focused === null ? $this->scrollWithKey($key) : $this->typeInField($this->focused, $key);
        }
        if ($page === $this->page) {
            $this->dispatch($this->focused, 'keyup', $key->toEventProperties());
        }
    }

    private function typeInField(Node $field, Key $key): void
    {
        if ($key->isEnter() && $field->tag === 'input') {
            $this->dispatch($field, 'change');
            $this->submit($field, null);
            return;
        }
        if ($key->symbol === Key::ESCAPE) {
            $this->blur();
            $this->page->relayout();
            return;
        }
        $value = FormControl::value($field);
        $isErasing = $key->symbol === Key::BACKSPACE;
        $field->setAttribute('value', $isErasing ? preg_replace('/.$/su', '', $value) : $value . ($key->isEnter() ? "\n" : $key->text));
        $this->dispatch($field, 'input');
        $this->page->relayout();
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
            $this->scripts?->dispatchToWindow('scroll');
        }
    }

    private function focus(Node $field): void
    {
        $this->focused = $field;
        InteractionState::focus($field);
        $field->setAttribute('data-foco', '');
        $this->dispatch($field, 'focus');
    }

    private function blur(): void
    {
        $this->toolbar->blur();
        $field = $this->focused;
        $this->focused = null;
        InteractionState::focus(null);
        if ($field !== null) {
            $field->removeAttribute('data-foco');
            $this->dispatch($field, 'blur');
        }
    }

    private function click(int $button, int $x, int $y): void
    {
        match ($button) {
            self::LEFT_BUTTON => $y < Toolbar::HEIGHT ? $this->clickToolbar($x) : $this->clickPage($x, $y - Toolbar::HEIGHT),
            self::WHEEL_UP => $this->turnWheel($x, $y, 0, -self::WHEEL_STEP),
            self::WHEEL_DOWN => $this->turnWheel($x, $y, 0, self::WHEEL_STEP),
            self::WHEEL_LEFT => $this->turnWheel($x, $y, -self::WHEEL_STEP, 0),
            self::WHEEL_RIGHT => $this->turnWheel($x, $y, self::WHEEL_STEP, 0),
            self::BACK_BUTTON => $this->travel(-1),
            self::FORWARD_BUTTON => $this->travel(1),
            default => null,
        };
    }

    private function turnWheel(int $x, int $y, float $dx, float $dy): void
    {
        $target = $y < Toolbar::HEIGHT ? null : $this->nodeAt($x, $y - Toolbar::HEIGHT);
        $scroller = $target === null ? null : $this->page->layout->scrollInnermost($target, $dx, $dy);
        if ($scroller === null) {
            $this->scrollBy($dy);
        } else {
            $this->dispatch($scroller, 'scroll');
        }
    }

    private function nodeAt(int $x, int $y): Node
    {
        return HitTester::find($this->page->layout->items, $x, $y + $this->scroll, $this->scroll) ?? $this->page->root();
    }

    private function clickToolbar(int $x): void
    {
        $this->blur();
        match (Toolbar::controlAt($x)) {
            Toolbar::BACK => $this->travel(-1),
            Toolbar::FORWARD => $this->travel(1),
            Toolbar::RELOAD => $this->reload(),
            Toolbar::ADDRESS => $this->toolbar->focus(),
        };
    }

    private function clickPage(int $x, int $y): void
    {
        $page = $this->page;
        $target = $this->nodeAt($x, $y);
        $position = ['clientX' => $x, 'clientY' => $y, 'pageX' => $x, 'pageY' => $y + (int) $this->scroll, 'button' => 0];
        $this->dispatch($target, 'mousedown', $position);
        $this->blur();
        $this->dispatch($target, 'mouseup', $position);
        $isAllowed = $this->dispatch($target, 'click', $position);
        if ($isAllowed && $page === $this->page) {
            $this->activate($target);
        }
        if ($page === $this->page) {
            $page->refresh();
        }
    }

    private function activate(Node $target): void
    {
        $control = $target->closest('a', 'button', 'input', 'textarea', 'select');
        if ($control === null || $control->attribute('disabled') !== null) {
            return;
        }
        if ($control->tag === 'a') {
            $control->attribute('href') === null || $this->follow($control->attribute('href'));
        } elseif (FormControl::isSubmitter($control)) {
            $this->submit($control, $control);
        } elseif (FormControl::isTickable($control)) {
            FormControl::tick($control, $this->page->document);
            $this->dispatch($control, 'input');
            $this->dispatch($control, 'change');
        } elseif ($control->tag === 'select') {
            $this->selectNextOption($control);
        } elseif (FormControl::isEditable($control)) {
            $this->focus($control);
        }
    }

    private function selectNextOption(Node $select): void
    {
        $options = FormControl::options($select);
        if ($options !== []) {
            $current = array_search(FormControl::selectedOption($select), $options, true);
            FormControl::select($select, $options[($current + 1) % count($options)]);
            $this->dispatch($select, 'input');
            $this->dispatch($select, 'change');
        }
    }

    private function submit(Node $control, ?Node $submitter): void
    {
        $page = $this->page;
        $form = $control->closest('form');
        if ($form === null || !$this->dispatch($form, 'submit') || $page !== $this->page) {
            return;
        }
        $url = Url::resolve($page->baseUrl, $form->attribute('action') ?? '');
        if (!Url::isHttp($url)) {
            return;
        }
        $data = FormControl::encodeForm($form, $submitter);
        $isPost = strtolower($form->attribute('method') ?? '') === 'post';
        $this->navigate($isPost ? Request::form($url, $data) : new Request(preg_replace('/[?#].*/s', '', $url) . "?$data"));
    }

    /** @param array<string,mixed> $properties */
    private function dispatch(?Node $target, string $type, array $properties = []): bool
    {
        if ($this->scripts === null) {
            return true;
        }
        $isAllowed = $this->scripts->dispatch($target ?? $this->page->root(), $type, $properties);
        $this->refreshAfterScripts();

        return $isAllowed;
    }
}
