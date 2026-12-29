<?php

declare(strict_types=1);

namespace Phpromium\Layout\Columns;

use Phpromium\Layout\Box;

final class ColumnGrid
{
    private const CONTAINERS = ['block' => true, 'inline-block' => true, 'list-item' => true, 'flow-root' => true, 'table-cell' => true, 'table-caption' => true];

    public function __construct(public readonly int $count, public readonly float $width, public readonly float $gap) {}

    public static function isRequestedBy(Box $box): bool
    {
        return ((isset($box->style['column-count']) && $box->style['column-count'] !== 'auto') || (isset($box->style['column-width']) && $box->style['column-width'] !== 'auto'))
            && isset(self::CONTAINERS[$box->display]) && !$box->isAnonymous && !$box->isReplaced;
    }

    public static function fit(Box $box, float $available): self
    {
        $gap = self::gap($box, $available);
        $width = self::specifiedWidth($box);
        $count = self::specifiedCount($box);
        if ($width !== null) {
            $fitting = max(1, (int) floor(($available + $gap) / (max(1.0, $width) + $gap)));
            $count = min($count ?? $fitting, $fitting);
        }

        return new self($count, max(0.0, ($available - $gap * ($count - 1)) / $count), $gap);
    }

    /**
     * @param array{float,float} $content
     * @return array{float,float}
     */
    public static function intrinsicWidths(Box $box, array $content): array
    {
        $gap = self::gap($box, 0.0);
        $width = self::specifiedWidth($box);
        $count = self::specifiedCount($box);
        $gaps = $gap * (($count ?? 1) - 1);
        $minimum = $width === null ? $content[0] * $count + $gaps : min($content[0], $width);

        return [$minimum, max($minimum, max($width ?? 0.0, $content[1]) * ($count ?? 1) + $gaps)];
    }

    public function offset(int $column): float
    {
        return $column * ($this->width + $this->gap);
    }

    private static function gap(Box $box, float $available): float
    {
        $gap = $box->style['column-gap'] ?? 'normal';

        return $gap === 'normal' ? $box->fontSize : max(0.0, $box->length('column-gap', $available) ?? 0.0);
    }

    private static function specifiedWidth(Box $box): ?float
    {
        return $box->length('column-width', null);
    }

    private static function specifiedCount(Box $box): ?int
    {
        $count = $box->style['column-count'] ?? 'auto';

        return $count === 'auto' ? null : (int) $count;
    }
}
