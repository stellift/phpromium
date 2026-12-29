<?php

declare(strict_types=1);

namespace Phpromium\Browser;

final class History
{
    /** @var list<string> */
    private array $urls = [];
    private int $position = -1;

    public function push(string $url): void
    {
        $this->urls = [...array_slice($this->urls, 0, ++$this->position), $url];
    }

    public function replace(string $url): void
    {
        $this->urls[max(0, $this->position)] = $url;
    }

    public function canMove(int $steps): bool
    {
        return isset($this->urls[$this->position + $steps]);
    }

    public function move(int $steps): ?string
    {
        if (!$this->canMove($steps)) {
            return null;
        }
        $this->position += $steps;

        return $this->urls[$this->position];
    }
}
