<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Browser\Key;
use Phpromium\Browser\Page;
use Phpromium\Browser\PageLoader;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Net\Url;
use Phpromium\Platform\Cursor;
use Phpromium\Platform\Display;
use Phpromium\Shell\Icons\FaviconLoader;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Palette\Palette;
use Phpromium\Shell\Palette\PaletteLayout;
use Phpromium\Shell\Palette\Visits;
use Phpromium\Shell\Session\Preferences;
use Phpromium\Shell\Session\SessionStore;
use Phpromium\Shell\Sidebar\Control;
use Phpromium\Shell\Sidebar\Hit;
use Phpromium\Shell\Sidebar\Sidebar;
use Phpromium\Shell\Stage\PageStage;
use Phpromium\Shell\Stage\Sky;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Tabs\Snapshot;
use Phpromium\Shell\Tabs\Tab;
use Phpromium\Shell\Tabs\TabList;

final class Shell
{
    private const SIDEBAR = 'sidebar';
    private const FRAME_TIME = 1 / 60;
    private const LOADING_FRAME_TIME = 1 / 30;
    private const COLLAPSE_LIMIT = 120;
    private const WHEEL_STEP = 57;
    private const LEFT_BUTTON = 1;
    private const MIDDLE_BUTTON = 2;
    private const WHEEL_UP = 4;
    private const WHEEL_DOWN = 5;
    private const BACK_BUTTON = 8;
    private const FORWARD_BUTTON = 9;

    public readonly TabList $tabs;
    public readonly InternalPages $internalPages;
    private readonly ShellView $view;
    private readonly PageStage $stage;
    private readonly Palette $palette;
    private readonly Visits $visits;
    private readonly Sidebar $sidebar;
    private readonly Loading $loading;
    private readonly FaviconLoader $favicons;
    private readonly Preferences $preferences;
    private ?Command $command = null;
    private bool $isResizing = false;
    private bool $isGrabbing = false;
    private float $nextFrame = 0;
    private Cursor $cursor = Cursor::Arrow;

    public PixelBounds $page {
        get => $this->view->layout->page;
    }
    public private(set) int $viewportWidth;
    public int $viewportHeight {
        get => $this->view->layout->pageHeight();
    }

    public function __construct(
        int $width,
        int $height,
        private readonly bool $isBare = true,
        private readonly Motion $motion = new Motion(false),
        ?Preferences $preferences = null,
        private readonly ?SessionStore $session = null,
    ) {
        $this->preferences = $preferences ?? Preferences::load(null);
        $this->tabs = new TabList(new Tab(PageLoader::HOME_URL));
        $this->internalPages = new InternalPages();
        $this->internalPages->theme = $this->preferences->theme;
        $this->visits = new Visits();
        $this->palette = new Palette($this->tabs, $this->visits);
        $this->loading = new Loading($motion);
        $this->stage = new PageStage($motion);
        $this->favicons = new FaviconLoader();
        $this->sidebar = new Sidebar($this->tabs, $motion);
        $motion->place(self::SIDEBAR, $this->wantedSidebarWidth($width));
        $layout = $this->layoutFor($width, $height);
        $this->viewportWidth = $layout->pageWidth();
        $this->view = new ShellView($layout, $this->stage, $this->palette, $this->sidebar->state, $this->loading, $motion, Theme::named($this->preferences->theme));
    }

    private function wantedSidebarWidth(int $windowWidth): int
    {
        return match (true) {
            $this->isBare => 0,
            $this->preferences->isCollapsed || !ShellLayout::allowsSidebar($windowWidth) => ShellLayout::RAIL_WIDTH,
            default => ShellLayout::clampSidebar($this->preferences->sidebarWidth, $windowWidth),
        };
    }

    private function layoutFor(int $width, int $height): ShellLayout
    {
        return new ShellLayout($width, $height, (int) round($this->motion->value(self::SIDEBAR)), $this->isBare);
    }

    public function attach(Display $display): void
    {
        $this->view->display = $display;
    }

    /** @return bool whether tabs of a session that ended badly were brought back */
    public function restoreSession(): bool
    {
        $recovered = $this->session?->recover() ?? [];
        if ($recovered === []) {
            return false;
        }
        $first = $this->tabs->active;
        foreach ($recovered as ['url' => $url, 'title' => $title, 'scroll' => $scroll, 'wasActive' => $wasActive]) {
            $isInternal = str_starts_with($url, 'about:');
            $tab = $this->tabs->open(new Tab($wasActive && !$isInternal ? InternalPages::CRASH_URL . '?' . rawurlencode($url) : $url, $title));
            $tab->scroll = $scroll;
        }
        $this->tabs->close($first);
        $this->sidebar->forget($first);
        $this->sidebar->arrange();

        return true;
    }

