<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Browser\Key;
use Phpromium\Browser\Page;
use Phpromium\Browser\PageLoader;
use Phpromium\Css\ColorScheme;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Platform\Cursor;
use Phpromium\Platform\Display;
use Phpromium\Platform\FrameLook;
use Phpromium\Platform\ManagedWindow;
use Phpromium\Shell\Icons\FaviconLoader;
use Phpromium\Shell\Icons\IconStore;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Palette\Palette;
use Phpromium\Shell\Palette\PaletteControl;
use Phpromium\Shell\Palette\Visits;
use Phpromium\Shell\Session\Preferences;
use Phpromium\Shell\Session\SessionStore;
use Phpromium\Shell\Sidebar\Control;
use Phpromium\Shell\Sidebar\Hit;
use Phpromium\Shell\Sidebar\Sidebar;
use Phpromium\Shell\Stage\LivingGround;
use Phpromium\Shell\Stage\PageStage;
use Phpromium\Shell\Stage\Sky;
use Phpromium\Shell\Start\StartSites;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Tabs\Snapshot;
use Phpromium\Shell\Tabs\Tab;
use Phpromium\Shell\Tabs\TabList;
use Phpromium\Shell\Toolbar\AddressBar;
use Phpromium\Shell\Toolbar\ButtonLayout;
use Phpromium\Shell\Toolbar\Toolbar;
use Phpromium\Shell\Toolbar\ToolbarControl;
use Phpromium\Shell\Toolbar\ToolbarLayout;
use Phpromium\Shell\Toolbar\ToolbarState;

final class Shell
{
    private const SIDEBAR = 'sidebar';
    private const FRAME_TIME = 1 / 60;
    private const LOADING_FRAME_TIME = 1 / 30;
    private const RESIZE_PAUSE = 0.12;
    private const MIN_WIDTH = 200;
    private const MIN_HEIGHT = 120;
    private const FRAME_SHADOW = 0.4;
    private const DARK_FRAME_SHADOW = 0.6;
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
    private readonly PaletteControl $palette;
    private readonly Visits $visits;
    private readonly Sidebar $sidebar;
    private readonly Toolbar $toolbar;
    private readonly Loading $loading;
    private readonly FaviconLoader $favicons;
    private readonly Preferences $preferences;
    private ?Command $command = null;
    private ?LivingGround $ground = null;
    private bool $isWatched = true;
    private bool $isResizing = false;
    /** @var array{int,int} */
    private array $pointer = [0, 0];
    private bool $isGrabbing = false;
    private float $nextFrame = 0;
    private Cursor $cursor = Cursor::Arrow;
    /** @var array<string,string|bool> */
    private array $toolbarLooks = [];
    private ?Theme $frameTheme = null;
    private ?float $resizedAt = null;

    public PixelBounds $page {
        get => $this->view->layout->page;
    }
    public private(set) int $viewportWidth;
    public private(set) int $viewportHeight;

    public function __construct(
        int $width,
        int $height,
        private readonly bool $isBare = true,
        private readonly Motion $motion = new Motion(false),
        ?Preferences $preferences = null,
        private readonly ?SessionStore $session = null,
        ?IconStore $icons = null,
        ?ButtonLayout $buttons = null,
    ) {
        $this->preferences = $preferences ?? Preferences::load(null);
        $this->tabs = new TabList(new Tab(PageLoader::HOME_URL));
        $this->visits = new Visits();
        $this->favicons = new FaviconLoader($icons);
        $this->internalPages = new InternalPages(new StartSites($this->visits, $this->favicons));
        $palette = new Palette($this->tabs, $this->visits);
        $this->loading = new Loading($motion);
        $this->stage = new PageStage($motion);
        $this->sidebar = new Sidebar($this->tabs, $motion);
        $state = new ToolbarState($this->tabs, $this->loading, new Palette($this->tabs, $this->visits), $buttons);
        $layout = new ShellLayout($width, $height, $this->wantedSidebarWidth($width), $isBare);
        $motion->place(self::SIDEBAR, $layout->sidebarWidth);
        $this->view = new ShellView($layout, $this->stage, $palette, $this->sidebar->state, $this->loading, $motion, $state, Theme::named($this->preferences->theme));
        $this->settleViewport();
        $this->sidebar->state->theme = $this->preferences->choice;
        ColorScheme::set($this->preferences->theme);
        $this->palette = new PaletteControl($palette, $this->view, $motion, $this->tabs, $this->submit(...));
        $this->toolbar = new Toolbar($state, new AddressBar($state->address, $this->view, $motion, $this->tabs, $this->submit(...)), $motion);
    }

