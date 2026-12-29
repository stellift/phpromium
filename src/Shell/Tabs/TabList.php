<?php

declare(strict_types=1);

namespace Phpromium\Shell\Tabs;

final class TabList
{
    private const MAX_CLOSED = 20;

    /** @var non-empty-list<Tab> */
    public private(set) array $tabs;
    public private(set) Tab $active;
    /** @var list<string> */
    private array $closed = [];

    public function __construct(Tab $first)
    {
        $this->tabs = [$first];
        $this->active = $first;
    }

    public function open(Tab $tab, bool $isActivated = true): Tab
    {
        array_splice($this->tabs, $isActivated ? count($this->tabs) : $this->indexOf($this->active) + 1, 0, [$tab]);
        if ($isActivated) {
            $this->active = $tab;
        }

        return $tab;
    }

    public function find(int $id): ?Tab
    {
        return array_find($this->tabs, static fn(Tab $tab) => $tab->id === $id);
    }

    public function indexOf(Tab $tab): int
    {
        return (int) array_search($tab, $this->tabs, true);
    }

    public function activate(Tab $tab): void
    {
        if (in_array($tab, $this->tabs, true)) {
            $this->active = $tab;
        }
    }

    public function step(int $direction): void
    {
        $count = count($this->tabs);
        $this->active = $this->tabs[($this->indexOf($this->active) + $direction + $count) % $count];
    }

    public function activateNumber(int $number): void
    {
        $this->active = $number === 9 ? $this->tabs[count($this->tabs) - 1] : $this->tabs[$number - 1] ?? $this->active;
    }

    /** @return bool false when the only tab was asked to close */
    public function close(Tab $tab): bool
    {
        if (count($this->tabs) === 1) {
            return false;
        }
        $index = $this->indexOf($tab);
        $this->closed = array_slice([...$this->closed, $tab->url], -self::MAX_CLOSED);
        array_splice($this->tabs, $index, 1);
        if ($tab === $this->active) {
            $this->active = $this->tabs[min($index, count($this->tabs) - 1)];
        }

        return true;
    }

    public function reopen(): ?Tab
    {
        $url = array_pop($this->closed);

        return $url === null ? null : $this->open(new Tab($url));
    }

    public function move(Tab $tab, int $position): void
    {
        $from = $this->indexOf($tab);
        $position = max(0, min(count($this->tabs) - 1, $position));
        if ($from !== $position) {
            array_splice($this->tabs, $from, 1);
            array_splice($this->tabs, $position, 0, [$tab]);
        }
    }
}