    public function resize(int $width, int $height): void
    {
        $this->motion->place(self::SIDEBAR, $this->wantedSidebarWidth($width));
        $this->rearrange($width, $height);
        $this->viewportWidth = $this->view->layout->pageWidth();
        $this->sidebar->scrollBy(0, $this->view->sidebarLayout());
    }

    private function rearrange(?int $width = null, ?int $height = null): void
    {
        $this->view->arrange($this->layoutFor($width ?? $this->view->layout->width, $height ?? $this->view->layout->height));
        $this->palette->limit = PaletteLayout::rowLimit($this->page);
    }

    public function takeCommand(): ?Command
    {
        [$command, $this->command] = [$this->command, null];

        return $command;
    }

    public function hasCommand(): bool
    {
        return $this->command !== null;
    }

    public function open(Tab $tab, bool $isActivated): void
    {
        $this->tabs->open($tab, $isActivated);
        $this->showTabs();
    }

    private function showTabs(): void
    {
        $layout = $this->view->sidebarLayout();
        $this->sidebar->arrange();
        $this->sidebar->reveal($layout);
        $this->view->damage(new PixelBounds(0, 0, $layout->width, $layout->height));
        $this->remember();
    }

    private function remember(): void
    {
        $this->session?->save($this->tabs);
    }

    public function close(): void
    {
        $this->session?->close();
    }

    public function suspend(Tab $tab, Canvas $canvas): void
    {
        $tab->snapshot = Snapshot::of($canvas->rows);
    }

    public function showSnapshot(Tab $tab): void
    {
        $this->stage->expectChange();
        $this->stage->show($tab->snapshot?->rows($this->viewportWidth, $this->viewportHeight) ?: Sky::rows($this->viewportWidth, $this->viewportHeight, $this->view->theme));
        $tab->snapshot = null;
        $this->view->damagePage();
    }

    public function startLoading(Tab $tab, string $url): void
    {
        $this->favicons->cancel();
        $tab->url = $url;
        $this->isBare || $this->loading->start();
        $this->setStatus('');
    }

    public function stopLoading(Tab $tab, string $url): void
    {
        $tab->url = $url;
        $this->loading->finish();
        $this->damageSidebar();
    }

    public function finishLoading(Tab $tab, Page $page, string $status): void
    {
        $this->stage->expectChange();
        if (Address::host($page->url) !== Address::host($tab->url)) {
            $tab->favicon = null;
        }
        $this->describe($tab, $page);
        $this->setStatus($status);
        $this->visits->add($page->url, $tab->label());
        $this->remember();
    }

    public function describe(Tab $tab, Page $page): void
    {
        $title = $page->title === $page->url ? '' : $page->title;
        if ($tab->url !== $page->url || $tab->title !== $title) {
            $tab->url = $page->url;
            $tab->title = $title;
            $this->damageSidebar();
        }
    }

    public function setStatus(string $status): void
    {
        $this->sidebar->state->status = $status;
        $this->damageSidebar();
    }

    private function damageSidebar(): void
    {
        $this->view->damage(new PixelBounds(0, 0, $this->view->layout->sidebarWidth, $this->view->layout->height));
    }

    public function settle(Tab $tab, Page $page): void
    {
        if ($this->loading->isRunning()) {
            $this->loading->finish();
            $this->favicons->request($tab, $page);
            $this->damageSidebar();
            $this->view->damage($this->view->layout->loadingArea());
        }
    }

    public function loadIcon(): bool
    {
        if ($this->favicons->advance()) {
            $this->damageSidebar();
        }

        return $this->favicons->isWaiting();
    }

    public function presentPage(Canvas $canvas): void
    {
        $this->stage->show($canvas->rows);
        $this->view->damagePage();
        $this->tick();
    }

    /** @return list<string> */
    public function compose(): array
    {
        return $this->view->compose();
    }

    public function timeUntilFrame(): float
    {
        return $this->motion->isMoving() || $this->loading->isRunning() ? max(0.0, $this->nextFrame - $this->motion->now()) : INF;
    }

    public function tick(): void
    {
        $now = $this->motion->now();
        if ($now >= $this->nextFrame && ($this->motion->isMoving() || $this->loading->isRunning())) {
            $this->nextFrame = $now + ($this->motion->isMoving() ? self::FRAME_TIME : self::LOADING_FRAME_TIME);
            if ($this->loading->isRunning()) {
                $this->view->damage($this->view->layout->loadingArea());
                $this->view->damage($this->sidebar->iconArea($this->tabs->active, $this->view->sidebarLayout()));
            }
            foreach ($this->motion->advance() as $name) {
                $this->damageMoved($name);
            }
            $this->loading->update();
        }
        $this->view->flush();
    }

