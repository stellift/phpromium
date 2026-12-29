<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

use Phpromium\Platform\ManagedWindow;

final class WindowHandle
{
    private const DRAG_THRESHOLD = 4;
    private const LEFT_BUTTON = 1;
    private const RIGHT_BUTTON = 3;

    public ?ManagedWindow $window = null;
    private readonly Clicks $clicks;
    /** @var ?array{int,int} */
    private ?array $pressedAt = null;

    public function __construct()
    {
        $this->clicks = new Clicks();
    }

    public function press(int $button, int $x, int $y, float $now): void
    {
        if ($button === self::RIGHT_BUTTON) {
            $this->window?->showMenu();
        } elseif ($button === self::LEFT_BUTTON && $this->clicks->add($x, $y, $now) === 2) {
            $this->pressedAt = null;
            $this->window?->toggleMaximized();
        } elseif ($button === self::LEFT_BUTTON) {
            $this->pressedAt = [$x, $y];
        }
    }

    /** @return bool whether the pointer holds the window */
    public function drag(int $x, int $y): bool
    {
        if ($this->pressedAt === null) {
            return false;
        }
        if (hypot($x - $this->pressedAt[0], $y - $this->pressedAt[1]) >= self::DRAG_THRESHOLD) {
            $this->pressedAt = null;
            $this->window?->startMove();
        }

        return true;
    }

    public function release(): void
    {
        $this->pressedAt = null;
    }
}
