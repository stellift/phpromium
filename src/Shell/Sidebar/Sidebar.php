<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Tabs\Tab;
use Phpromium\Shell\Tabs\TabList;

final class Sidebar
{
    public const SELECTION = 'selection';
    private const DRAG_THRESHOLD = 5;

    public readonly SidebarState $state;
    public private(set) ?Hit $hovered = null;
    private ?Tab $dragged = null;
    private float $grabOffset = 0;
    private int $pressedAt = 0;
    private bool $isDragging = false;

    public function __construct(private readonly TabList $tabs, private readonly Motion $motion)
    {
        $this->state = new SidebarState($tabs);
        $motion->place('tab:' . $tabs->active->id, 0);
        $motion->place(self::SELECTION, 0);
    }

    /** @return list<Hit> the controls whose look changes */
    public function hover(?Hit $hit): array
    {
        $previous = $this->hovered;
        if ($hit?->key() === $previous?->key()) {
            return [];
        }
        $this->hovered = $hit;
        $previous === null || $this->motion->animate($previous->key(), 0, Motion::FAST);
        $hit === null || $this->motion->animate($hit->key(), 1, Motion::FAST);

        return array_values(array_filter([$previous, $hit]));
    }

    public function arrange(): void
    {
        foreach ($this->tabs->tabs as $index => $tab) {
            $target = $index * SidebarLayout::ROW;
            if ($this->isDragging && $tab === $this->dragged) {
                continue;
            }
            if ($this->motion->value("tab:$tab->id", -1) < 0) {
                $this->motion->place("tab:$tab->id", $target);
                $this->motion->animate("open:$tab->id", 1, Motion::NORMAL, 0);
            }
            $this->motion->animate("tab:$tab->id", $target);
        }
        if (!$this->isDragging || $this->dragged !== $this->tabs->active) {
            $this->motion->animate(self::SELECTION, $this->tabs->indexOf($this->tabs->active) * SidebarLayout::ROW);
        }
    }

    public function forget(Tab $tab): void
    {
        foreach (['tab:', 'open:', 'hover:tab:', 'hover:close-tab:'] as $name) {
            $this->motion->forget($name . $tab->id);
        }
        if ($this->hovered?->tab === $tab->id) {
            $this->hovered = null;
        }
        if ($this->dragged === $tab) {
            $this->dragged = null;
            $this->isDragging = false;
        }
    }

    public function scrollBy(float $distance, SidebarLayout $layout): void
    {
        $this->state->scroll = max(0.0, min($layout->maximumScroll(count($this->tabs->tabs)), $this->state->scroll + $distance));
    }

    public function reveal(SidebarLayout $layout): void
    {
        $list = $layout->list();
        $top = $this->tabs->indexOf($this->tabs->active) * SidebarLayout::ROW;
        $this->state->scroll = max($top + SidebarLayout::ROW - ($list->bottom - $list->top), min($top, $this->state->scroll));
        $this->scrollBy(0, $layout);
    }

    public function tabArea(Tab $tab, SidebarLayout $layout): PixelBounds
    {
        return $layout->tab($this->motion->value("tab:$tab->id") - $this->state->scroll)->intersect($layout->list());
    }

    public function iconArea(Tab $tab, SidebarLayout $layout): PixelBounds
    {
        $area = $this->tabArea($tab, $layout);

        return new PixelBounds($area->left, $area->top, $area->left + SidebarLayout::ROW_HEIGHT, $area->bottom);
    }

    public function grab(Tab $tab, int $y): void
    {
        $this->dragged = $tab;
        $this->pressedAt = $y;
        $this->isDragging = false;
        $this->grabOffset = $y - $this->motion->value("tab:$tab->id");
    }

    public function isHolding(): bool
    {
        return $this->dragged !== null;
    }

    /** @return bool whether the list changed */
    public function drag(int $y, SidebarLayout $layout): bool
    {
        $this->isDragging = $this->isDragging || abs($y - $this->pressedAt) > self::DRAG_THRESHOLD;
        if (!$this->isDragging) {
            return false;
        }
        $position = max(0.0, min((count($this->tabs->tabs) - 1) * SidebarLayout::ROW, $y - $this->grabOffset));
        $this->motion->place("tab:{$this->dragged->id}", $position);
        if ($this->dragged === $this->tabs->active) {
            $this->motion->place(self::SELECTION, $position);
        }
        $this->tabs->move($this->dragged, (int) round($position / SidebarLayout::ROW));
        $this->arrange();

        return true;
    }

    public function drop(): void
    {
        $this->isDragging = false;
        $this->dragged = null;
        $this->arrange();
    }
}
