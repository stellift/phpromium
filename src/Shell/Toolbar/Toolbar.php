<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

use Phpromium\Shell\Motion\Motion;

final class Toolbar
{
    private const LEFT_BUTTON = 1;

    public readonly WindowHandle $handle;
    private ?ToolbarControl $hovered = null;

    public function __construct(public readonly ToolbarState $state, public readonly AddressBar $address, private readonly Motion $motion)
    {
        $this->handle = new WindowHandle();
    }

    public function press(int $button, int $x, int $y, ToolbarLayout $layout): void
    {
        $control = $layout->hit($x, $y);
        if ($control === null) {
            $this->handle->press($button, $x, $y, $this->motion->now());
        } elseif ($button !== self::LEFT_BUTTON) {
            return;
        } elseif ($control === ToolbarControl::Address) {
            $this->address->press($x, $y, $this->motion->now());
        } else {
            $this->state->pressed = $control;
            $this->motion->animate($control->motion(), 1, Motion::FAST);
        }
    }

    /** @return bool whether the toolbar holds the pointer */
    public function drag(int $x, int $y, ?ToolbarLayout $layout): bool
    {
        if ($this->state->pressed !== null) {
            $this->hover($layout?->hit($x, $y) === $this->state->pressed ? $this->state->pressed : null);
            return true;
        }

        return $this->handle->drag($x, $y) || $this->address->drag($x);
    }

    /** @return ?ToolbarControl the button that was pressed and released */
    public function release(int $x, int $y, ?ToolbarLayout $layout): ?ToolbarControl
    {
        $this->handle->release();
        $this->address->release();
        [$pressed, $this->state->pressed] = [$this->state->pressed, null];
        if ($pressed === null || $layout?->hit($x, $y) !== $pressed || !$this->state->isEnabled($pressed)) {
            return null;
        }

        return $pressed;
    }

    public function hover(?ToolbarControl $control): void
    {
        if ($control === $this->hovered) {
            return;
        }
        $this->hovered === null || $this->motion->animate($this->hovered->motion(), 0, Motion::FAST);
        $control === null || $this->motion->animate($control->motion(), 1, Motion::FAST);
        $this->hovered = $control;
    }
}
