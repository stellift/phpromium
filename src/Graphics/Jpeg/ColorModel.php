<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

enum ColorModel
{
    case Grayscale;
    case YCbCr;
    case Rgb;
    case Cmyk;
    case Ycck;

    /** @param list<Component> $components */
    public static function detect(array $components, ?int $adobeTransform): self
    {
        $ids = array_map(static fn(Component $component) => $component->id, $components);

        return match (count($components)) {
            1 => self::Grayscale,
            3 => $adobeTransform === 0 || ($adobeTransform === null && $ids === [82, 71, 66]) ? self::Rgb : self::YCbCr,
            default => $adobeTransform === 2 ? self::Ycck : self::Cmyk,
        };
    }
}
