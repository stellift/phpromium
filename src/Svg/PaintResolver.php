<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Css\Color;
use Phpromium\Dom\Node;

final class PaintResolver
{
    private const URL = '/^url\(\s*["\']?[^)"\']*#([^)"\']+)["\']?\s*\)\s*(.*)$/i';
    private const MAX_REFERENCES = 8;
    private const MAX_FOCAL_DISTANCE = 0.999;

    public function __construct(private readonly References $references, private readonly float $viewWidth, private readonly float $viewHeight) {}

    /**
     * @param array<string,string> $style
     * @param list<list<array{float,float}>> $contours
     */
    public function resolve(string $value, array $style, Matrix $matrix, array $contours): ?Paint
    {
        $value = trim($value);
        if (preg_match(self::URL, $value, $match)) {
            $gradient = $this->references->find($match[1]);
            $paint = $gradient === null ? null : $this->gradient($gradient, $style, $matrix, $contours);

            return $paint ?? ($match[2] === '' ? null : $this->resolve($match[2], $style, $matrix, $contours));
        }
        $color = self::color($value, $style);

        return $color === null ? null : new SolidPaint($color);
    }

    /**
     * @param array<string,string> $style
     * @return ?array{int,int,int,float}
     */
    private static function color(string $value, array $style): ?array
    {
        return Color::parse(strtolower($value) === 'currentcolor' ? $style['color'] : $value);
    }

    /**
     * @param array<string,string> $style
     * @param list<list<array{float,float}>> $contours
     */
    private function gradient(Node $node, array $style, Matrix $matrix, array $contours): ?Paint
    {
        $tag = strtolower($node->tag);
        if ($tag !== 'lineargradient' && $tag !== 'radialgradient') {
            return null;
        }
        $chain = $this->templateChain($node);
        $stops = $this->stops($chain, $style);
        if (count($stops) < 2) {
            return $stops === [] ? null : new SolidPaint($stops[0][1]);
        }
        $isRelative = self::attribute($chain, 'gradientUnits') !== 'userSpaceOnUse';
        $space = $matrix->multiply($isRelative ? self::boundingSpace($matrix, $contours) : new Matrix())
            ->multiply(TransformParser::parse(self::attribute($chain, 'gradientTransform') ?? ''));
        $width = $isRelative ? 1.0 : $this->viewWidth;
        $height = $isRelative ? 1.0 : $this->viewHeight;
        $length = static fn(string $name, float $base, string $default): float => Numbers::length(self::attribute($chain, $name) ?? $default, $base);
        $spread = self::attribute($chain, 'spreadMethod') ?? 'pad';
        if ($tag === 'lineargradient') {
            $x = $length('x1', $width, '0%');
            $y = $length('y1', $height, '0%');
            $dx = $length('x2', $width, '100%') - $x;
            $dy = $length('y2', $height, '0%') - $y;
            $inverse = $space->multiply(new Matrix($dx, $dy, -$dy, $dx, $x, $y))->inverse();

            return $inverse === null ? new SolidPaint(array_last($stops)[1]) : new GradientPaint($stops, $inverse, false, 0, 0, $spread);
        }
        $centerX = $length('cx', $width, '50%');
        $centerY = $length('cy', $height, '50%');
        $radius = $length('r', hypot($width, $height) / M_SQRT2, '50%');
        $inverse = $space->multiply(new Matrix($radius, 0, 0, $radius, $centerX, $centerY))->inverse();
        if ($inverse === null) {
            return new SolidPaint(array_last($stops)[1]);
        }
        $focalX = ($length('fx', $width, (string) $centerX) - $centerX) / $radius;
        $focalY = ($length('fy', $height, (string) $centerY) - $centerY) / $radius;
        $reduction = min(1, self::MAX_FOCAL_DISTANCE / max(self::MAX_FOCAL_DISTANCE, hypot($focalX, $focalY)));

        return new GradientPaint($stops, $inverse, true, $focalX * $reduction, $focalY * $reduction, $spread);
    }

    /** @return non-empty-list<Node> */
    private function templateChain(Node $node): array
    {
        $chain = [$node];
        while (count($chain) < self::MAX_REFERENCES && ($next = $this->references->target(array_last($chain))) !== null) {
            $chain[] = $next;
        }

        return $chain;
    }

    /** @param non-empty-list<Node> $chain */
    private static function attribute(array $chain, string $name): ?string
    {
        foreach ($chain as $node) {
            $value = Attributes::get($node, $name);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param non-empty-list<Node> $chain
     * @param array<string,string> $style
     * @return list<array{float,array{int,int,int,float}}>
     */
    private function stops(array $chain, array $style): array
    {
        $stops = [];
        foreach ($chain as $gradient) {
            $offset = 0.0;
            foreach ($gradient->children as $child) {
                if (strtolower($child->tag) !== 'stop') {
                    continue;
                }
                $offset = max($offset, min(1.0, Numbers::fraction($child->attribute('offset'), 0)));
                $stopStyle = StyleResolver::resolve($child, $style);
                $color = self::color($stopStyle['stop-color'] ?? 'black', $stopStyle) ?? [0, 0, 0, 1.0];
                $color[3] *= Numbers::fraction($stopStyle['stop-opacity'] ?? null, 1);
                $stops[] = [$offset, $color];
            }
            if ($stops !== []) {
                break;
            }
        }

        return $stops;
    }

    /** @param list<list<array{float,float}>> $contours */
    private static function boundingSpace(Matrix $matrix, array $contours): Matrix
    {
        $inverse = $matrix->inverse() ?? new Matrix();
        [$left, $top, $right, $bottom] = Contours::bounds(array_map(
            static fn(array $points) => array_map(static fn(array $point) => $inverse->apply(...$point), $points),
            $contours,
        ));

        return new Matrix($right - $left, 0, 0, $bottom - $top, $left, $top);
    }
}
