<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;

final class ReplacedSizer
{
    public const ALTERNATIVE_TEXT_SIZE = 13.0;
    public const CONTROL_LINE_HEIGHT = 1.25;
    private const ALTERNATIVE_TEXT_PADDING = 8;
    private const ALTERNATIVE_TEXT_HEIGHT = 20;
    private const MAX_ALTERNATIVE_TEXT_WIDTH = 300;
    private const TICKABLE_SIZE = 13;
    private const CHARACTER_WIDTH = 0.56;
    private const DEFAULT_COLUMNS = 20;
    private const DEFAULT_ROWS = 2;
    private const LABELED_INPUT_TYPES = ['submit', 'button', 'reset'];

    /** @param array<string,array> $images */
    public function __construct(private readonly array $images) {}

    /** @return array{float,float} */
    public function size(Node $node, ?float $containerWidth): array
    {
        return match (true) {
            $node->tag === 'img' => $this->imageSize($node, $containerWidth),
            FormControl::isTickable($node) => [self::TICKABLE_SIZE, self::TICKABLE_SIZE],
            default => self::controlSize($node, $containerWidth),
        };
    }

    /** @return array{float,float} */
    private function imageSize(Node $node, ?float $containerWidth): array
    {
        $width = BoxMetrics::length($node, 'width', $containerWidth);
        $height = BoxMetrics::length($node, 'height', null);
        [$naturalWidth, $naturalHeight] = $this->naturalSize($node, $width === null);
        if ($width === null && $height === null) {
            $width = $naturalWidth;
            $height = $naturalHeight;
        } elseif ($width === null) {
            $width = $naturalHeight ? $height * $naturalWidth / $naturalHeight : $height;
        } elseif ($height === null) {
            $height = $naturalWidth ? $width * $naturalHeight / $naturalWidth : 0;
        }
        $maximum = BoxMetrics::length($node, 'max-width', $containerWidth);
        if ($maximum !== null && $width > $maximum) {
            return [$maximum, $height * ($maximum / $width)];
        }

        return [$width, $height];
    }

    /** @return array{float,float} */
    private function naturalSize(Node $node, bool $fitsAlternativeText): array
    {
        $image = $this->images[$node->attribute('src') ?? ''] ?? null;
        $width = $image['w'] ?? (float) ($node->attribute('width') ?? 0);
        $height = $image['h'] ?? (float) ($node->attribute('height') ?? 0);
        $alternativeText = $node->attribute('alt');
        if ($image !== null || $width || !$fitsAlternativeText || !$alternativeText) {
            return [$width, $height];
        }
        $textWidth = Font::pick($node->style)->width($alternativeText, self::ALTERNATIVE_TEXT_SIZE);

        return [min(self::MAX_ALTERNATIVE_TEXT_WIDTH, $textWidth + self::ALTERNATIVE_TEXT_PADDING), self::ALTERNATIVE_TEXT_HEIGHT];
    }

    /** @return array{float,float} */
    private static function controlSize(Node $node, ?float $containerWidth): array
    {
        $width = BoxMetrics::length($node, 'width', $containerWidth);
        $height = BoxMetrics::length($node, 'height', null);
        $horizontalEdges = BoxMetrics::horizontalEdges($node);
        $verticalEdges = BoxMetrics::verticalEdges($node);
        $isBorderBox = BoxMetrics::isBorderBox($node);

        return [
            $width === null ? self::naturalControlWidth($node) + $horizontalEdges : $width + ($isBorderBox ? 0 : $horizontalEdges),
            $height === null ? self::naturalControlHeight($node) + $verticalEdges : $height + ($isBorderBox ? 0 : $verticalEdges),
        ];
    }

    private static function naturalControlWidth(Node $node): float
    {
        $fontSize = $node->style['font-size'];
        if ($node->tag === 'textarea') {
            return (int) ($node->attribute('cols') ?? self::DEFAULT_COLUMNS) * $fontSize * self::CHARACTER_WIDTH;
        }
        if ($node->tag === 'input' && !in_array(FormControl::type($node), self::LABELED_INPUT_TYPES, true)) {
            return max(1, (int) ($node->attribute('size') ?? self::DEFAULT_COLUMNS)) * $fontSize * self::CHARACTER_WIDTH;
        }

        return Font::pick($node->style)->width(ControlText::of($node), $fontSize);
    }

    private static function naturalControlHeight(Node $node): float
    {
        $rows = $node->tag === 'textarea' ? (int) ($node->attribute('rows') ?? self::DEFAULT_ROWS) : 1;

        return $node->style['font-size'] * self::CONTROL_LINE_HEIGHT * $rows;
    }
}
