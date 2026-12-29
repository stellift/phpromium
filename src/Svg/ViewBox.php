<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Dom\Node;

final class ViewBox
{
    private const ALIGNMENTS = ['min' => 0.0, 'mid' => 0.5, 'max' => 1.0];

    private function __construct(
        public readonly float $x,
        public readonly float $y,
        public readonly float $width,
        public readonly float $height,
    ) {}

    public static function of(Node $node): ?self
    {
        $values = Numbers::parseList(Attributes::get($node, 'viewBox') ?? '');

        return count($values) === 4 && $values[2] > 0 && $values[3] > 0 ? new self(...$values) : null;
    }

    public function fit(float $width, float $height, string $aspectRatio): Matrix
    {
        $scaleX = $width / $this->width;
        $scaleY = $height / $this->height;
        $horizontal = $vertical = 0.5;
        if (!str_contains($aspectRatio, 'none')) {
            $scaleX = $scaleY = str_contains($aspectRatio, 'slice') ? max($scaleX, $scaleY) : min($scaleX, $scaleY);
            if (preg_match('/x(min|mid|max)y(min|mid|max)/i', $aspectRatio, $match)) {
                $horizontal = self::ALIGNMENTS[strtolower($match[1])];
                $vertical = self::ALIGNMENTS[strtolower($match[2])];
            }
        }

        return new Matrix(
            $scaleX,
            0,
            0,
            $scaleY,
            ($width - $this->width * $scaleX) * $horizontal - $this->x * $scaleX,
            ($height - $this->height * $scaleY) * $vertical - $this->y * $scaleY,
        );
    }
}