    private function damageMoved(string $name): void
    {
        $layout = $this->view->sidebarLayout();
        match (explode(':', $name)[0]) {
            self::SIDEBAR => $this->moveSidebar(),
            'hover' => $this->damageHovered($name),
            'tab', 'open', Sidebar::SELECTION => $this->view->damage($layout->list()),
            ShellView::HIGHLIGHT => $this->view->damagePanel(),
            ShellView::PANEL, PageStage::VEIL, PageStage::DISSOLVE => $this->view->damagePage(),
            default => null,
        };
    }

    private function damageHovered(string $name): void
    {
        [, $control, $id] = explode(':', $name);
        $layout = $this->view->sidebarLayout();
        $tab = $this->tabs->find((int) $id);
        $this->view->damage($tab === null ? $layout->bounds(Control::from($control)) : $this->sidebar->tabArea($tab, $layout));
    }

    private function moveSidebar(): void
    {
        if ((int) round($this->motion->value(self::SIDEBAR)) !== $this->view->layout->sidebarWidth) {
            $this->rearrange();
        }
        if (!$this->motion->isMoving(self::SIDEBAR) && !$this->isResizing) {
            $this->viewportWidth = $this->view->layout->pageWidth();
        }
    }

    /** @param list<string|int> $event */
    public function handle(array $event): bool
    {
        return match ($event[0]) {
            'expose' => $this->repaint(),
            'key' => $this->pressKey(new Key($event[1], $event[2])),
            'press' => $this->press($event[1], $event[2], $event[3]),
            'release' => $this->release(),
            'move' => $this->movePointer($event[1], $event[2]),
            'leave' => $this->leavePointer(),
            'paste' => $this->paste($event[1]),
            'quit' => $this->order(new Command(CommandKind::Quit)),
            default => false,
        };
    }

    private function repaint(): bool
    {
        $this->view->damageAll();

        return true;
    }

    private function order(Command $command): bool
    {
        $this->command = $command;

        return true;
    }

    public function pressKey(Key $key): bool
    {
        return $this->pressShortcut($key) || $this->typeInPalette($key);
    }

    private function pressShortcut(Key $key): bool
    {
        if ($key->hasAlt && !$key->hasControl && ($key->symbol === Key::LEFT || $key->symbol === Key::RIGHT)) {
            return $this->travel($key->symbol === Key::LEFT ? -1 : 1);
        }
        if ($key->symbol === Key::F5) {
            return $this->reload();
        }
        if (!$key->hasControl) {
            return false;
        }

        return match (true) {
            $key->symbol === Key::TAB => $this->stepTab($key->hasShift ? -1 : 1),
            $key->symbol === Key::BACK_TAB => $this->stepTab(-1),
            $key->is('T') => $this->reopenTab(),
            $key->is('B') => $this->toggleSidebar(),
            $key->is('D') => $this->switchTheme(),
            $key->is('t') => $this->openPalette(true),
            $key->is('l') => $this->openPalette(false),
            $key->is('r') => $this->reload(),
            $key->is('w') => $this->closeTab($this->tabs->active),
            $key->is('q') => $this->order(new Command(CommandKind::Quit)),
            preg_match('/^[1-9]$/', $key->text) === 1 => $this->activateNumber((int) $key->text),
            default => false,
        };
    }

    private function travel(int $steps): bool
    {
        return !$this->tabs->active->history->canMove($steps) || $this->order(new Command(CommandKind::Travel, steps: $steps));
    }

    private function reload(): bool
    {
        $url = $this->tabs->active->url;
        $wanted = Address::wanted($url);

        return $this->order($wanted === $url ? new Command(CommandKind::Reload) : new Command(CommandKind::Open, $wanted));
    }

    private function stepTab(int $direction): bool
    {
        $this->tabs->step($direction);
        $this->showTabs();

        return true;
    }

    private function activateNumber(int $number): bool
    {
        $this->tabs->activateNumber($number);
        $this->showTabs();

        return true;
    }

    private function reopenTab(): bool
    {
        $this->tabs->reopen();
        $this->showTabs();

        return true;
    }

    private function closeTab(Tab $tab): bool
    {
        if (!$this->tabs->close($tab)) {
            return $this->order(new Command(CommandKind::Quit));
        }
        $this->sidebar->forget($tab);
        $this->showTabs();

        return true;
    }

