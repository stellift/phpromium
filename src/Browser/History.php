<?php

declare(strict_types=1);

namespace Phpromium\Browser;

final class History
{
    /** @var list<HistoryEntry> */
    private array $entries = [];
    private int $position = -1;

    public function push(string $url, ?Page $page = null, mixed $state = null): void
    {
        $this->entries = [...array_slice($this->entries, 0, ++$this->position), new HistoryEntry($url, $page, $state)];
    }

    public function replace(string $url, ?Page $page = null, mixed $state = null): void
    {
        $this->position = max(0, $this->position);
        $this->entries[$this->position] = new HistoryEntry($url, $page, $state);
    }

    public function length(): int
    {
        return count($this->entries);
    }

    public function state(): mixed
    {
        return ($this->entries[$this->position] ?? null)?->state;
    }

    public function canMove(int $steps): bool
    {
        return isset($this->entries[$this->position + $steps]);
    }

    public function move(int $steps): ?HistoryEntry
    {
        if (!$this->canMove($steps)) {
            return null;
        }
        $this->position += $steps;

        return $this->entries[$this->position];
    }
}
