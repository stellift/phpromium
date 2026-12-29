<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Svg\Document;
use Phpromium\Svg\ViewBox;

final class NaturalSize
{
    private const FRAME_WIDTH = 300.0;
    private const FRAME_HEIGHT = 150.0;

    private function __construct(public readonly ?float $width, public readonly ?float $height, public readonly ?float $ratio) {}

    /** @param ?array{w:int,h:int,naturalWidth?:int,naturalHeight?:int} $image */
    public static function ofImage(Node $node, ?array $image, float $density): self
    {
        if ($image !== null) {
            $width = ($image['naturalWidth'] ?? $image['w']) / $density;
            $height = ($image['naturalHeight'] ?? $image['h']) / $density;

            return new self($width, $height, self::declaredRatio($node, false) ?? self::divide($width, $height));
        }
        $width = (float) ($node->attribute('width') ?? 0);
        $height = (float) ($node->attribute('height') ?? 0);

        return new self($width, $height, self::declaredRatio($node, false) ?? self::divide($width, $height) ?? self::declaredRatio($node, true));
    }

    public static function ofSvg(Node $svg): self
    {
        $viewBox = ViewBox::of($svg);
        [$width, $height] = Document::sizeOf($svg);
        $hasWidth = is_numeric(rtrim($svg->attribute('width') ?? '', 'px'));
        $hasHeight = is_numeric(rtrim($svg->attribute('height') ?? '', 'px'));
        $ratio = self::declaredRatio($svg, false) ?? match (true) {
            $viewBox !== null => self::divide($viewBox->width, $viewBox->height),
            $hasWidth && $hasHeight => self::divide($width, $height),
            default => null,
        };

        return new self($hasWidth || $hasHeight || $viewBox === null ? $width : null, $height, $ratio);
    }

    public static function ofFrame(Node $node): self
    {
        if ($node->tag !== 'canvas') {
            return new self(self::FRAME_WIDTH, self::FRAME_HEIGHT, self::declaredRatio($node, true));
        }
        $width = self::pixels($node, 'width') ?? self::FRAME_WIDTH;
        $height = self::pixels($node, 'height') ?? self::FRAME_HEIGHT;

        return new self($width, $height, self::declaredRatio($node, false) ?? self::divide($width, $height));
    }

    private static function pixels(Node $node, string $attribute): ?float
    {
        return preg_match('/^\s*\+?(\d+)/', $node->attribute($attribute) ?? '', $match) === 1 ? (float) $match[1] : null;
    }

    private static function declaredRatio(Node $node, bool $acceptsAuto): ?float
    {
        $value = $node->style['aspect-ratio'] ?? 'auto';
        if ((!$acceptsAuto && str_contains($value, 'auto')) || !preg_match('~([\d.]+)\s*(?:/\s*([\d.]+))?~', $value, $match)) {
            return null;
        }

        return self::divide((float) $match[1], (float) ($match[2] ?? 1));
    }

    private static function divide(float $width, float $height): ?float
    {
        return $width > 0 && $height > 0 ? $width / $height : null;
    }
}
