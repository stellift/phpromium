<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsLocale;
use Phpromium\Js\Runtime\JsObject;

final class Locales
{
    public const DEFAULT = 'pt-BR';
    private const TAG = '/^([a-z]{2,3}|[a-z]{5,8})(?:-([a-z]{4}))?(?:-([a-z]{2}|\d{3}))?((?:-[a-z\d]{1,8})*)$/iD';

    public function __construct(private readonly Engine $engine) {}

    public function canonicalize(string $tag): string
    {
        if (preg_match(self::TAG, $tag, $match) !== 1) {
            $this->engine->throwError('RangeError', "Incorrect locale information provided: $tag");
        }

        return strtolower($match[1])
            . (($match[2] ?? '') === '' ? '' : '-' . ucfirst(strtolower($match[2])))
            . (($match[3] ?? '') === '' ? '' : '-' . strtoupper($match[3]))
            . strtolower($match[4] ?? '');
    }

    /** @return list<string> */
    public function list(mixed $locales): array
    {
        $requested = match (true) {
            $locales === null => [],
            is_string($locales) => [$locales],
            $locales instanceof JsLocale => [$locales->tag],
            $locales instanceof JsObject => $this->engine->iteration->toList($locales),
            default => $this->engine->throwError('TypeError', 'Incorrect locale information provided'),
        };

        return array_values(array_unique(array_map(fn(mixed $tag) => $this->canonicalize($tag instanceof JsLocale ? $tag->tag : $this->engine->conversions->toString($tag)), $requested)));
    }

    /** @return list<string> */
    public function supported(mixed $locales): array
    {
        return array_values(array_filter($this->list($locales), static fn(string $tag) => isset(LocaleData::NUMBERS[self::language($tag)])));
    }

    public function resolve(mixed $locales): string
    {
        return $this->supported($locales)[0] ?? self::DEFAULT;
    }

    public static function language(string $tag): string
    {
        return explode('-', $tag)[0];
    }
}
