<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class FontFace
{
    private const SOURCE = '/(url|local)\(\s*("[^"]*"|\'[^\']*\'|[^)]*)\s*\)(?:\s*format\(\s*["\']?([\w-]+)["\']?[^)]*\))?/i';

    /** @param list<array{url:string,format:string}> $sources */
    private function __construct(
        public string $family,
        public string $weight,
        public string $style,
        public string $stretch,
        public string $unicodeRange,
        public array $sources,
    ) {}

    public static function parse(string $body, string $baseUrl): ?self
    {
        $descriptors = [];
        foreach (Splitter::split($body, ';') as $descriptor) {
            [$name, $value] = explode(':', $descriptor, 2) + [1 => ''];
            $descriptors[strtolower(trim($name))] = trim($value);
        }
        $family = CssString::unquote($descriptors['font-family'] ?? '');
        $sources = self::parseSources($descriptors['src'] ?? '', $baseUrl);

        return $family === '' || $sources === [] ? null : new self(
            $family,
            $descriptors['font-weight'] ?? '400',
            $descriptors['font-style'] ?? 'normal',
            $descriptors['font-stretch'] ?? 'normal',
            $descriptors['unicode-range'] ?? '',
            $sources,
        );
    }

    /** @return list<array{url:string,format:string}> */
    private static function parseSources(string $source, string $baseUrl): array
    {
        preg_match_all(self::SOURCE, $source, $matches, PREG_SET_ORDER);
        $sources = [];
        foreach ($matches as $match) {
            if (strtolower($match[1]) === 'url') {
                $sources[] = ['url' => UrlReference::resolve(CssString::unquote($match[2]), $baseUrl), 'format' => strtolower($match[3] ?? '')];
            }
        }

        return $sources;
    }
}
