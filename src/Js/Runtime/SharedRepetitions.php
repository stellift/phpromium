<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class SharedRepetitions
{
    private const REPEATED_GROUP = '~\((?!\?)|\\\\.|\[(?:\\\\.|[^\]\\\\])*\]|(?<group>\(\?:(?<body>(?:[^()\[\\\\]|\\\\.|\[(?:\\\\.|[^\]\\\\])*\]|\((?!\?:|\?[=!]|\?<[=!])(*COMMIT)(*FAIL)|\(\?(?:[:=!]|<[=!])(?&body)\))*)\))\{(?<range>\d+(?:,\d*)?)\}~s';
    private const MINIMUM_REPETITIONS = 100;

    /** @return array{string,int} the pattern and the number of groups appended to it */
    public static function apply(string $pattern): array
    {
        $definitions = [];
        $shared = self::share($pattern, $definitions);

        return $definitions === [] ? [$pattern, 0] : [$shared . '(?(DEFINE)' . implode('', $definitions) . ')', count($definitions)];
    }

    /** @param list<string> $definitions */
    private static function share(string $pattern, array &$definitions): string
    {
        return preg_replace_callback(self::REPEATED_GROUP, static function (array $match) use (&$definitions): string {
            if (!isset($match['range']) || max(array_map(intval(...), explode(',', $match['range']))) < self::MINIMUM_REPETITIONS) {
                return $match[0];
            }
            $body = self::share($match['body'], $definitions);
            $name = 'shared' . count($definitions);
            $definitions[] = "(?<$name>$body)";
            return "(?:(?&$name)){{$match['range']}}";
        }, $pattern) ?? $pattern;
    }
}
