<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class ShadowPainter
{
    private const BYTES_PER_PIXEL = 4;

    /** @var array<string,string> */
    private array $blended = [];
    private string $previousRow = '';

    /** @param array{int,int,int,float} $color */
    public function __construct(private readonly Canvas $canvas, private readonly array $color) {}

    public function paintOutside(RoundedRectangle $shadow, float $deviation, RoundedRectangle $box): void
    {
        $mask = new ShadowMask($shadow, $deviation);
        $area = $mask->bounds()->intersect($this->canvas->clip);
        if ($area->isEmpty()) {
            return;
        }
        $spans = [];
        for ($y = $area->top; $y < $area->bottom; $y++) {
            $tileRow = $mask->tileRow($y);
            [$holeStart, $holeEnd] = self::hole($box, $y);
            $rangeKey = "$tileRow:$holeStart:$holeEnd";
            $spans[$rangeKey] ??= $holeEnd <= $holeStart
                ? $mask->segments($tileRow, $area->left, $area->right, false)
                : [
                    ...$mask->segments($tileRow, $area->left, min($area->right, $holeStart), false),
                    ...$mask->segments($tileRow, max($area->left, $holeEnd), $area->right, false),
                ];
            $this->paintRow($y, $spans[$rangeKey], $rangeKey);
        }
    }

    public function paintInside(RoundedRectangle $opening, float $deviation, RoundedRectangle $box): void
    {
        $mask = new ShadowMask($opening, $deviation);
        $area = $this->canvas->clip->intersect(new PixelBounds((int) $box->left, (int) $box->top, (int) $box->right, (int) $box->bottom));
        if ($area->isEmpty()) {
            return;
        }
        $spans = [];
        for ($y = $area->top; $y < $area->bottom; $y++) {
            $tileRow = $mask->tileRow($y);
            $spans[$tileRow] ??= $mask->segments($tileRow, $area->left, $area->right, true);
            $this->paintRow($y, $spans[$tileRow], (string) $tileRow);
        }
    }

    /** @return array{int,int} */
    private static function hole(RoundedRectangle $box, int $y): array
    {
        if ($y < $box->top || $y >= $box->bottom) {
            return [0, 0];
        }
        $insets = [0.0, 0.0];
        $center = $y + 0.5;
        foreach ([[RoundedRectangle::TOP_LEFT, 0], [RoundedRectangle::TOP_RIGHT, 1], [RoundedRectangle::BOTTOM_LEFT, 0], [RoundedRectangle::BOTTOM_RIGHT, 1]] as [$corner, $side]) {
            [$horizontal, $vertical] = $box->radii[$corner];
            $isTop = $corner === RoundedRectangle::TOP_LEFT || $corner === RoundedRectangle::TOP_RIGHT;
            $rise = $isTop ? $box->top + $vertical - $center : $center - $box->bottom + $vertical;
            if ($rise > 0 && $vertical > 0) {
                $insets[$side] = max($insets[$side], $horizontal * (1 - sqrt(max(0.0, 1 - ($rise / $vertical) ** 2))));
            }
        }

        return [(int) ceil($box->left + $insets[0]), (int) floor($box->right - $insets[1])];
    }

    /** @param list<array{int,int,int|list<int>}> $segments */
    private function paintRow(int $y, array $segments, string $rowKey): void
    {
        if ($rowKey !== $this->previousRow) {
            $this->blended = [];
            $this->previousRow = $rowKey;
        }
        $row = $this->canvas->rows[$y];
        foreach ($segments as $index => [$start, $end, $weights]) {
            $offset = $start * self::BYTES_PER_PIXEL;
            $length = ($end - $start) * self::BYTES_PER_PIXEL;
            $background = substr($row, $offset, $length);
            $row = substr_replace($row, $this->blended["$index:$background"] ??= $this->blend($background, $weights), $offset, $length);
        }
        $this->canvas->rows[$y] = $row;
    }

    /** @param int|list<int> $weights */
    private function blend(string $background, int|array $weights): string
    {
        $alpha = $this->color[3];

        return is_int($weights)
            ? PixelBlender::tint($background, $this->color, (int) round($weights * $alpha))
            : PixelBlender::tintByWeights($background, $this->color, $weights);
    }
}
