<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Platform\Display;
use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Palette\Palette;
use Phpromium\Shell\Palette\PaletteLayout;
use Phpromium\Shell\Palette\PalettePainter;
use Phpromium\Shell\Sidebar\SidebarLayout;
use Phpromium\Shell\Sidebar\SidebarPainter;
use Phpromium\Shell\Sidebar\SidebarState;
use Phpromium\Shell\Stage\Ground;
use Phpromium\Shell\Stage\PageStage;
use Phpromium\Shell\Stage\Reveal;

final class ShellView
{
    public const PANEL = 'panel';
    public const HIGHLIGHT = 'highlight';
    private const PANEL_CELL = 2;
    private const PANEL_SLIDE = 10;

    public ?Display $display = null;
    public Theme $theme;
    private Canvas $surface;
    private readonly Damage $damage;
    private readonly Ground $ground;
    private readonly PalettePainter $palettePainter;
    private bool $isPageDamaged = true;
    private bool $isPanelDamaged = false;
    /** @var list<string> */
    private array $staged = [];
    /** @var list<string> */
    private array $panel = [];
    private ?PaletteLayout $panelLayout = null;
    private bool $isEntering = false;
    private ?Reveal $reveal = null;
    public private(set) bool $isHeld = false;
    public bool $isRevealing {
        get => $this->reveal !== null;
    }

    public function __construct(
        public private(set) ShellLayout $layout,
        private readonly PageStage $stage,
        private readonly Palette $palette,
        private readonly SidebarState $sidebar,
        private readonly Loading $loading,
        private readonly Motion $motion,
        Theme $theme,
    ) {
        $this->theme = $theme;
        $this->ground = new Ground();
        $this->palettePainter = new PalettePainter();
        $this->surface = new Canvas($layout->width, $layout->height);
        $this->damage = new Damage($layout->window);
        $this->damageAll();
    }

    public function arrange(ShellLayout $layout): void
    {
        if ($layout->width !== $this->layout->width || $layout->height !== $this->layout->height) {
            $this->surface = new Canvas($layout->width, $layout->height);
            $this->damage->limitTo($layout->window);
            $this->reveal = null;
            $this->isHeld = false;
        }
        $this->layout = $layout;
        $this->damageAll();
    }

    public function sidebarLayout(): SidebarLayout
    {
        return new SidebarLayout($this->layout->sidebarWidth, $this->layout->height);
    }

    public function paletteLayout(): PaletteLayout
    {
        return new PaletteLayout($this->layout->page, count($this->palette->suggestions));
    }

    public function damage(?PixelBounds $area): void
    {
        $area === null || $this->damage->add($area);
    }

    public function damagePage(): void
    {
        $this->isPageDamaged = true;
    }

    public function damageEntrance(): void
    {
        $this->isEntering = true;
    }

    /** @param array{int,int,int,float} $accent */
    public function hold(PixelBounds $area, int $x, int $y, bool $isOpening, array $accent): void
    {
        $this->reveal = new Reveal($this->reveal?->rows() ?? $this->snapshot(), $area, $x, $y, $isOpening, $accent);
        $this->isHeld = true;
    }

    public function release(): void
    {
        $this->isHeld = false;
    }

    /** @return list<string> */
    private function snapshot(): array
    {
        $this->drawPage();

        return $this->surface->rows;
    }

    private function drawPage(): void
    {
        $this->surface->resetState();
        Pixels::draw($this->surface, $this->pageRows(), $this->layout->page->left, $this->layout->page->top);
    }

    public function damagePanel(): void
    {
        $this->isPanelDamaged = true;
    }

    public function damageAll(): void
    {
        $page = $this->layout->page;
        $window = $this->layout->window;
        $this->damage->add(new PixelBounds(0, 0, $page->left, $window->bottom));
        $this->damage->add(new PixelBounds($page->left, 0, $window->right, $page->top));
        $this->damage->add(new PixelBounds($page->left, $page->bottom, $window->right, $window->bottom));
        $this->damage->add(new PixelBounds($page->right, $page->top, $window->right, $page->bottom));
        $this->isPageDamaged = true;
    }

    public function flush(): void
    {
        if ($this->display === null || ($this->layout->isBare && $this->stage->isEmpty())) {
            return;
        }
        if ($this->reveal !== null) {
            $this->isHeld || $this->flushReveal($this->reveal, $this->display);
            return;
        }
        foreach ($this->damage->take() as $area) {
            $this->paint($area);
            $this->display->present(Pixels::slice($this->surface->rows, $area), $area->left, $area->top);
        }
        if ($this->isPageDamaged) {
            $this->display->present($this->pageRows(), $this->layout->page->left, $this->layout->page->top);
        } else {
            $this->isPanelDamaged && $this->palette->isOpen && $this->panelLayout !== null && $this->presentPanel();
            $this->isEntering && $this->presentEntrance();
        }
        $this->isPageDamaged = $this->isPanelDamaged = $this->isEntering = false;
    }

