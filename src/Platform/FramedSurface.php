<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class FramedSurface implements X11Surface
{
    private const COLOR_DEPTH = 24;
    private const SIZE_STEP = 256;
    private const OPAQUE = 0xff000000;

    private readonly int $picture;
    private ?X11Drawable $buffer = null;
    private int $bufferPicture = 0;
    /** @var array{int,int} */
    private array $capacity = [0, 0];
    private int $width = 0;
    private int $height = 0;
    private FrameMargins $margins;
    private FrameLook $look;
    /** @var array<string,FrameShadow> */
    private array $shadows = [];
    private bool $isFrameDue = true;

    public function __construct(private readonly X11Connection $connection, private readonly X11Render $render, private readonly X11Drawable $window)
    {
        $this->picture = $render->picture($window->id, true);
        $this->margins = new FrameMargins();
        $this->look = new FrameLook([0, 0, 0, 0.3], 0.4);
    }

    public function dress(FrameLook $look): void
    {
        if ($look->key() !== $this->look->key()) {
            $this->look = $look;
            $this->isFrameDue = true;
        }
    }

    public function invalidate(): void
    {
        $this->isFrameDue = true;
    }

    public function arrange(int $width, int $height, FrameMargins $margins): void
    {
        [$this->width, $this->height, $this->margins, $this->isFrameDue] = [$width, $height, $margins, true];
        if ($width > $this->capacity[0] || $height > $this->capacity[1]) {
            $this->allocate($width, $height);
        }
        $this->render->clip($this->picture, self::rounded($width, $height, $margins));
    }

    /** @return list<array{int,int,int,int}> the window without the squares around its corners */
    public static function rounded(int $width, int $height, FrameMargins $margins): array
    {
        $radius = $margins->isEmpty() ? 0 : FrameShadow::RADIUS;
        $middle = [$margins->left, $margins->top + $radius, $width, $height - 2 * $radius];

        return $radius === 0 ? [$middle] : [
            [$margins->left + $radius, $margins->top, $width - 2 * $radius, $radius],
            $middle,
            [$margins->left + $radius, $margins->top + $height - $radius, $width - 2 * $radius, $radius],
        ];
    }

    private function allocate(int $width, int $height): void
    {
        if ($this->buffer !== null) {
            $this->render->free($this->bufferPicture);
            $this->buffer->free();
        }
        $this->capacity = array_map(static fn(int $length) => (intdiv($length, self::SIZE_STEP) + 1) * self::SIZE_STEP, [$width, $height]);
        $pixmap = $this->connection->newId();
        $this->connection->request(X11Request::CreatePixmap, self::COLOR_DEPTH, pack('VVvv', $pixmap, $this->window->id, ...$this->capacity));
        $this->buffer = new X11Drawable($this->connection, $pixmap, self::COLOR_DEPTH);
        $this->bufferPicture = $this->render->picture($pixmap, false);
    }

    public function present(array $rows, int $left, int $top): void
    {
        $width = intdiv(strlen($rows[0] ?? ''), 4);
        if ($width === 0) {
            return;
        }
        $this->isFrameDue && $this->drawFrame();
        $this->buffer->put($rows, $left, $top);
        $this->render->copy($this->bufferPicture, $this->picture, $left, $top, $left + $this->margins->left, $top + $this->margins->top, $width, count($rows));
        if (!$this->margins->isEmpty()) {
            foreach ([[false, false], [true, false], [false, true], [true, true]] as [$isRight, $isBottom]) {
                $this->drawCorner($rows, $left, $top, $width, $isRight, $isBottom);
            }
        }
    }

    private function shadow(): FrameShadow
    {
        return $this->shadows[$this->look->key()] ??= new FrameShadow($this->look, $this->margins);
    }

    private function drawFrame(): void
    {
        $this->isFrameDue = false;
        if ($this->margins->isEmpty()) {
            return;
        }
        $shadow = $this->shadow();
        $this->window->put($shadow->above($this->width), 0, 0);
        $this->window->put($shadow->before($this->height), 0, $this->margins->top);
        $this->window->put($shadow->after($this->height), $this->margins->left + $this->width, $this->margins->top);
        $this->window->put($shadow->below($this->width), 0, $this->margins->top + $this->height);
    }

    /** @param list<string> $rows */
    private function drawCorner(array $rows, int $left, int $top, int $width, bool $isRight, bool $isBottom): void
    {
        $firstColumn = max($left, $isRight ? $this->width - FrameShadow::RADIUS : 0);
        $lastColumn = min($left + $width, $isRight ? $this->width : FrameShadow::RADIUS);
        $firstRow = max($top, $isBottom ? $this->height - FrameShadow::RADIUS : 0);
        $lastRow = min($top + count($rows), $isBottom ? $this->height : FrameShadow::RADIUS);
        if ($firstColumn >= $lastColumn || $firstRow >= $lastRow) {
            return;
        }
        $shadow = $this->shadow();
        $corner = [];
        for ($y = $firstRow; $y < $lastRow; $y++) {
            $down = $isBottom ? $this->height - 1 - $y : $y;
            $coverage = FrameShadow::cornerCoverage(FrameShadow::RADIUS)[$down];
            $pixels = [];
            foreach (unpack('V' . ($lastColumn - $firstColumn), $rows[$y - $top], ($firstColumn - $left) * 4) as $index => $pixel) {
                $x = $firstColumn + $index - 1;
                $across = $isRight ? $this->width - 1 - $x : $x;
                $pixels[] = self::mix($pixel & ~self::OPAQUE | self::OPAQUE, $shadow->behind($across, $down, $isRight, $isBottom), $coverage[$across]);
            }
            $corner[] = pack('V*', ...$pixels);
        }
        $this->window->put($corner, $this->margins->left + $firstColumn, $this->margins->top + $firstRow);
    }

    private static function mix(int $front, int $back, float $coverage): int
    {
        $mixed = 0;
        foreach ([24, 16, 8, 0] as $shift) {
            $mixed |= (int) round(($front >> $shift & 0xff) * $coverage + ($back >> $shift & 0xff) * (1 - $coverage)) << $shift;
        }

        return $mixed;
    }
}