    private function toggleSidebar(): bool
    {
        if (ShellLayout::allowsSidebar($this->view->layout->width)) {
            $this->preferences->isCollapsed = !$this->preferences->isCollapsed;
            $this->preferences->save();
            $this->slideSidebar();
        }

        return true;
    }

    private function slideSidebar(): void
    {
        $this->motion->animate(self::SIDEBAR, $this->wantedSidebarWidth($this->view->layout->width), Motion::SLOW);
        $this->motion->isMoving(self::SIDEBAR) || $this->moveSidebar();
    }

    private function switchTheme(): bool
    {
        $theme = $this->view->theme = $this->view->theme->opposite();
        $this->preferences->theme = $this->internalPages->theme = $theme->name;
        $this->preferences->save();
        $this->view->damageAll();
        if (str_starts_with($this->tabs->active->url, 'about:')) {
            $this->order(new Command(CommandKind::Reload));
        }

        return true;
    }

    private function openPalette(bool $opensTab): bool
    {
        if ($this->palette->isOpen && $this->palette->opensTab === $opensTab) {
            return $this->closePalette();
        }
        $this->palette->limit = PaletteLayout::rowLimit($this->page);
        $this->palette->open($opensTab ? '' : Address::editable($this->tabs->active->url), $opensTab);
        $this->motion->place(ShellView::HIGHLIGHT, 0);
        $this->motion->animate(PageStage::VEIL, 1);
        $this->motion->animate(ShellView::PANEL, 1);
        $this->view->damagePage();

        return true;
    }

    private function closePalette(): bool
    {
        $this->palette->close();
        $this->motion->animate(PageStage::VEIL, 0, Motion::FAST);
        $this->motion->animate(ShellView::PANEL, 0, Motion::FAST);
        $this->view->damagePage();

        return true;
    }

    private function typeInPalette(Key $key): bool
    {
        if (!$this->palette->isOpen) {
            return false;
        }
        match (true) {
            $key->isEnter() => $this->submitPalette(),
            $key->symbol === Key::ESCAPE => $this->closePalette(),
            $key->symbol === Key::UP, $key->symbol === Key::BACK_TAB => $this->palette->step(-1),
            $key->symbol === Key::DOWN, $key->symbol === Key::TAB => $this->palette->step(1),
            $key->hasControl && $key->is('a') => $this->palette->field->selectAll(),
            $key->hasControl && $key->is('v') => $this->view->display?->requestClipboard(),
            $key->hasControl && $key->is('c') => $this->copySelection(),
            $key->hasControl && $key->is('x') => $this->copySelection() && $this->palette->edit(new Key(Key::DELETE, 0)),
            default => $this->palette->edit($key),
        };
        $this->showSelected();

        return true;
    }

    private function showSelected(): void
    {
        $this->motion->animate(ShellView::HIGHLIGHT, max(0, $this->palette->selected), Motion::FAST);
        $this->view->damagePanel();
    }

    private function copySelection(): bool
    {
        if ($this->palette->field->hasSelection()) {
            $this->view->display?->offerClipboard($this->palette->field->selectedText());
        }

        return $this->palette->field->hasSelection();
    }

    private function paste(string $text): bool
    {
        if ($this->palette->isOpen) {
            $this->palette->paste($text);
            $this->showSelected();
        }

        return true;
    }

    private function submitPalette(): void
    {
        $choice = $this->palette->choice();
        $text = trim($this->palette->field->text);
        $opensTab = $this->palette->opensTab;
        $this->closePalette();
        $tab = $choice?->tab === null ? null : $this->tabs->find($choice->tab);
        if ($tab !== null) {
            $this->activateTab($tab);
            return;
        }
        $url = $choice->url ?? ($text === '' ? PageLoader::HOME_URL : Url::fromUserInput($text));
        if ($opensTab) {
            $this->open(new Tab($url), true);
        } elseif ($choice !== null || $text !== '') {
            $this->order(new Command(CommandKind::Open, $url));
        }
    }

    private function activateTab(Tab $tab): void
    {
        $this->tabs->activate($tab);
        $this->showTabs();
    }

    public function press(int $button, int $x, int $y): bool
    {
        if ($button === self::BACK_BUTTON || $button === self::FORWARD_BUTTON) {
            return $this->travel($button === self::BACK_BUTTON ? -1 : 1);
        }
        if ($this->view->layout->isInPage($x, $y)) {
            return $this->palette->isOpen && $this->pressPalette($button, $x, $y);
        }
        $this->isGrabbing = true;
        $layout = $this->view->sidebarLayout();
        if ($button === self::WHEEL_UP || $button === self::WHEEL_DOWN) {
            $this->sidebar->scrollBy($button === self::WHEEL_UP ? -self::WHEEL_STEP : self::WHEEL_STEP, $layout);
            $this->view->damage($layout->list());
            $this->isGrabbing = false;
            return true;
        }
        $hit = $this->hitAt($x, $y);
        if ($hit !== null && ($button === self::LEFT_BUTTON || ($button === self::MIDDLE_BUTTON && $hit->tab !== null))) {
            $this->pressControl($button === self::MIDDLE_BUTTON ? new Hit(Control::CloseTab, $hit->tab) : $hit, $y);
        }

        return true;
    }

