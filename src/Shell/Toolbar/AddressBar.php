<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

use Closure;
use Phpromium\Browser\Key;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Palette\Palette;
use Phpromium\Shell\Palette\PaletteLayout;
use Phpromium\Shell\ShellView;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Tabs\TabList;

final class AddressBar
{
    private readonly Clicks $clicks;
    private bool $isSelecting = false;
    private string $original = '';

    public bool $isFocused {
        get => $this->model->isOpen;
    }

    /** @param Closure(string,?int): void $submit receives the address and the tab that already shows it */
    public function __construct(
        private readonly Palette $model,
        private readonly ShellView $view,
        private readonly Motion $motion,
        private readonly TabList $tabs,
        private readonly Closure $submit,
    ) {
        $this->clicks = new Clicks();
    }

    public function focus(): void
    {
        $this->original = Address::editable($this->tabs->active->url);
        $this->model->limit = PaletteLayout::rowLimitBelow($this->view->layout->page);
        $this->change(fn() => $this->model->open($this->original, false));
    }

    public function blur(): void
    {
        $this->isSelecting = false;
        $this->isFocused && $this->change($this->model->close(...));
    }

    public function refresh(): void
    {
        if ($this->isFocused && !$this->model->isTyped && Address::editable($this->tabs->active->url) !== $this->original) {
            $this->focus();
        }
    }

    /** @param Closure(): mixed $change */
    private function change(Closure $change): void
    {
        $wasListed = $this->model->hasList();
        $change();
        $isListed = $this->model->hasList();
        $this->view->damageAddress();
        if ($isListed !== $wasListed) {
            $this->motion->place(ShellView::HIGHLIGHT, max(0, $this->model->selected));
            $this->motion->animate(ShellView::PANEL, $isListed ? 1 : 0, Motion::FAST);
            $this->view->damagePage();
        } elseif ($isListed) {
            $this->motion->animate(ShellView::HIGHLIGHT, max(0, $this->model->selected), Motion::FAST);
            $this->view->damagePanel();
        }
    }

    public function type(Key $key): bool
    {
        if (!$this->isFocused) {
            return false;
        }
        match (true) {
            $key->isEnter() => $this->submit(),
            $key->symbol === Key::ESCAPE => $this->blur(),
            $key->symbol === Key::UP, $key->symbol === Key::BACK_TAB => $this->change(fn() => $this->model->step(-1)),
            $key->symbol === Key::DOWN, $key->symbol === Key::TAB => $this->change(fn() => $this->model->step(1)),
            default => $this->change(fn() => $this->model->type($key, $this->view->display)),
        };

        return true;
    }

    public function paste(string $text): bool
    {
        $this->isFocused && $this->change(fn() => $this->model->paste($text));

        return $this->isFocused;
    }

    private function submit(): void
    {
        $destination = $this->model->destination();
        $this->blur();
        if ($destination !== null) {
            ($this->submit)(...$destination);
        }
    }

    public function press(int $x, int $y, float $now): void
    {
        $clicks = $this->clicks->add($x, $y, $now);
        if (!$this->isFocused) {
            $this->focus();
            return;
        }
        $position = $this->view->addressCaretAt($x);
        $this->change(fn() => match (true) {
            $clicks === 2 => $this->model->field->selectWord($position),
            $clicks > 2 => $this->model->field->selectAll(),
            default => $this->model->field->place($position),
        });
        $this->isSelecting = $clicks === 1;
    }

    /** @return bool whether the pointer is selecting text */
    public function drag(int $x): bool
    {
        $this->isSelecting && $this->change(fn() => $this->model->field->place($this->view->addressCaretAt($x), true));

        return $this->isSelecting;
    }

    public function release(): void
    {
        $this->isSelecting = false;
    }

    /** @return bool whether the point belongs to the list below the field */
    public function pressList(bool $isLeftButton, int $x, int $y): bool
    {
        $isInList = $this->movePointer($x, $y);
        $isInList && $isLeftButton && $this->view->paletteLayout()->rowAt($x, $y) !== null && $this->submit();

        return $isInList;
    }

    public function movePointer(int $x, int $y): bool
    {
        if (!$this->model->hasList() || !$this->view->paletteLayout()->contains($x, $y)) {
            return false;
        }
        $row = $this->view->paletteLayout()->rowAt($x, $y);
        if ($row !== null && $row !== $this->model->selected) {
            $this->change(fn() => $this->model->select($row));
        }

        return true;
    }
}