    private function settleViewport(): void
    {
        $this->viewportWidth = $this->view->layout->pageWidth();
        $this->viewportHeight = $this->view->layout->pageHeight();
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
        return new ShellLayout($width, $height, (int) round($this->motion->value(self::SIDEBAR)), $this->isBare, $this->toolbar->state->isFullScreen);
    }

    public function attach(Display $display): void
    {
        $this->view->display = $display;
        $this->toolbar->handle->window = $display instanceof ManagedWindow ? $display : null;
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

    public function resize(int $width, int $height): bool
    {
        $width = max(self::MIN_WIDTH, $width);
        $this->motion->place(self::SIDEBAR, $this->toolbar->state->isFullScreen ? 0 : $this->wantedSidebarWidth($width));
        $this->rearrange($width, max(self::MIN_HEIGHT, $height));
        $this->resizedAt = $this->motion->now();
        $this->sidebar->scrollBy(0, $this->view->sidebarLayout());

        return true;
    }

    private function followWindow(bool $isActive, bool $isMaximized, bool $isFullScreen): bool
    {
        $state = $this->toolbar->state;
        $wasFullScreen = $state->isFullScreen;
        [$state->isActive, $state->isMaximized, $state->isFullScreen] = [$isActive, $isMaximized, $isFullScreen];
        if ($wasFullScreen !== $isFullScreen) {
            $this->toolbar->address->blur();
            $this->resize($this->view->layout->width, $this->view->layout->height);
        }
        $this->view->damageToolbar();

        return true;
    }

    private function rearrange(?int $width = null, ?int $height = null): void
    {
        $this->view->arrange($this->layoutFor($width ?? $this->view->layout->width, $height ?? $this->view->layout->height));
    }

    public function takeCommand(): ?Command
    {
        [$command, $this->command] = [$this->command, null];

        return $command;
    }

    public function isLeavingPage(): bool
    {
        return $this->command !== null && $this->command->kind !== CommandKind::Restyle;
    }

    public function takeRestyle(): bool
    {
        if ($this->command?->kind !== CommandKind::Restyle) {
            return false;
        }
        $this->command = null;

        return true;
    }

    public function open(Tab $tab, bool $isActivated): void
    {
        $this->tabs->open($tab, $isActivated);
        $this->showTabs();
    }

    private function showTabs(): void
    {
        $this->toolbar->address->blur();
        $layout = $this->view->sidebarLayout();
        $this->sidebar->arrange();
        $this->sidebar->reveal($layout);
        $this->view->damageSidebar();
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
        $this->ground = null;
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
        $this->view->damageSidebar();
    }

    public function finishLoading(Tab $tab, Page $page, string $status): void
    {
        if ($page->isInternal && $this->stage->isEmpty() && !$this->isBare) {
            $this->stage->show(Sky::rows($this->viewportWidth, $this->viewportHeight, $this->view->theme));
        }
        $isLively = $page->url === PageLoader::HOME_URL && $this->motion->isEnabled && !$this->isBare;
        $this->ground = $isLively ? $this->ground ?? new LivingGround($this->motion->now()) : null;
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
            $this->view->damageSidebar();
        }
    }

    public function setStatus(string $status): void
    {
        $this->sidebar->state->status = $status;
        $this->view->damageSidebar();
    }

    public function settle(Tab $tab, Page $page): void
    {
        if ($this->loading->isRunning()) {
            $this->loading->finish();
            $this->favicons->request($tab, $page);
            $this->view->damageSidebar();
            $this->view->damage($this->view->layout->loadingArea());
        }
    }

    public function loadIcon(): bool
    {
        if ($this->favicons->advance()) {
            $this->view->damageSidebar();
        }

        return $this->favicons->isWaiting();
    }

    public bool $isRevealing {
        get => $this->view->isRevealing;
    }
    public bool $isInTransition {
        get => $this->view->isRevealing || $this->resizedAt !== null || $this->motion->isMoving(self::SIDEBAR) || $this->motion->isMoving(ShellView::PANEL);
    }