    private function hitAt(int $x, int $y): ?Hit
    {
        return $this->isBare ? null : $this->view->sidebarLayout()->hit($x, $y, $this->tabs->tabs, $this->sidebar->state->scroll);
    }

    private function pressControl(Hit $hit, int $y): void
    {
        $tab = $hit->tab === null ? null : $this->tabs->find($hit->tab);
        match ($hit->control) {
            Control::Toggle => $this->toggleSidebar(),
            Control::Back => $this->travel(-1),
            Control::Forward => $this->travel(1),
            Control::Reload => $this->reload(),
            Control::Address => $this->openPalette(false),
            Control::NewTab => $this->openPalette(true),
            Control::Appearance => $this->switchTheme(),
            Control::Edge => $this->isResizing = ShellLayout::allowsSidebar($this->view->layout->width),
            Control::CloseTab => $this->closeTab($tab),
            Control::Tab => $this->pressTab($tab, $y),
        };
    }

    private function pressTab(Tab $tab, int $y): void
    {
        $this->activateTab($tab);
        $this->sidebar->grab($tab, $y);
    }

    private function pressPalette(int $button, int $x, int $y): bool
    {
        $layout = $this->view->paletteLayout();
        if ($button !== self::LEFT_BUTTON) {
            return true;
        }
        $row = $layout->rowAt($x, $y);
        if ($row !== null) {
            $this->palette->select($row);
            $this->submitPalette();
        } elseif ($layout->isInInput($x, $y)) {
            $this->palette->field->place($this->view->caretAt($x));
            $this->view->damagePanel();
        } elseif (!$layout->contains($x, $y)) {
            $this->closePalette();
        }
        $this->isGrabbing = true;

        return true;
    }

    public function release(): bool
    {
        $wasGrabbing = $this->isGrabbing;
        $this->isGrabbing = false;
        if ($this->isResizing) {
            $this->isResizing = false;
            $this->preferences->save();
            $this->slideSidebar();
        }
        if ($this->sidebar->isHolding()) {
            $this->sidebar->drop();
            $this->remember();
        }

        return $wasGrabbing;
    }

    public function movePointer(int $x, int $y): bool
    {
        if ($this->isResizing) {
            $this->dragEdge($x);
            return true;
        }
        if ($this->sidebar->isHolding()) {
            $this->sidebar->drag($y, $this->view->sidebarLayout()) && $this->view->damage($this->view->sidebarLayout()->list());
            return true;
        }
        $isInPage = $this->view->layout->isInPage($x, $y);
        $hit = $isInPage ? null : $this->hitAt($x, $y);
        $this->sidebar->hover($hit);
        $isInInput = $isInPage && $this->palette->isOpen && $this->view->paletteLayout()->isInInput($x, $y);
        $this->useCursor(match (true) {
            $isInInput => Cursor::Text,
            $hit?->control === Control::Edge && ShellLayout::allowsSidebar($this->view->layout->width) => Cursor::Resize,
            default => Cursor::Arrow,
        });
        if ($isInPage && $this->palette->isOpen) {
            $row = $this->view->paletteLayout()->rowAt($x, $y);
            if ($row !== null && $row !== $this->palette->selected) {
                $this->palette->select($row);
                $this->showSelected();
            }
            return true;
        }

        return !$isInPage;
    }

    private function dragEdge(int $x): void
    {
        $this->preferences->isCollapsed = $x < self::COLLAPSE_LIMIT;
        if (!$this->preferences->isCollapsed) {
            $this->preferences->sidebarWidth = ShellLayout::clampSidebar($x, $this->view->layout->width);
        }
        $this->motion->place(self::SIDEBAR, $this->wantedSidebarWidth($this->view->layout->width));
        $this->rearrange();
    }

    private function useCursor(Cursor $cursor): void
    {
        if ($cursor !== $this->cursor) {
            $this->cursor = $cursor;
            $this->view->display?->setCursor($cursor);
        }
    }

    private function leavePointer(): bool
    {
        $this->sidebar->isHolding() || $this->isResizing || $this->sidebar->hover(null);

        return true;
    }
}
