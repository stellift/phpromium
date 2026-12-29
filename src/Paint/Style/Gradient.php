<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;
use Phpromium\Graphics\Gradient\ConicGradientSource;
use Phpromium\Graphics\Gradient\LinearGradientSource;
use Phpromium\Graphics\Gradient\RadialGradientSource;
use Phpromium\Graphics\PixelSource;

final class Gradient
{
    private const PATTERN = '/^(?:-webkit-|-moz-)?(repeating-)?(linear|radial|conic)-gradient\((.*)\)$/is';
    private const MIN_RADIUS = 0.01;

    private function __construct(
        private readonly GradientKind $kind,
        private readonly string $geometry,
        private readonly GradientStops $stops,
    ) {}

    public static function parse(string $value, string $currentColor): ?self
    {
        if (!preg_match(self::PATTERN, trim($value), $match)) {
            return null;
        }
        $kind = GradientKind::from(strtolower($match[2]));
        $arguments = Splitter::split($match[3], ',');
        $firstWord = Splitter::split($arguments[0] ?? '', ' ')[0] ?? '';
        $hasGeometry = StyleColor::parse($firstWord, $currentColor) === null;
        $geometry = $hasGeometry ? strtolower(array_shift($arguments)) : '';
        $stops = GradientStops::parse($arguments, $match[1] !== '', $currentColor);

        return $stops === null ? null : new self($kind, $geometry, $stops);
    }

    public function createSource(int $width, int $height, float $scale, float $fontSize): PixelSource
    {
        return match ($this->kind) {
            GradientKind::Linear => $this->createLinear($width, $height, $scale, $fontSize),
            GradientKind::Radial => $this->createRadial($width, $height, $scale, $fontSize),
            GradientKind::Conic => $this->createConic($width, $height, $scale, $fontSize),
        };
    }

    private function createLinear(int $width, int $height, float $scale, float $fontSize): LinearGradientSource
    {
        $angle = $this->linearAngle($width, $height);
        $directionX = sin($angle);
        $directionY = -cos($angle);
        $length = max(1e-6, abs($width * $directionX) + abs($height * $directionY));

        return new LinearGradientSource($width, $height, $this->stops->ramp($length / $scale, $fontSize), $directionX, $directionY, $length);
    }

    private function linearAngle(int $width, int $height): float
    {
        if (!str_starts_with($this->geometry, 'to ')) {
            return Angle::parse($this->geometry) ?? M_PI;
        }
        $isLeft = str_contains($this->geometry, 'left');
        $isRight = str_contains($this->geometry, 'right');
        $isTop = str_contains($this->geometry, 'top');
        $isBottom = str_contains($this->geometry, 'bottom');
        $horizontal = ($isRight ? 1 : 0) - ($isLeft ? 1 : 0);
        $vertical = ($isTop ? 1 : 0) - ($isBottom ? 1 : 0);

        return $horizontal !== 0 && $vertical !== 0
            ? atan2($horizontal * $height, $vertical * $width)
            : atan2($horizontal, $vertical);
    }

    private function createRadial(int $width, int $height, float $scale, float $fontSize): RadialGradientSource
    {
        [$shape, $position] = $this->splitGeometry();
        [$centerX, $centerY] = $position->resolve($width / $scale, $height / $scale, $fontSize);
        $centerX *= $scale;
        $centerY *= $scale;
        [$radiusX, $radiusY] = self::radialRadii($shape, $centerX, $centerY, $width, $height, $scale, $fontSize);

        return new RadialGradientSource($width, $height, $this->stops->ramp($radiusX / $scale, $fontSize), $centerX, $centerY, $radiusX, $radiusY);
    }

    /** @return array{string,Position} */
    private function splitGeometry(): array
    {
        $parts = preg_split('/(?:^|\s+)at\s+/', $this->geometry, 2);

        return [$parts[0], Position::parse($parts[1] ?? 'center')];
    }

    /** @return array{float,float} */
    private static function radialRadii(string $shape, float $x, float $y, int $width, int $height, float $scale, float $fontSize): array
    {
        $words = array_values(array_diff(Splitter::split($shape, ' '), ['circle', 'ellipse']));
        $first = Length::resolve($words[0] ?? '', $fontSize, $width / $scale);
        if ($first !== null) {
            $second = Length::resolve($words[1] ?? '', $fontSize, $height / $scale) ?? $first;
            return [max(self::MIN_RADIUS, $first * $scale), max(self::MIN_RADIUS, $second * $scale)];
        }
        $size = $words[0] ?? 'farthest-corner';
        $pick = str_starts_with($size, 'closest') ? min(...) : max(...);
        $horizontal = max(self::MIN_RADIUS, $pick(abs($x), abs($width - $x)));
        $vertical = max(self::MIN_RADIUS, $pick(abs($y), abs($height - $y)));
        $isCorner = str_ends_with($size, 'corner');
        if (str_contains($shape, 'circle')) {
            $radius = $isCorner ? hypot($horizontal, $vertical) : $pick($horizontal, $vertical);
            return [$radius, $radius];
        }
        $stretch = $isCorner ? M_SQRT2 : 1.0;

        return [$horizontal * $stretch, $vertical * $stretch];
    }

    private function createConic(int $width, int $height, float $scale, float $fontSize): ConicGradientSource
    {
        [$start, $position] = $this->splitGeometry();
        [$centerX, $centerY] = $position->resolve($width / $scale, $height / $scale, $fontSize);
        $angle = Angle::parse(trim(preg_replace('/^from\s+/', '', $start))) ?? 0.0;

        return new ConicGradientSource($width, $height, $this->stops->ramp(1.0, $fontSize), $centerX * $scale, $centerY * $scale, $angle / (2 * M_PI));
    }
}
