<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class BackgroundShorthand
{
    private const DEFAULTS = ['image' => 'none', 'position' => '0% 0%', 'size' => 'auto', 'repeat' => 'repeat', 'origin' => 'padding-box', 'clip' => 'border-box'];
    private const EXTRAS = ['background' => ['attachment' => 'scroll'], 'mask' => ['origin' => 'border-box', 'mode' => 'match-source', 'composite' => 'add']];
    private const PATTERNS = [
        'image' => '/^(?:none$|(?:url|image-set|element|image|cross-fade|paint|[\w-]*gradient)\()/i',
        'repeat' => '/^(?:repeat|repeat-x|repeat-y|no-repeat|space|round)$/i',
        'attachment' => '/^(?:scroll|fixed|local)$/i',
        'mode' => '/^(?:alpha|luminance|match-source)$/i',
        'composite' => '/^(?:add|subtract|intersect|exclude)$/i',
        'position' => '/^(?:left|right|top|bottom|center|[+-]?(?:\d|\.\d).*|(?:calc|min|max|clamp)\(.*)$/is',
    ];
    private const BOX = '/^(?:(?:border|padding|content|fill|stroke|view)-box|text|no-clip)$/i';
    private const SIZE = '/^(?:auto|cover|contain|[\d.].*|(?:calc|min|max|clamp)\(.*)$/is';
    private const IMAGE_SET = '/(?<![\w-])(?:-webkit-)?image-set\(\s*(?:(url\((?:"[^"]*"|\'[^\']*\'|[^)]*)\))|("[^"]*"|\'[^\']*\'))(?:[^()]++|\([^()]*\))*\)/i';

    /** @return array<string,string> */
    public static function expand(string $property, string $value): array
    {
        $layers = [];
        $color = null;
        $sources = Splitter::split(self::selectImage($value), ',');
        foreach ($sources as $index => $source) {
            $layer = self::parseLayer($property, $source, $color);
            if ($layer === null || ($color !== null && $index < count($sources) - 1)) {
                return [];
            }
            $layers[] = $layer;
        }
        $longhands = [];
        foreach ([...self::DEFAULTS, ...self::EXTRAS[$property]] as $name => $default) {
            $longhands["$property-$name"] = implode(', ', array_map(static fn(array $layer) => $layer[$name] ?? $default, $layers));
        }

        return $property === 'background' ? $longhands + ['background-color' => $color ?? 'transparent'] : $longhands;
    }

    public static function selectImage(string $value): string
    {
        return stripos($value, 'image-set(') === false
            ? $value
            : preg_replace_callback(self::IMAGE_SET, static fn(array $match) => $match[1] !== '' ? $match[1] : "url($match[2])", $value) ?? $value;
    }

    /** @return ?array<string,string> */
    private static function parseLayer(string $property, string $source, ?string &$color): ?array
    {
        $layer = [];
        $sections = Splitter::split($source, '/');
        $tokens = Splitter::split($sections[0] ?? '', ' ');
        if (isset($sections[1])) {
            $rest = Splitter::split($sections[1], ' ');
            $size = [];
            while (count($size) < 2 && $rest !== [] && preg_match(self::SIZE, $rest[0])) {
                $size[] = array_shift($rest);
            }
            $layer['size'] = implode(' ', $size);
            array_push($tokens, ...$rest);
        }
        foreach ($tokens as $token) {
            $name = self::classify($property, $token);
            if ($name !== null) {
                $layer[$name] = isset($layer[$name]) ? "$layer[$name] $token" : $token;
            } elseif (preg_match(self::BOX, $token)) {
                $layer['origin'] ??= $token;
                $layer['clip'] = $token;
            } elseif ($property === 'background' && $color === null && Color::isValid($token)) {
                $color = $token;
            } else {
                return null;
            }
        }

        return $layer;
    }

    private static function classify(string $property, string $token): ?string
    {
        foreach (self::PATTERNS as $name => $pattern) {
            if ((isset(self::DEFAULTS[$name]) || isset(self::EXTRAS[$property][$name])) && preg_match($pattern, $token)) {
                return $name;
            }
        }

        return null;
    }
}
