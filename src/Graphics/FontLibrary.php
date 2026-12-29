<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class FontLibrary
{
    /** @var array<string,string>|null */
    private static ?array $pathsByName = null;

    public static function locate(string $family, bool $isBold, bool $isItalic): string
    {
        self::$pathsByName ??= self::indexInstalledFonts();
        foreach (self::candidates($family, $isBold, $isItalic) as $name) {
            if (isset(self::$pathsByName[$name])) {
                return self::$pathsByName[$name];
            }
        }
        throw new RuntimeException('No compatible font found. Install liberation-fonts or dejavu-sans-fonts.');
    }

    /** @return list<string> */
    private static function candidates(string $family, bool $isBold, bool $isItalic): array
    {
        $weight = $isBold ? 'Bold' : '';
        $liberationStyle = $weight . ($isItalic ? 'Italic' : '') ?: 'Regular';
        $dejaVuStyle = $weight . ($isItalic ? 'Oblique' : '');

        return [
            'Liberation' . ucfirst($family) . "-$liberationStyle.ttf",
            'DejaVuSans' . ($family === 'mono' ? 'Mono' : '') . ($dejaVuStyle === '' ? '' : "-$dejaVuStyle") . '.ttf',
            "LiberationSans-$liberationStyle.ttf",
            'LiberationSans-Regular.ttf',
            'DejaVuSans.ttf',
        ];
    }

    /** @return list<string> */
    private static function directories(): array
    {
        $home = getenv('HOME');

        return ['/usr/share/fonts', '/usr/local/share/fonts', "$home/.local/share/fonts", "$home/.fonts"];
    }

    /** @return array<string,string> */
    private static function indexInstalledFonts(): array
    {
        $paths = [];
        foreach (array_filter(self::directories(), is_dir(...)) as $directory) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
                RecursiveIteratorIterator::CATCH_GET_CHILD,
            );
            foreach ($files as $file) {
                if (strtolower($file->getExtension()) === 'ttf') {
                    $paths[$file->getFilename()] ??= $file->getPathname();
                }
            }
        }

        return $paths;
    }
}