    private function flushReveal(Reveal $reveal, Display $display): void
    {
        $areas = $this->damage->take();
        $isStarting = !$reveal->isReady();
        foreach ($areas as $area) {
            $this->paint($area);
            $reveal->covers($area) || $display->present(Pixels::slice($this->surface->rows, $area), $area->left, $area->top);
        }
        if ($isStarting || $this->isPageDamaged || $this->isPanelDamaged || $this->isEntering) {
            $this->drawPage();
            $areas[] = $this->layout->page;
        }
        $this->isPageDamaged = $this->isPanelDamaged = $this->isEntering = false;
        $areas === [] || $reveal->show($this->surface->rows);
        if ($isStarting) {
            $this->motion->place(Reveal::MOTION, 0);
            $this->motion->animate(Reveal::MOTION, 1, Reveal::DURATION);
            $areas = [];
        }
        $frame = iterator_to_array($reveal->advance($this->motion->value(Reveal::MOTION), $areas), false);
        foreach ($frame as [$rows, $left, $top]) {
            $display->present($rows, $left, $top);
        }
        if (!$this->motion->isMoving(Reveal::MOTION)) {
            $this->reveal = null;
        }
    }

    private function presentEntrance(): void
    {
        [$rows, $left, $top] = $this->stage->enteringRows() ?? [$this->pageRows(), 0, 0];
        $this->display->present($rows, $this->layout->page->left + $left, $this->layout->page->top + $top);
    }

    private function presentPanel(): void
    {
        $layout = $this->paletteLayout();
        $previous = $this->panelLayout->panel;
        if ($layout->panel->bottom !== $previous->bottom || $this->motion->isMoving(self::PANEL)) {
            $this->display->present($this->pageRows(), $this->layout->page->left, $this->layout->page->top);
            return;
        }
        $this->paintPanel();
        $page = $this->layout->page;
        $rows = Corners::round($this->panel, $this->staged, $previous->left - $page->left, $previous->top - $page->top, PaletteLayout::RADIUS);
        $this->display->present($rows, $previous->left, $previous->top);
    }

    /** @return list<string> the whole window */
    public function compose(): array
    {
        $this->damage->take();
        $this->paint($this->layout->window);
        $page = $this->layout->page;
        Pixels::draw($this->surface, $this->pageRows(), $page->left, $page->top);

        return $this->surface->rows;
    }

    private function paint(PixelBounds $area): void
    {
        if ($this->layout->isBare) {
            $this->paintStrip();
            return;
        }
        $ground = $this->groundRows();
        Ground::restore($this->surface, $ground, $area);
        if ($area->left < $this->layout->sidebarWidth) {
            $this->sidebar->loadingTime = $this->loading->elapsed();
            (new SidebarPainter($this->surface, $ground, $this->sidebarLayout(), $this->theme, $this->motion))->paint($this->sidebar);
        }
        $elapsed = $this->loading->elapsed();
        $bar = $this->layout->loadingArea();
        if ($elapsed !== null && $area->overlaps($bar->left, $bar->top, $bar->right, $bar->bottom)) {
            $rows = LoadingBar::paint(Pixels::slice($ground, $bar), $elapsed, $this->motion->value(Loading::FINISH));
            Pixels::draw($this->surface, $rows, $bar->left, $bar->top);
        }
        $this->surface->resetState();
    }

    /** @return list<string> */
    private function groundRows(): array
    {
        $quiet = $this->sidebarLayout()->quietHeight(count($this->sidebar->tabs->tabs));

        return $this->ground->rows($this->layout, $this->theme, $quiet);
    }

    private function paintStrip(): void
    {
        $strip = new PixelBounds(0, 0, $this->layout->width, ShellLayout::BARE_STRIP);
        $this->surface->resetState();
        $this->surface->fillRect(0, 0, $strip->right, $strip->bottom, $this->theme->ground);
        Text::draw($this->surface, 16, $strip, $this->sidebar->tabs->active->url, $this->theme->ink, $strip->right - 32);
    }

    /** @return list<string> */
    private function pageRows(): array
    {
        $page = $this->layout->page;
        $this->staged = $this->stage->rows($this->layout->pageWidth(), $this->layout->pageHeight(), $this->theme);
        if ($this->layout->isBare) {
            return $this->staged;
        }

        return Corners::round($this->withPanel($this->staged), $this->groundRows(), $page->left, $page->top, ShellLayout::CARD_RADIUS);
    }

    private function paintPanel(): void
    {
        $this->panelLayout = $this->paletteLayout();
        $this->panel = $this->palettePainter->paint($this->palette, $this->panelLayout, $this->theme, $this->motion->value(self::HIGHLIGHT));
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private function withPanel(array $rows): array
    {
        $presence = $this->motion->value(self::PANEL);
        if ($presence <= 0) {
            $this->panelLayout = null;
            return $rows;
        }
        if ($this->palette->isOpen) {
            $this->paintPanel();
        }
        if ($this->panelLayout === null) {
            return $rows;
        }
        $panel = $this->panelLayout->panel;
        $left = $panel->left - $this->layout->page->left;
        $top = $panel->top - $this->layout->page->top - (int) round((1 - $presence) * self::PANEL_SLIDE);
        $width = $panel->right - $panel->left;
        foreach (Corners::round($this->panel, $rows, $left, $top, PaletteLayout::RADIUS) as $y => $row) {
            if (!isset($rows[$top + $y])) {
                continue;
            }
            if ($presence < 1) {
                $row = Bayer::mix(substr($rows[$top + $y], $left * 4, $width * 4), $row, Bayer::mask(Bayer::level($presence), $y, $width, self::PANEL_CELL));
            }
            $rows[$top + $y] = substr_replace($rows[$top + $y], $row, $left * 4, $width * 4);
        }

        return $rows;
    }

    public function caretAt(int $x): int
    {
        return $this->palettePainter->caretAt($this->palette->field, $x - $this->paletteLayout()->panel->left);
    }
}
