<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11Frame
{
    public const MIN_WIDTH = 424;
    public const MIN_HEIGHT = 240;
    private const CARDINAL_TYPE = 6;
    private const SIZE_HINTS_TYPE = 41;
    private const NORMAL_HINTS = 40;
    private const MIN_SIZE_FLAG = 16;
    private const DECORATIONS_FLAG = 2;
    private const GRAB_REACH = 10;
    private const BITS_PER_ITEM = 32;

    public private(set) WindowState $state;
    public private(set) FrameMargins $margins;
    private readonly X11Shape $shape;

    /**
     * @param bool $isOwn whether the browser draws the frame instead of the desktop
     * @param bool $hasShadow whether the frame may have a shadow and round corners
     */
    public function __construct(
        private readonly X11Connection $connection,
        private readonly X11WindowManager $manager,
        private readonly int $window,
        private readonly bool $isOwn,
        private readonly bool $hasShadow,
    ) {
        $this->state = new WindowState();
        $this->margins = $this->wantedMargins();
        $this->shape = new X11Shape($connection, $window);
    }

    private function wantedMargins(): FrameMargins
    {
        return $this->hasShadow && $this->state->isFloating() ? FrameMargins::forShadow() : new FrameMargins();
    }

    public function announce(): void
    {
        if ($this->isOwn) {
            $hints = pack('V5', self::DECORATIONS_FLAG, 0, 0, 0, 0);
            $this->connection->changeProperty($this->window, $this->connection->atom(X11Atom::MotifHints), $this->connection->atom(X11Atom::MotifHints), self::BITS_PER_ITEM, $hints);
        }
        $this->describeMargins();
    }

    private function describeMargins(): void
    {
        $margins = $this->margins;
        $sizes = [self::MIN_SIZE_FLAG, 0, 0, 0, 0, self::MIN_WIDTH + $margins->across(), self::MIN_HEIGHT + $margins->upright(), ...array_fill(0, 11, 0)];
        $this->connection->changeProperty($this->window, self::NORMAL_HINTS, self::SIZE_HINTS_TYPE, self::BITS_PER_ITEM, pack('V*', ...$sizes));
        $this->hasShadow && $this->change(X11Atom::FrameExtents, [$margins->left, $margins->right, $margins->top, $margins->bottom]);
    }

    /** @param list<int> $numbers */
    private function change(X11Atom $property, array $numbers): void
    {
        $this->connection->changeProperty($this->window, $this->connection->atom($property), self::CARDINAL_TYPE, self::BITS_PER_ITEM, pack('V*', ...$numbers));
    }

    /** @return bool whether the desktop changed the state of the window */
    public function follow(): bool
    {
        $state = $this->manager->stateOf($this->window);
        if ($state == $this->state) {
            return false;
        }
        $this->state = $state;
        $margins = $this->wantedMargins();
        if ($margins != $this->margins) {
            $this->margins = $margins;
            $this->describeMargins();
        }

        return true;
    }

    public function arrange(int $width, int $height): void
    {
        if (!$this->hasShadow) {
            return;
        }
        $this->change(X11Atom::OpaqueRegion, array_merge(...FramedSurface::rounded($width, $height, $this->margins)));
        $reach = $this->margins->isEmpty() ? 0 : self::GRAB_REACH;
        $this->shape->acceptInput($this->margins->left - $reach, $this->margins->top - $reach, $width + 2 * $reach, $height + 2 * $reach);
    }

    public function edgeAt(int $x, int $y, int $width, int $height): ?ResizeEdge
    {
        return $this->isOwn ? $this->state->edgeAt($x, $y, $width, $height) : null;
    }
}
