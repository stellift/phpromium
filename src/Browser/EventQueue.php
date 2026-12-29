<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Closure;
use Phpromium\Platform\Display;

final class EventQueue
{
    /** @var list<list<string|int|bool>> */
    private array $deferred = [];

    public function __construct(private readonly Display $window) {}

    /** @return list<string|int|bool>|null */
    public function next(float $wait): ?array
    {
        return array_shift($this->deferred) ?? $this->window->nextEvent($wait);
    }

    /** @param Closure(list<string|int|bool>): bool $handle tells whether the event was consumed */
    public function handleArrived(Closure $handle, float $wait = 0): void
    {
        for ($event = $this->window->nextEvent($wait); $event !== null; $event = $this->window->nextEvent(0)) {
            if (!$handle($event)) {
                $this->deferred[] = $event;
            }
        }
    }
}
