<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Closure;
use Phpromium\Browser\Key;
use Phpromium\Browser\PageLoader;
use Phpromium\Net\Url;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\ShellView;
use Phpromium\Shell\Stage\PageStage;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Tabs\TabList;

final class PaletteControl
{
    public bool $isOpen {
        get => $this->palette->isOpen;
    }

    /** @param Closure(string,?int,bool): void $submit receives the address, the tab that already shows it and whether to open a tab */
    public function __construct(
        private readonly Palette $palette,
        private readonly ShellView $view,
        private readonly Motion $motion,
        private readonly TabList $tabs,
        private readonly Closure $submit,
    ) {}

    public function toggle(bool $opensTab): bool
    {
        if ($this->palette->isOpen && $this->palette->opensTab === $opensTab) {
            return $this->close();
        }
        $this->palette->limit = PaletteLayout::rowLimit($this->view->layout->page);
        $this->palette->open($opensTab ? '' : Address::editable($this->tabs->active->url), $opensTab);
        $this->motion->place(ShellView::HIGHLIGHT, 0);
        $this->motion->animate(PageStage::VEIL, 1);
        $this->motion->animate(ShellView::PANEL, 1);
        $this->view->damagePage();

        return true;
    }

    private function close(): bool
    {
        $this->palette->close();
        $this->motion->animate(PageStage::VEIL, 0, Motion::FAST);
        $this->motion->animate(ShellView::PANEL, 0, Motion::FAST);
        $this->view->damagePage();

        return true;
    }

    public function type(Key $key): bool
    {
        if (!$this->palette->isOpen) {
            return false;
        }
        match (true) {
            $key->isEnter() => $this->submit(),
            $key->symbol === Key::ESCAPE => $this->close(),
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

    private function copySelection(): bool
    {
        if ($this->palette->field->hasSelection()) {
            $this->view->display?->offerClipboard($this->palette->field->selectedText());
        }

        return $this->palette->field->hasSelection();
    }

    private function showSelected(): void
    {
        $this->motion->animate(ShellView::HIGHLIGHT, max(0, $this->palette->selected), Motion::FAST);
        $this->view->damagePanel();
    }

    public function paste(string $text): bool
    {
        if ($this->palette->isOpen) {
            $this->palette->paste($text);
            $this->showSelected();
        }

        return $this->palette->isOpen;
    }

    private function submit(): void
    {
        $choice = $this->palette->choice();
        $text = trim($this->palette->field->text);
        $opensTab = $this->palette->opensTab;
        $this->close();
        if ($choice !== null) {
            ($this->submit)($choice->url, $choice->tab, $opensTab);
        } elseif ($text !== '' || $opensTab) {
            ($this->submit)($text === '' ? PageLoader::HOME_URL : Url::fromUserInput($text), null, $opensTab);
        }
    }

    public function press(bool $isLeftButton, int $x, int $y): bool
    {
        if (!$this->palette->isOpen || !$isLeftButton) {
            return $this->palette->isOpen;
        }
        $layout = $this->view->paletteLayout();
        $row = $layout->rowAt($x, $y);
        if ($row !== null) {
            $this->palette->select($row);
            $this->submit();
        } elseif ($layout->isInInput($x, $y)) {
            $this->palette->field->place($this->view->caretAt($x));
            $this->view->damagePanel();
        } elseif (!$layout->contains($x, $y)) {
            $this->close();
        }

        return true;
    }

    public function isOverInput(int $x, int $y): bool
    {
        return $this->palette->isOpen && $this->view->paletteLayout()->isInInput($x, $y);
    }

    public function movePointer(int $x, int $y): bool
    {
        if (!$this->palette->isOpen) {
            return false;
        }
        $row = $this->view->paletteLayout()->rowAt($x, $y);
        if ($row !== null && $row !== $this->palette->selected) {
            $this->palette->select($row);
            $this->showSelected();
        }

        return true;
    }
}
