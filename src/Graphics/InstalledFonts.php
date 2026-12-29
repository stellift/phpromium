<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class InstalledFonts
{
    private const ALIASES = [
        'sans-serif' => ['LiberationSans', 'Arimo', 'DejaVuSans', 'NotoSans'],
        'sans' => ['LiberationSans', 'Arimo', 'DejaVuSans', 'NotoSans'],
        'arial' => ['Arial', 'LiberationSans', 'Arimo'],
        'helvetica' => ['Helvetica', 'LiberationSans', 'Arimo'],
        'serif' => ['LiberationSerif', 'Tinos', 'DejaVuSerif', 'NotoSerif'],
        'timesnewroman' => ['TimesNewRoman', 'LiberationSerif', 'Tinos'],
        'times' => ['Times', 'LiberationSerif', 'Tinos'],
        'monospace' => ['NotoSansMono', 'DejaVuSansMono', 'LiberationMono', 'Cousine'],
        'mono' => ['LiberationMono', 'DejaVuSansMono', 'Cousine', 'NotoSansMono'],
        'couriernew' => ['CourierNew', 'LiberationMono', 'Cousine'],
        'courier' => ['Courier', 'LiberationMono', 'Cousine'],
        'system-ui' => ['NotoSans', 'Cantarell', 'DejaVuSans', 'LiberationSans'],
        'calibri' => ['Calibri', 'Carlito'],
        'cambria' => ['Cambria', 'Caladea'],
        'arialnarrow' => ['ArialNarrow', 'LiberationSansNarrow'],
    ];
    private const STANDARD = 'serif';
    private const VARIABLE_SUFFIXES = ['[wght]', '[wdth,wght]', '[opsz,wght]', '[opsz,wdth,wght]', '[wght]-vf', '-variablefont_wght', '-vf'];
    private const WEIGHT_NAMES = [
        100 => ['thin', 'extralight', 'light'],
        200 => ['extralight', 'light'],
        300 => ['light'],
        400 => [],
        500 => ['medium'],
        600 => ['semibold', 'demibold', 'bold'],
        700 => ['bold'],
        800 => ['extrabold', 'bold'],
        900 => ['black', 'extrabold', 'bold'],
    ];
    private const NORMAL_WEIGHT = 400;

    /** @var array<string,?WebFace> */
    private static array $faces = [];

    public static function find(string $family, int $weight, bool $isItalic): ?WebFace
    {
        $family = strtolower(str_replace(' ', '', trim($family, " \t\r\n\"'")));
        $weight = max(100, min(900, intdiv($weight + 50, 100) * 100));
        $key = "$family|$weight|" . (int) $isItalic;
        if (!array_key_exists($key, self::$faces)) {
            self::$faces[$key] = $family === '' ? null : self::search(self::ALIASES[$family] ?? [$family], $weight, $isItalic);
        }

        return self::$faces[$key];
    }

    public static function standard(int $weight, bool $isItalic): WebFace
    {
        return self::find(self::STANDARD, $weight, $isItalic)
            ?? new WebFace(FontLibrary::load(FontLibrary::locate('sans', $weight >= Font::BOLD_WEIGHT, $isItalic)), FaceTraits::exactly($weight, $isItalic));
    }

    /** @param list<string> $stems */
    private static function search(array $stems, int $weight, bool $isItalic): ?WebFace
    {
        foreach ($stems as $stem) {
            $face = self::searchStyle($stem, $weight, $isItalic) ?? ($isItalic ? self::searchStyle($stem, $weight, false) : null);
            if ($face !== null) {
                return $face;
            }
        }

        return null;
    }

    private static function searchStyle(string $stem, int $weight, bool $isItalic): ?WebFace
    {
        foreach (self::VARIABLE_SUFFIXES as $suffix) {
            $path = FontLibrary::find($stem . ($isItalic ? '-italic' : '') . $suffix);
            if ($path !== null) {
                return new WebFace(FontLibrary::load($path), FaceTraits::exactly($weight, $isItalic));
            }
        }
        foreach ([...self::WEIGHT_NAMES[$weight], ''] as $name) {
            $suffixes = $isItalic ? ["-{$name}italic", "-{$name}oblique"] : ($name === '' ? ['-regular', ''] : ["-$name"]);
            foreach ($suffixes as $suffix) {
                $path = FontLibrary::find($stem . $suffix);
                if ($path !== null) {
                    return new WebFace(FontLibrary::load($path), FaceTraits::exactly($name === '' ? self::NORMAL_WEIGHT : $weight, $isItalic));
                }
            }
        }

        return null;
    }
}