    public function revealWithoutPage(): void
    {
        $this->view->release();
    }

    public function expectPageChange(): void
    {
        $this->stage->expectChange();
    }

    public function presentPage(Canvas $canvas): void
    {
        if ($this->view->isHeld) {
            $this->stage->changeAtOnce();
            $this->view->release();
        }
        $this->stage->show($this->ground?->cover($canvas->rows, $this->view->theme) ?? $canvas->rows);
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
        $now = $this->motion->now();
        $wait = $this->motion->isMoving() || $this->loading->isRunning() ? max(0.0, $this->nextFrame - $now) : INF;

        if ($this->resizedAt !== null) {
            $wait = min($wait, max(0.0, $this->resizedAt + self::RESIZE_PAUSE - $now));
        }

        return $this->canMoveGround() ? min($wait, $this->ground->timeUntilStep($now)) : $wait;
    }

    private function canMoveGround(): bool
    {
        return $this->ground !== null && $this->isWatched && !$this->isInTransition && !$this->palette->isOpen && !$this->toolbar->state->address->hasList() && !$this->motion->isMoving(PageStage::DISSOLVE) && !$this->motion->isMoving(PageStage::VEIL);
    }

    public function tick(): void
    {
        $now = $this->motion->now();
        if ($this->preferences->follow($now)) {
            $this->useTheme($this->appearanceCenter());
        }
        if ($this->resizedAt !== null && $now - $this->resizedAt >= self::RESIZE_PAUSE) {
            $this->resizedAt = null;
            $this->settleViewport();
        }
        $this->followToolbar();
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
        $this->dressFrame();
        if ($this->canMoveGround()) {
            foreach ($this->ground->step($now) as $top => $rows) {
                $this->stage->replace($top, $rows);
                $this->view->presentPart($top, $rows);
            }
        }
    }

    private function followToolbar(): void
    {
        $looks = $this->toolbar->state->looks();
        if ($looks === $this->toolbarLooks) {
            return;
        }
        foreach (array_diff_assoc($looks, $this->toolbarLooks) as $control => $look) {
            $this->view->damage($this->view->toolbarLayout()?->bounds(ToolbarControl::from($control)));
        }
        $this->toolbarLooks = $looks;
        $this->toolbar->address->refresh();
    }

    private function dressFrame(): void
    {
        $theme = $this->view->theme;
        if ($theme !== $this->frameTheme && !$this->view->isRevealing) {
            $this->frameTheme = $theme;
            $this->toolbar->handle->window?->dress(new FrameLook($theme->line, $theme->isDark ? self::DARK_FRAME_SHADOW : self::FRAME_SHADOW));
        }
    }

    private function damageMoved(string $name): void
    {
        $layout = $this->view->sidebarLayout();
        match (explode(':', $name)[0]) {
            self::SIDEBAR => $this->moveSidebar(),
            'hover' => $this->damageHovered($name),
            'toolbar' => $this->view->damage($this->view->toolbarLayout()?->bounds(ToolbarControl::from(explode(':', $name)[1]))),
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
            $this->settleViewport();
        }
    }

    /** @param list<string|int|bool> $event */
    public function handle(array $event): bool
    {
        return match ($event[0]) {
            'expose' => $this->repaint(),
            'key' => $this->pressKey(new Key($event[1], $event[2])),
            'press' => $this->press($event[1], $event[2], $event[3]),
            'release' => $this->release(),
            'move' => $this->movePointer($event[1], $event[2]),
            'leave' => $this->leavePointer(),
            'attention' => $this->watch($event[1]),
            'paste' => $this->toolbar->address->paste($event[1]) || $this->palette->paste($event[1]),
            'resize' => $this->resize($event[1], $event[2]),
            'window' => $this->followWindow($event[1], $event[2], $event[3]),
            'quit' => $this->order(new Command(CommandKind::Quit)),
            default => false,
        };
    }

    private function watch(bool $isWatched): bool
    {
        $this->isWatched = $isWatched;
        $isWatched && $this->ground?->wake($this->motion->now());

        return true;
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
        $this->ground?->wake($this->motion->now());

        return $this->pressShortcut($key) || $this->toolbar->address->type($key) || $this->palette->type($key);
    }

