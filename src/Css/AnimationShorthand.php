<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class AnimationShorthand
{
    private const DEFAULTS = [
        'duration' => '0s', 'delay' => '0s', 'timing-function' => 'ease', 'iteration-count' => '1',
        'direction' => 'normal', 'fill-mode' => 'none', 'play-state' => 'running', 'name' => 'none',
    ];
    private const PATTERNS = [
        'duration' => '/^[+-]?[\d.]+m?s$/i',
        'delay' => '/^[+-]?[\d.]+m?s$/i',
        'timing-function' => '/^(?:ease(?:-in|-out|-in-out)?|linear|step-start|step-end|(?:cubic-bezier|steps|linear)\(.*)$/i',
        'iteration-count' => '/^(?:infinite|[\d.]+)$/i',
        'direction' => '/^(?:normal|reverse|alternate|alternate-reverse)$/i',
        'fill-mode' => '/^(?:none|forwards|backwards|both)$/i',
        'play-state' => '/^(?:running|paused)$/i',
        'name' => '/^/',
    ];

    /** @return array<string,string> */
    public static function expand(string $value): array
    {
        $animations = array_map(self::parseAnimation(...), Splitter::split($value, ','));
        $longhands = [];
        foreach (self::DEFAULTS as $name => $default) {
            $longhands["animation-$name"] = implode(', ', array_map(static fn(array $animation) => $animation[$name] ?? $default, $animations));
        }

        return $longhands;
    }

    /** @return array<string,string> */
    private static function parseAnimation(string $source): array
    {
        $animation = [];
        foreach (Splitter::split($source, ' ') as $part) {
            foreach (self::PATTERNS as $name => $pattern) {
                if (!isset($animation[$name]) && preg_match($pattern, $part)) {
                    $animation[$name] = $part;
                    break;
                }
            }
        }

        return $animation;
    }
}
