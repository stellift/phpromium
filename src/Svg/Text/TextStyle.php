<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Graphics\Font;

final class TextStyle
{
    /** @param array<string,string> $paint resolved properties of the fill and stroke */
    public function __construct(
        public readonly array $paint,
        public readonly Font $font,
        public readonly float $size,
        public readonly float $letterSpacing,
        public readonly float $wordSpacing,
        public readonly string $anchor,
        public readonly float $baselineOffset,
        public readonly bool $keepsSpaces,
        public readonly string $decoration,
    ) {}
}
