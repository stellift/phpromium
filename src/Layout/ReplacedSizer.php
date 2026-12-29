<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;

final class ReplacedSizer
{
    public const ALTERNATIVE_TEXT_SIZE = 13.0;
    private const ALTERNATIVE_TEXT_PADDING = 8;
    private const ALTERNATIVE_TEXT_HEIGHT = 20;
    private const MAX_ALTERNATIVE_TEXT_WIDTH = 300;
    public const DEFAULT_WIDTH = 300.0;
    private const TICKABLE_SIZE = 13;
    private const SCROLLBAR_WIDTH = 15;
    private const DROPDOWN_ARROW_WIDTH = 20;
    private const DROPDOWN_PADDING = 2;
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
            $node->tag === 'svg' => self::svgSize($node, $containerWidth),
            default => self::controlSize($node, $containerWidth),
        };
    }

    public function hasRatio(Node $node): bool
    {
        if ($node->tag === 'svg') {
            return NaturalSize::ofSvg($node)->ratio !== null;
        }
        $source = $node->tag === 'img' ? ImageSource::of($node) : null;

        return $source !== null && NaturalSize::ofImage($node, $this->images[$source->reference] ?? null, $source->density)->ratio !== null;
    }

    /** @return array{float,float} */
    private function imageSize(Node $node, ?float $containerWidth): array
    {
        $source = ImageSource::of($node);
        $natural = NaturalSize::ofImage($node, $this->images[$source->reference] ?? null, $source->density);
        if (!isset($this->images[$source->reference]) && !$natural->width && $node->attribute('alt') && BoxMetrics::length($node, 'width', $containerWidth) === null) {
            return self::alternativeTextSize($node);
        }

        return self::fittedSize($node, $natural, $containerWidth, $natural->width ?? 0);
    }

    /** @return array{float,float} */
    private static function svgSize(Node $node, ?float $containerWidth): array
    {
        $natural = NaturalSize::ofSvg($node);

        return self::fittedSize($node, $natural, $containerWidth, $natural->width ?? $containerWidth ?? self::DEFAULT_WIDTH);
    }

    /** @return array{float,float} */
    private static function fittedSize(Node $node, NaturalSize $natural, ?float $containerWidth, float $automaticWidth): array
    {
        $horizontalEdges = BoxMetrics::horizontalEdges($node, $containerWidth ?? 0);
        $verticalEdges = BoxMetrics::verticalEdges($node, $containerWidth ?? 0);
        $specifiedWidth = self::contentLength($node, 'width', $containerWidth, $horizontalEdges);
        $specifiedHeight = self::contentLength($node, 'height', null, $verticalEdges);
        $ratio = $natural->ratio;
        $width = $specifiedWidth ?? ($specifiedHeight !== null && $ratio !== null ? $specifiedHeight * $ratio : $automaticWidth);
        $limitedWidth = self::limit($node, 'width', $width, $containerWidth, $horizontalEdges);
        $isProportional = $ratio !== null && ($specifiedWidth !== null || $limitedWidth !== $width || $natural->width === null);
        $height = $specifiedHeight ?? ($isProportional ? $limitedWidth / $ratio : $natural->height ?? 0);
        $limitedHeight = self::limit($node, 'height', $height, null, $verticalEdges);
        if ($specifiedWidth === null && $ratio !== null && $limitedHeight !== $height) {
            $limitedWidth = self::limit($node, 'width', $limitedHeight * $ratio, $containerWidth, $horizontalEdges);
        }

        return [$limitedWidth + $horizontalEdges, $limitedHeight + $verticalEdges];
    }

    private static function limit(Node $node, string $dimension, float $length, ?float $percentageBase, float $edges): float
    {
        $length = min($length, self::contentLength($node, "max-$dimension", $percentageBase, $edges) ?? INF);

        return max($length, self::contentLength($node, "min-$dimension", $percentageBase, $edges) ?? 0);
    }

    private static function contentLength(Node $node, string $property, ?float $percentageBase, float $edges): ?float
    {
        $length = BoxMetrics::borderBoxLength($node, $property, $percentageBase, $edges);

        return $length === null ? null : $length - $edges;
    }

    /** @return array{float,float} */
    private static function alternativeTextSize(Node $node): array
    {
        $width = Font::pick($node->style)->width($node->attribute('alt'), self::ALTERNATIVE_TEXT_SIZE) + self::ALTERNATIVE_TEXT_PADDING;

        return [min(self::MAX_ALTERNATIVE_TEXT_WIDTH, $width), self::ALTERNATIVE_TEXT_HEIGHT];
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
        if (FormControl::isTickable($node)) {
            return self::TICKABLE_SIZE - BoxMetrics::horizontalEdges($node);
        }
        $fontSize = $node->style['font-size'];
        $font = Font::pick($node->style);
        $character = round($font->averageWidth * $fontSize);
        if ($node->tag === 'textarea') {
            return max(1, (int) ($node->attribute('cols') ?? self::DEFAULT_COLUMNS)) * $character + self::SCROLLBAR_WIDTH;
        }
        if ($node->tag === 'select') {
            $labels = array_map(static fn(Node $option) => $font->width(trim($option->textContent()), $fontSize), FormControl::options($node));

            return max(0.0, ...$labels) + self::DROPDOWN_ARROW_WIDTH;
        }
        if (!in_array(FormControl::type($node), self::LABELED_INPUT_TYPES, true)) {
            return (max(1, (int) ($node->attribute('size') ?? self::DEFAULT_COLUMNS)) - 1) * $character + max($character, round($font->maximumWidth * $fontSize));
        }

        return $font->width(ControlText::of($node), $fontSize);
    }

    private static function naturalControlHeight(Node $node): float
    {
        if (FormControl::isTickable($node)) {
            return self::TICKABLE_SIZE - BoxMetrics::verticalEdges($node);
        }
        $rows = $node->tag === 'textarea' ? max(1, (int) ($node->attribute('rows') ?? self::DEFAULT_ROWS)) : 1;

        return ($node->tag === 'select' ? self::DROPDOWN_PADDING : 0) + TextStyle::lineHeight($node->style, Font::pick($node->style)) * $rows;
    }
}
