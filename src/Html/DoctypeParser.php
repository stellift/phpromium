<?php

declare(strict_types=1);

namespace Phpromium\Html;

final class DoctypeParser
{
    private const IDS = '/^\s*(?:public\s*("[^"]*"|\'[^\']*\')\s*("[^"]*"|\'[^\']*\')?|system\s*("[^"]*"|\'[^\']*\'))/i';

    /** @return array<string,string> */
    public static function parse(string $name, string $rest): array
    {
        $attributes = ['name' => strtolower($name)];
        if (trim($rest) === '') {
            return $attributes;
        }
        if (!preg_match(self::IDS, $rest, $match, PREG_UNMATCHED_AS_NULL)) {
            return $attributes + ['isMalformed' => ''];
        }
        $systemId = $match[2] ?? $match[3];

        return $attributes
            + ($match[1] === null ? [] : ['publicId' => substr($match[1], 1, -1)])
            + ($systemId === null ? [] : ['systemId' => substr($systemId, 1, -1)]);
    }
}
