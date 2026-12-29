<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Shell\Motion\Motion;

final class Loading
{
    public const FINISH = 'finish';
    private const NOTICEABLE_TIME = 0.15;
    private const FINISH_TIME = 0.24;

    private ?float $since = null;
    private bool $isFinishing = false;

    public function __construct(private readonly Motion $motion) {}

    public function start(): void
    {
        $this->since = $this->motion->now();
        $this->isFinishing = false;
        $this->motion->place(self::FINISH, 0);
    }

    public function finish(): void
    {
        if ($this->since === null || $this->isFinishing) {
            return;
        }
        if ($this->isNoticeable()) {
            $this->isFinishing = true;
            $this->motion->animate(self::FINISH, 1, self::FINISH_TIME);
        } else {
            $this->since = null;
        }
    }

    public function update(): void
    {
        if ($this->isFinishing && !$this->motion->isMoving(self::FINISH)) {
            $this->since = null;
        }
    }

    public function isRunning(): bool
    {
        return $this->since !== null;
    }

    /** @return bool whether a page is still on its way, long enough to show it */
    public function isPending(): bool
    {
        return $this->since !== null && !$this->isFinishing && $this->isNoticeable();
    }

    private function isNoticeable(): bool
    {
        return $this->motion->now() - (float) $this->since >= self::NOTICEABLE_TIME;
    }

    public function elapsed(): ?float
    {
        return $this->since !== null && $this->isNoticeable() ? $this->motion->now() - $this->since : null;
    }
}
