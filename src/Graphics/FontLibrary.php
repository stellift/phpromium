<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class FontLibrary
{
    private const EXTENSIONS = ['ttf', 'otf', 'ttc'];

    /** @var array<string,string>|null */
    private static ?array $pathsByName = null;

    /** @var array<string,string>|null */
    private static ?array $pathsByStem = null;
    /** @var array<string,OpenTypeFile> */
    private static array $files = [];

    public static function load(string $path): OpenTypeFile
    {
        return self::$files[$path] ??= new OpenTypeFile((string) file_get_contents($path));
    }

    public static function find(string $stem): ?string
    {
        self::$pathsByStem ??= self::indexByStem();

        return self::$pathsByStem[strtolower($stem)] ?? null;
    }

    /** @return array<string,string> */
    private static function indexByStem(): array
    {
        self::$pathsByName ??= self::indexInstalledFonts();
        $paths = [];
        foreach (self::$pathsByName as $name => $path) {
            $paths[strtolower(substr($name, 0, strrpos($name, '.')))] ??= $path;
        }

        return $paths;
    }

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

    public static function findByNamePart(string $part): ?string
    {
        self::$pathsByName ??= self::indexInstalledFonts();
        $matches = array_filter(array_keys(self::$pathsByName), static fn(string $name) => str_contains($name, $part));
        usort($matches, static fn(string $first, string $second) => self::plainness($first) <=> self::plainness($second));

        return $matches === [] ? null : self::$pathsByName[$matches[0]];
    }

    /** @return array{bool,int,string} */
    private static function plainness(string $name): array
    {
        return [(bool) preg_match('/Bold|Italic|Oblique|Mono|Serif|Light|Thin|Black|Medium/i', $name), strlen($name), $name];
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
                if (in_array(strtolower($file->getExtension()), self::EXTENSIONS, true)) {
                    $paths[$file->getFilename()] ??= $file->getPathname();
                }
            }
        }

        return $paths;
    }
}
