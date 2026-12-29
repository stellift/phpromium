<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;
use Phpromium\Dom\Node;

final class ObjectFit
{
    private const KEYWORD_POSITIONS = ['left' => '0%', 'top' => '0%', 'center' => '50%', 'right' => '100%', 'bottom' => '100%'];

    /** @return array{float,float,float,float} */
    public static function place(Node $node, float $x, float $y, float $width, float $height, float $naturalWidth, float $naturalHeight): array
    {
        $fit = $node->style['object-fit'] ?? 'fill';
        if ($fit === 'fill' || $naturalWidth <= 0 || $naturalHeight <= 0) {
            return [$x, $y, $width, $height];
        }
        $contain = min($width / $naturalWidth, $height / $naturalHeight);
        $scale = match ($fit) {
            'contain' => $contain,
            'cover' => max($width / $naturalWidth, $height / $naturalHeight),
            'scale-down' => min(1, $contain),
            'none' => 1,
            default => null,
        };
        if ($scale === null) {
            return [$x, $y, $width, $height];
        }
        $fittedWidth = $naturalWidth * $scale;
        $fittedHeight = $naturalHeight * $scale;
        [$horizontal, $vertical] = self::position($node->style['object-position'] ?? '50% 50%');
        $fontSize = $node->style['font-size'];

        return [
            $x + (Length::resolve($horizontal, $fontSize, $width - $fittedWidth) ?? 0),
            $y + (Length::resolve($vertical, $fontSize, $height - $fittedHeight) ?? 0),
            $fittedWidth,
            $fittedHeight,
        ];
    }

    /** @return array{string,string} */
    private static function position(string $value): array
    {
        $parts = Splitter::split(strtolower($value), ' ');
        $first = $parts[0] ?? 'center';
        $second = $parts[1] ?? 'center';
        if ($first === 'top' || $first === 'bottom' || $second === 'left' || $second === 'right') {
            [$first, $second] = [$second, $first];
        }

        return [self::KEYWORD_POSITIONS[$first] ?? $first, self::KEYWORD_POSITIONS[$second] ?? $second];
    }
}
