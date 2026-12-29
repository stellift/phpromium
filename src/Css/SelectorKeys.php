<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class SelectorKeys
{
    public const HOST = ':host';
    public const SLOTTED = ':slotted';
    public const PART = ':part';
    public const UNIVERSAL = '*';

    private const ATTRIBUTE = '/\[\s*(?:[\w*-]*\|)?([\w-]+)[^\]"\']*(?:"[^"]*"[^\]]*|\'[^\']*\'[^\]]*)?\]/';
    private const PARENTHESES = '/\((?:[^()]++|(?R))*+\)/';
    private const LAST_COMPOUND = '/[^\s>+~]+$/';
    private const TOKEN = '/([.#\[]|::?)?([^.#\[:]+)/';

    /** @return list<list<string>> alternative index keys for each selector of the list */
    public static function of(string $prelude): array
    {
        if (str_contains($prelude, '[')) {
            $prelude = preg_replace(self::ATTRIBUTE, '[$1', $prelude);
        }
        if (str_contains($prelude, '(')) {
            $prelude = preg_replace(self::PARENTHESES, '', $prelude);
        }

        return array_map(self::ofSelector(...), explode(',', $prelude));
    }

    /** @return list<string> */
    private static function ofSelector(string $selector): array
    {
        if (!preg_match(self::LAST_COMPOUND, rtrim($selector), $match)) {
            return [self::UNIVERSAL];
        }
        $compound = $match[0];
        if (strpbrk($compound, '.#[:*') === false) {
            return [strtolower($compound)];
        }
        preg_match_all(self::TOKEN, $compound, $tokens, PREG_SET_ORDER);

        return self::choose($tokens);
    }

    /**
     * @param list<array{string,string,string}> $tokens
     * @return list<string>
     */
    private static function choose(array $tokens): array
    {
        $names = [];
        $fallback = self::UNIVERSAL;
        foreach ($tokens as [, $marker, $name]) {
            if ($marker === '.' || $marker === '#') {
                $names[] = $marker . $name;
            } elseif ($marker === '') {
                $fallback = $name === '*' ? $fallback : strtolower($name);
            } elseif ($marker === '[' && $fallback === self::UNIVERSAL) {
                $fallback = '[' . strtolower($name);
            } elseif ($marker === '::' && $name === 'slotted') {
                return [self::SLOTTED];
            } elseif ($marker === '::' && $name === 'part') {
                return [self::PART];
            } elseif ($name === 'host' || $name === 'host-context') {
                return [self::HOST];
            } elseif ($name === 'root' && $fallback === self::UNIVERSAL) {
                $fallback = 'html';
            }
        }

        return $names === [] ? [$fallback] : $names;
    }
}