    private function pressShortcut(Key $key): bool
    {
        if ($key->hasAlt && !$key->hasControl && ($key->symbol === Key::LEFT || $key->symbol === Key::RIGHT)) {
            return $this->travel($key->symbol === Key::LEFT ? -1 : 1);
        }
        if (!$key->hasControl) {
            return match (true) {
                $key->symbol === Key::F5 => $this->reload(),
                $key->symbol === Key::F6, $key->hasAlt && $key->is('d') => $this->focusAddress(),
                $key->symbol === Key::F11 => $this->toggleFullScreen(),
                $key->symbol === Key::ESCAPE => !$this->isTyping() && $this->stop(),
                default => false,
            };
        }

        return match (true) {
            $key->symbol === Key::TAB => $this->stepTab($key->hasShift ? -1 : 1),
            $key->symbol === Key::BACK_TAB => $this->stepTab(-1),
            $key->is('T') => $this->reopenTab(),
            $key->is('B') => $this->toggleSidebar(),
            $key->is('D') => $this->switchTheme($this->appearanceCenter()),
            $key->is('t') => $this->openNewTab(),
            $key->is('l') => $this->focusAddress(),
            $key->is('k') => $this->togglePalette(),
            $key->is('r'), $key->is('R') => $this->reload(),
            $key->is('w') => $this->closeTab($this->tabs->active),
            $key->is('q') => $this->order(new Command(CommandKind::Quit)),
            preg_match('/^[1-9]$/', $key->text) === 1 => $this->activateNumber((int) $key->text),
            default => false,
        };
    }

    private function isTyping(): bool
    {
        return $this->palette->isOpen || $this->toolbar->address->isFocused;
    }

    private function focusAddress(): bool
    {
        if ($this->view->toolbarLayout() === null) {
            return $this->togglePalette();
        }
        $this->palette->dismiss();
        $this->toolbar->address->focus();

        return true;
    }

    private function togglePalette(): bool
    {
        $this->toolbar->address->blur();

        return $this->palette->toggle();
    }

    private function openNewTab(): bool
    {
        $this->open(new Tab(PageLoader::HOME_URL), true);

        return $this->view->toolbarLayout() === null || $this->focusAddress();
    }

    private function toggleFullScreen(): bool
    {
        $this->toolbar->handle->window?->toggleFullScreen();

        return true;
    }

