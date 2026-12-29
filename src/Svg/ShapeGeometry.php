<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Dom\Node;

final class ShapeGeometry
{
    public const TAGS = ['path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon'];

    /** @return list<Subpath> */
    public static function build(Node $node, Matrix $matrix, float $viewWidth, float $viewHeight): array
    {
        $builder = new PathBuilder($matrix);
        $diagonal = hypot($viewWidth, $viewHeight) / M_SQRT2;
        $x = static fn(string $name): float => Numbers::length(self::geometry($node, $name), $viewWidth);
        $y = static fn(string $name): float => Numbers::length(self::geometry($node, $name), $viewHeight);
        match (strtolower($node->tag)) {
            'path' => PathParser::build($node->attribute('d') ?? '', $builder),
            'rect' => self::addRectangle($builder, $node, $x('x'), $y('y'), $x('width'), $y('height'), $viewWidth, $viewHeight),
            'circle' => self::addEllipse($builder, $x('cx'), $y('cy'), $radius = Numbers::length(self::geometry($node, 'r'), $diagonal), $radius),
            'ellipse' => self::addEllipse($builder, $x('cx'), $y('cy'), $x('rx'), $y('ry')),
            'line' => self::addPolyline($builder, [$x('x1'), $y('y1'), $x('x2'), $y('y2')], false),
            'polyline' => self::addPolyline($builder, Numbers::parseList($node->attribute('points') ?? ''), false),
            'polygon' => self::addPolyline($builder, Numbers::parseList($node->attribute('points') ?? ''), true),
            default => null,
        };

        return $builder->finish();
    }

    private static function geometry(Node $node, string $name): ?string
    {
        $style = $node->style[$name] ?? null;

        return is_string($style) && $style !== 'auto' ? $style : $node->attribute($name);
    }

    private static function addRectangle(PathBuilder $builder, Node $node, float $x, float $y, float $width, float $height, float $viewWidth, float $viewHeight): void
    {
        if ($width <= 0 || $height <= 0) {
            return;
        }
        $horizontal = self::geometry($node, 'rx');
        $vertical = self::geometry($node, 'ry');
        $radiusX = Numbers::length($horizontal ?? $vertical, $viewWidth);
        $radiusY = Numbers::length($vertical ?? $horizontal, $viewHeight);
        $builder->addRoundedRectangle($x, $y, $width, $height, max(0, min($width / 2, $radiusX)), max(0, min($height / 2, $radiusY)));
    }

    private static function addEllipse(PathBuilder $builder, float $centerX, float $centerY, float $radiusX, float $radiusY): void
    {
        if ($radiusX > 0 && $radiusY > 0) {
            $builder->addEllipse($centerX, $centerY, $radiusX, $radiusY);
        }
    }

    /** @param list<float> $coordinates */
    private static function addPolyline(PathBuilder $builder, array $coordinates, bool $isClosed): void
    {
        foreach (array_chunk($coordinates, 2) as $index => $point) {
            if (count($point) === 2) {
                $index === 0 ? $builder->moveTo(...$point) : $builder->lineTo(...$point);
            }
        }
        if ($isClosed) {
            $builder->close();
        }
    }
}
