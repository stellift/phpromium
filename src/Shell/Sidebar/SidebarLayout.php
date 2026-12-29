<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Tabs\Tab;

final class SidebarLayout
{
    public const ROW = 38;
    public const ROW_HEIGHT = 36;
    public const LIST_TOP = 136;
    private const PADDING = 8;
    private const DECORATED_FROM = 0.4;
    private const BUTTON = 30;
    private const ADDRESS_TOP = 46;
    private const NEW_TAB_TOP = 90;
    private const EDGE_REACH = 4;
    private const RAIL_LIMIT = 132;
    private const CLOSE_SIZE = 22;

    public readonly bool $isRail;
    private readonly int $right;

    public function __construct(public readonly int $width, public readonly int $height)
    {
        $this->isRail = $width < self::RAIL_LIMIT;
        $this->right = $width - self::PADDING;
    }

    public function bounds(Control $control): ?PixelBounds
    {
        $bottom = $this->height - self::PADDING - self::BUTTON;

        return match ($control) {
            Control::Toggle => $this->button($this->isRail ? $this->railLeft() : self::PADDING, self::PADDING),
            Control::Back => $this->isRail ? $this->button($this->railLeft(), $bottom - 3 * self::BUTTON) : $this->button($this->right - 3 * self::BUTTON, self::PADDING),
            Control::Forward => $this->isRail ? $this->button($this->railLeft(), $bottom - 2 * self::BUTTON) : $this->button($this->right - 2 * self::BUTTON, self::PADDING),
            Control::Reload => $this->isRail ? $this->button($this->railLeft(), $bottom - self::BUTTON) : $this->button($this->right - self::BUTTON, self::PADDING),
            Control::Appearance => $this->button($this->isRail ? $this->railLeft() : self::PADDING, $bottom),
            Control::Address => $this->row(self::ADDRESS_TOP),
            Control::NewTab => $this->row(self::NEW_TAB_TOP),
            Control::Edge => new PixelBounds($this->width - self::EDGE_REACH, 0, $this->width, $this->height),
            Control::Tab, Control::CloseTab => null,
        };
    }

    private function railLeft(): int
    {
        return intdiv($this->width - self::BUTTON, 2);
    }

    private function button(int $left, int $top): PixelBounds
    {
        return new PixelBounds($left, $top, $left + self::BUTTON, $top + self::BUTTON);
    }

    private function row(int $top): PixelBounds
    {
        return new PixelBounds(self::PADDING, $top, $this->right, $top + self::ROW_HEIGHT);
    }

    public function list(): PixelBounds
    {
        $reserved = $this->isRail ? 4 * self::BUTTON : self::BUTTON;

        return new PixelBounds(self::PADDING, self::LIST_TOP, $this->right, max(self::LIST_TOP + self::ROW, $this->height - $reserved - 2 * self::PADDING));
    }

    public function status(): PixelBounds
    {
        $bottom = $this->height - self::PADDING;

        return new PixelBounds(self::PADDING + self::BUTTON, $bottom - self::BUTTON, $this->right, $bottom);
    }

    public function tab(float $position): PixelBounds
    {
        return $this->row(self::LIST_TOP + (int) round($position));
    }

    public function closeButton(PixelBounds $tab): PixelBounds
    {
        $top = $tab->top + intdiv(self::ROW_HEIGHT - self::CLOSE_SIZE, 2);

        return new PixelBounds($tab->right - self::CLOSE_SIZE - 7, $top, $tab->right - 7, $top + self::CLOSE_SIZE);
    }

    /** @return int the height below which the ground may be decorated, zero when the rows end above it anyway */
    public function quietHeight(int $tabCount): int
    {
        $bottom = min($this->height, self::LIST_TOP + ($tabCount + 1) * self::ROW);

        return $bottom > $this->height * self::DECORATED_FROM ? $bottom : 0;
    }

    /** @param list<Tab> $tabs */
    public function hit(int $x, int $y, array $tabs, float $scroll): ?Hit
    {
        $contains = static fn(?PixelBounds $area) => $area !== null && $area->overlaps($x, $y, $x + 1, $y + 1);
        if ($contains($this->bounds(Control::Edge))) {
            return new Hit(Control::Edge);
        }
        foreach ([...Control::buttons(), Control::Address, Control::NewTab] as $control) {
            if ($contains($this->bounds($control))) {
                return new Hit($control);
            }
        }
        $index = (int) floor(($y - self::LIST_TOP + $scroll) / self::ROW);
        if (!$contains($this->list()) || !isset($tabs[$index])) {
            return null;
        }
        $isClosing = !$this->isRail && $contains($this->closeButton($this->tab($index * self::ROW - $scroll)));

        return new Hit($isClosing ? Control::CloseTab : Control::Tab, $tabs[$index]->id);
    }

    public function maximumScroll(int $tabCount): float
    {
        $list = $this->list();

        return max(0.0, $tabCount * self::ROW - ($list->bottom - $list->top));
    }
}