    private function stop(): bool
    {
        return $this->loading->isPending() && $this->order(new Command(CommandKind::Stop));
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
        if (!$this->toolbar->state->isFullScreen && ShellLayout::allowsSidebar($this->view->layout->width)) {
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

    /** @return array{int,int} */
    private function appearanceCenter(): array
    {
        $button = $this->view->sidebarLayout()->bounds(Control::Appearance);

        return [intdiv($button->left + $button->right, 2), intdiv($button->top + $button->bottom, 2)];
    }

    /** @param array{int,int} $center */
    private function switchTheme(array $center): bool
    {
        $this->preferences->chooseNext($this->motion->now());
        $this->sidebar->state->theme = $this->preferences->choice;
        $this->setStatus("{$this->preferences->choice->value} theme");
        $this->view->flush();
        $this->useTheme($center);

        return true;
    }

    /** @param array{int,int} $center */
    private function useTheme(array $center): void
    {
        $this->sidebar->state->theme = $this->preferences->choice;
        $theme = Theme::named($this->preferences->theme);
        if ($theme->name === $this->view->theme->name) {
            return;
        }
        if ($this->motion->isEnabled && !$this->isBare && $this->view->display !== null && !$this->stage->isEmpty()) {
            $this->view->hold($center[0], $center[1], $theme->isDark, Theme::BLUE);
        }
        $this->view->theme = $theme;
        $this->view->damageAll();
        ColorScheme::set($theme->name);
        $this->order(new Command(CommandKind::Restyle));
    }

    private function submit(string $url, ?int $tab): void
    {
        $open = $tab === null ? null : $this->tabs->find($tab);
        if ($open !== null) {
            $this->activateTab($open);
        } else {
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
        $this->pointer = [$x, $y];
        if ($button === self::BACK_BUTTON || $button === self::FORWARD_BUTTON) {
            return $this->travel($button === self::BACK_BUTTON ? -1 : 1);
        }
        $toolbar = $this->view->toolbarLayout();
        if ($toolbar?->contains($x, $y)) {
            return $this->pressToolbar($button, $x, $y, $toolbar);
        }
        if ($this->toolbar->address->pressList($button === self::LEFT_BUTTON, $x, $y)) {
            return $this->isGrabbing = true;
        }
        $isWheel = $button === self::WHEEL_UP || $button === self::WHEEL_DOWN;
        $isWheel || $this->toolbar->address->blur();
        if ($this->view->layout->isInPage($x, $y)) {
            $this->isGrabbing = $this->palette->isOpen;
            return $this->palette->press($button === self::LEFT_BUTTON, $x, $y);
        }
        $this->isGrabbing = true;
        $layout = $this->view->sidebarLayout();
        if ($isWheel) {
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

    private function pressToolbar(int $button, int $x, int $y, ToolbarLayout $layout): bool
    {
        $this->palette->dismiss();
        $this->toolbar->press($button, $x, $y, $layout);

        return $this->isGrabbing = true;
    }

    private function use(ToolbarControl $control): void
    {
        match ($control) {
            ToolbarControl::Toggle => $this->toggleSidebar(),
            ToolbarControl::Back => $this->travel(-1),
            ToolbarControl::Forward => $this->travel(1),
            ToolbarControl::Reload => $this->stop() || $this->reload(),
            ToolbarControl::Address => $this->focusAddress(),
            ToolbarControl::Minimize => $this->toolbar->handle->window?->minimize(),
            ToolbarControl::Maximize => $this->toolbar->handle->window?->toggleMaximized(),
            ToolbarControl::Close => $this->order(new Command(CommandKind::Quit)),
        };
    }

    private function hitAt(int $x, int $y): ?Hit
    {
        return !$this->view->layout->hasCard() ? null : $this->view->sidebarLayout()->hit($x, $y, $this->tabs->tabs, $this->sidebar->state->scroll);
    }

    private function pressControl(Hit $hit, int $y): void
    {
        $tab = $hit->tab === null ? null : $this->tabs->find($hit->tab);
        match ($hit->control) {
            Control::NewTab => $this->openNewTab(),
            Control::Appearance => $this->switchTheme($this->pointer),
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

    public function release(): bool
    {
        $wasGrabbing = $this->isGrabbing;
        $this->isGrabbing = false;
        $control = $this->toolbar->release(...[...$this->pointer, $this->view->toolbarLayout()]);
        if ($control !== null) {
            $this->view->damage($this->view->toolbarLayout()?->bounds($control));
            $this->use($control);
        }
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
        $this->pointer = [$x, $y];
        $toolbar = $this->view->toolbarLayout();
        if ($this->toolbar->drag($x, $y, $toolbar)) {
            return true;
        }
        if ($this->isResizing) {
            $this->dragEdge($x);
            return true;
        }
        if ($this->sidebar->isHolding()) {
            $this->sidebar->drag($y, $this->view->sidebarLayout()) && $this->view->damage($this->view->sidebarLayout()->list());
            return true;
        }
        $page = $this->view->layout->page;
        $isInPage = $this->view->layout->isInPage($x, $y);
        $isInPage ? $this->ground?->follow($x - $page->left, $y - $page->top, $this->motion->now()) : $this->ground?->leave();
        $control = $toolbar?->hit($x, $y);
        $hit = $isInPage || $toolbar?->contains($x, $y) ? null : $this->hitAt($x, $y);
        $this->sidebar->hover($hit);
        $this->toolbar->hover($control);
        $this->useCursor(match (true) {
            $control === ToolbarControl::Address, $isInPage && $this->palette->isOverInput($x, $y) => Cursor::Text,
            $hit?->control === Control::Edge && ShellLayout::allowsSidebar($this->view->layout->width) => Cursor::Resize,
            default => Cursor::Arrow,
        });

        return !$isInPage || $this->toolbar->address->movePointer($x, $y) || $this->palette->movePointer($x, $y);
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
        $this->ground?->leave();
        $this->sidebar->isHolding() || $this->isResizing || $this->sidebar->hover(null);
        $this->toolbar->hover(null);

        return true;
    }
}
