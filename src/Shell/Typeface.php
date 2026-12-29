<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\FaceTraits;
use Phpromium\Graphics\Font;
use Phpromium\Graphics\FontLibrary;
use Phpromium\Graphics\WebFace;
use Phpromium\Graphics\WebFontRegistry;

final class Typeface
{
    public const REGULAR = 400;
    public const MEDIUM = 500;
    public const STRONG = 600;
    public const TEXT_FAMILY = 'shell text';
    public const ACCENT_FAMILY = 'shell accent';
    private const TEXT_WEIGHTS = '400 700';

    /** @var array<string,string> */
    private static array $paths = [
        self::TEXT_FAMILY => __DIR__ . '/Fonts/Figtree.ttf',
        self::ACCENT_FAMILY => __DIR__ . '/Fonts/DepartureMono.otf',
    ];
    /** @var array<string,Font> */
    private static array $fonts = [];

    public static function text(int $weight = self::REGULAR): Font
    {
        return self::font(self::TEXT_FAMILY, $weight);
    }

    public static function accent(): Font
    {
        return self::font(self::ACCENT_FAMILY, self::REGULAR);
    }

    private static function font(string $family, int $weight): Font
    {
        return self::$fonts["$family:$weight"] ??= Font::fromFile(FontLibrary::load(self::$paths[$family]), $weight);
    }

    public static function lendToPage(): void
    {
        foreach ([self::TEXT_FAMILY => self::TEXT_WEIGHTS, self::ACCENT_FAMILY => 'normal'] as $family => $weights) {
            WebFontRegistry::add($family, new WebFace(FontLibrary::load(self::$paths[$family]), FaceTraits::fromDescriptors($weights, 'normal')));
        }
    }
}
