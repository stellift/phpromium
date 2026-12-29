<?php

declare(strict_types=1);

namespace Phpromium\Dom;

final class DocumentMode
{
    private const QUIRKY_IDS = '~^(?:-//w3o//dtd w3 html strict 3\.0//en//|-/w3c/dtd html 4\.0 transitional/en|html)$~';
    private const QUIRKY_PREFIXES = '~^(?:'
        . '\+//silmaril//dtd html pro v0r11 19970101//|-//as//dtd html 3\.0 aswedit \+ extensions//|-//advasoft ltd//dtd html 3\.0 aswedit \+ extensions//'
        . '|-//ietf//dtd html |-//ietf//dtd html//|-//metrius//dtd metrius presentational//'
        . '|-//microsoft//dtd internet explorer [23]\.0 (?:html(?: strict)?|tables)//|-//netscape comm\. corp\.//dtd (?:strict )?html//'
        . '|-//o\'reilly and associates//dtd html (?:2\.0|extended 1\.0|extended relaxed 1\.0)//'
        . '|-//sq//dtd html 2\.0 hotmetal \+ extensions//|-//softquad(?: software)?//dtd hotmetal pro [46]\.0::\d+::extensions to html 4\.0//'
        . '|-//spyglass//dtd html 2\.0 extended//|-//sun microsystems corp\.//dtd hotjava (?:strict )?html//'
        . '|-//w3c//dtd html (?:3 1995-03-24|3\.2|3\.2 draft|3\.2 final|3\.2s draft|4\.0 frameset|4\.0 transitional|experimental 1996\d+|experimental 970421)//'
        . '|-//w3c//dtd w3 html//|-//w3o//dtd w3 html 3\.0//|-//webtechs//dtd mozilla html (?:2\.0|3\.0)//'
        . ')~';
    private const LIMITED_PREFIXES = '~^-//w3c//dtd xhtml 1\.0 (?:frameset|transitional)//~';
    private const SYSTEM_DEPENDENT_PREFIXES = '~^-//w3c//dtd html 4\.01 (?:frameset|transitional)//~';
    private const QUIRKY_SYSTEM_ID = 'http://www.ibm.com/data/dtd/v11/ibmxhtml1-transitional.dtd';

    public static function isQuirky(Node $root): bool
    {
        if ($root->tag !== 'html' || $root->parent === null) {
            return false;
        }
        $doctype = self::doctype($root);
        if ($doctype === null) {
            return true;
        }
        $attributes = $doctype->attributes;
        if (count($attributes) === 1 && $attributes['name'] === 'html') {
            return false;
        }
        $publicId = strtolower($attributes['publicId'] ?? '');

        return $attributes['name'] !== 'html' || isset($attributes['isMalformed'])
            || strtolower($attributes['systemId'] ?? '') === self::QUIRKY_SYSTEM_ID
            || preg_match(self::QUIRKY_IDS, $publicId) === 1
            || preg_match(self::QUIRKY_PREFIXES, $publicId) === 1
            || (!isset($attributes['systemId']) && preg_match(self::SYSTEM_DEPENDENT_PREFIXES, $publicId) === 1);
    }

    public static function hasQuirkyLines(Node $root): bool
    {
        if (self::isQuirky($root)) {
            return true;
        }
        $doctype = $root->parent === null ? null : self::doctype($root);
        $publicId = strtolower($doctype?->attributes['publicId'] ?? '');

        return preg_match(self::LIMITED_PREFIXES, $publicId) === 1 || preg_match(self::SYSTEM_DEPENDENT_PREFIXES, $publicId) === 1;
    }

    private static function doctype(Node $root): ?Node
    {
        return array_find($root->parent->children, static fn(Node $node) => $node->tag === Node::DOCTYPE);
    }
}
