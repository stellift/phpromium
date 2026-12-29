<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Closure;
use Generator;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsIterator;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPrimitiveWrapper;
use Phpromium\Js\Runtime\JsRegExp;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\Strings;
use Phpromium\Js\Runtime\UnicodeNormalizer;

final class StringBuiltins extends BuiltinSet
{
    private const MAX_LENGTH = 100_000_000;
    private const TRIM_START = '/^(?:[\s\x{FEFF}\x{A0}]|\x{2028}|\x{2029})+/u';
    private const TRIM_END = '/(?:[\s\x{FEFF}\x{A0}]|\x{2028}|\x{2029})+$/uD';

    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->stringPrototype;
        $string = $this->constructor($global, 'String', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): mixed {
            $value = $arguments[0] ?? null;
            $text = $value instanceof JsSymbol ? $value->describe() : ($arguments === [] ? '' : $this->string($value));
            return $newTarget === null ? $text : new JsPrimitiveWrapper($this->engine->prototypeFor($newTarget, $prototype), $text);
        });
        $this->method($string, 'fromCharCode', 1, fn(mixed $self, array $arguments) => $this->fromCharCodes($arguments));
        $this->method($string, 'fromCodePoint', 1, fn(mixed $self, array $arguments) => implode('', array_map(fn(mixed $code) => Strings::fromCodePoint($this->integer($code)), $arguments)));
        $this->method($string, 'raw', 1, function (mixed $self, array $arguments): string {
            $result = '';
            foreach ($arguments[0]->get('raw')->items as $index => $chunk) {
                $result .= ($index > 0 && array_key_exists($index, $arguments) ? $this->string($arguments[$index]) : '') . $chunk;
            }
            return $result;
        });
        $this->installCharacters($prototype);
        $this->installSearch($prototype);
        $this->installTransformations($prototype);
        $this->installPatterns($prototype);
    }

    private function text(mixed $self): string
    {
        if ($self === null || $self === JsNull::Null) {
            $this->fail('TypeError', 'String.prototype method called on null or undefined');
        }

        return $self instanceof JsPrimitiveWrapper ? (string) $self->value : $this->string($self);
    }

    private function fromCharCodes(array $codes): string
    {
        $result = '';
        $high = null;
        foreach ($codes as $code) {
            $unit = $this->integer($code) & 0xFFFF;
            if ($high !== null && ($unit & 0xFC00) === 0xDC00) {
                $result = substr($result, 0, -3) . Strings::fromCodePoint(0x10000 + (($high & 0x3FF) << 10) + ($unit & 0x3FF));
                $high = null;
                continue;
            }
            $result .= Strings::fromCodePoint($unit);
            $high = ($unit & 0xFC00) === 0xD800 ? $unit : null;
        }

        return $result;
    }

    private function installCharacters(JsObject $prototype): void
    {
        foreach (['toString', 'valueOf'] as $name) {
            $this->method($prototype, $name, 0, fn(mixed $self) => $this->text($self));
        }
        $this->method($prototype, 'charAt', 1, fn(mixed $self, array $arguments) => Strings::at($this->text($self), $this->integer($arguments[0] ?? null)) ?? '');
        $this->method($prototype, 'charCodeAt', 1, fn(mixed $self, array $arguments) => Strings::unitAt($this->text($self), $this->integer($arguments[0] ?? null)) ?? NAN);
        $this->method($prototype, 'codePointAt', 1, function (mixed $self, array $arguments): ?int {
            $index = $this->integer($arguments[0] ?? null);
            $pair = Strings::slice($this->text($self), max(0, $index), $index + 2);
            return $pair === '' || $index < 0 ? null : Strings::codePoint(Strings::characters($pair)[0]);
        });
        $this->method($prototype, 'at', 1, function (mixed $self, array $arguments): ?string {
            $text = $this->text($self);
            $index = $this->integer($arguments[0] ?? null);
            return Strings::at($text, $index < 0 ? Strings::length($text) + $index : $index);
        });
        $this->method($prototype, '[Symbol.iterator]', 0, fn(mixed $self) => $this->iterator(new \ArrayIterator(Strings::characters($this->text($self)))), JsSymbol::ITERATOR);
    }

    private function installSearch(JsObject $prototype): void
    {
        $this->method($prototype, 'indexOf', 1, fn(mixed $self, array $arguments) => Strings::indexOf($this->text($self), $this->string($arguments[0] ?? null), max(0, $this->integer($arguments[1] ?? null))));
        $this->method($prototype, 'lastIndexOf', 1, fn(mixed $self, array $arguments) => $this->lastIndexOf($this->text($self), $this->string($arguments[0] ?? null), $arguments[1] ?? null));
        $this->method($prototype, 'includes', 1, fn(mixed $self, array $arguments) => Strings::indexOf($this->text($self), $this->string($arguments[0] ?? null), max(0, $this->integer($arguments[1] ?? null))) >= 0);
        $this->method($prototype, 'startsWith', 1, function (mixed $self, array $arguments): bool {
            $text = $this->text($self);
            return str_starts_with(substr($text, Strings::toByteOffset($text, max(0, $this->integer($arguments[1] ?? null)))), $this->string($arguments[0] ?? null));
        });
        $this->method($prototype, 'endsWith', 1, function (mixed $self, array $arguments): bool {
            $text = $this->text($self);
            $end = $this->integer($arguments[1] ?? null, Strings::length($text));
            return str_ends_with(Strings::slice($text, 0, max(0, min($end, Strings::length($text)))), $this->string($arguments[0] ?? null));
        });
    }

    private function lastIndexOf(string $text, string $search, mixed $position): int
    {
        $limit = $position === null ? NAN : $this->number($position);

        return Strings::lastIndexOf(is_nan($limit) ? $text : Strings::slice($text, 0, (int) max(0, min($limit, Strings::length($text))) + Strings::length($search)), $search);
    }

    private function installTransformations(JsObject $prototype): void
    {
        $this->method($prototype, 'slice', 2, function (mixed $self, array $arguments): string {
            $text = $this->text($self);
            $length = Strings::length($text);
            return Strings::slice($text, $this->relativeIndex($arguments[0] ?? null, $length, 0), $this->relativeIndex($arguments[1] ?? null, $length, $length));
        });
        $this->method($prototype, 'substring', 2, function (mixed $self, array $arguments): string {
            $text = $this->text($self);
            $length = Strings::length($text);
            $start = max(0, min($length, $this->integer($arguments[0] ?? null)));
            $end = max(0, min($length, $this->integer($arguments[1] ?? null, $length)));
            return Strings::slice($text, min($start, $end), max($start, $end));
        });
        $this->method($prototype, 'substr', 2, function (mixed $self, array $arguments): string {
            $text = $this->text($self);
            $length = Strings::length($text);
            $start = $this->relativeIndex($arguments[0] ?? null, $length, 0);
            return Strings::slice($text, $start, min($length, $start + $this->integer($arguments[1] ?? null, $length)));
        });
        foreach (['toUpperCase' => true, 'toLocaleUpperCase' => true, 'toLowerCase' => false, 'toLocaleLowerCase' => false] as $name => $toUpper) {
            $this->method($prototype, $name, 0, fn(mixed $self) => Strings::changeCase($this->text($self), $toUpper));
        }
        $this->method($prototype, 'trim', 0, fn(mixed $self) => preg_replace([self::TRIM_START, self::TRIM_END], '', $this->text($self)));
        $this->method($prototype, 'trimStart', 0, fn(mixed $self) => preg_replace(self::TRIM_START, '', $this->text($self)));
        $this->method($prototype, 'trimEnd', 0, fn(mixed $self) => preg_replace(self::TRIM_END, '', $this->text($self)));
        $this->method($prototype, 'padStart', 2, fn(mixed $self, array $arguments) => $this->padding($self, $arguments) . $this->text($self));
        $this->method($prototype, 'padEnd', 2, fn(mixed $self, array $arguments) => $this->text($self) . $this->padding($self, $arguments));
        $this->method($prototype, 'repeat', 1, function (mixed $self, array $arguments): string {
            $text = $this->text($self);
            $count = $this->integer($arguments[0] ?? null);
            if ($count < 0 || $count * strlen($text) > self::MAX_LENGTH) {
                $this->fail('RangeError', "Invalid count value: $count");
            }
            return str_repeat($text, $count);
        });
        $this->method($prototype, 'concat', 1, fn(mixed $self, array $arguments) => $this->text($self) . implode('', array_map($this->string(...), $arguments)));
        foreach (['isWellFormed' => false, 'toWellFormed' => true] as $name => $isRepaired) {
            $this->method($prototype, $name, 0, function (mixed $self) use ($isRepaired): string|bool {
                $text = $this->text($self);
                return $isRepaired ? Strings::toWellFormed($text) : Strings::toWellFormed($text) === $text;
            });
        }
        $this->method($prototype, 'normalize', 0, fn(mixed $self, array $arguments) => match (($arguments[0] ?? null) === null ? 'NFC' : $this->string($arguments[0])) {
            'NFC', 'NFKC' => UnicodeNormalizer::compose($this->text($self)),
            'NFD', 'NFKD' => UnicodeNormalizer::decompose($this->text($self)),
            default => $this->fail('RangeError', 'The normalization form should be one of NFC, NFD, NFKC, NFKD.'),
        });
    }

    private function padding(mixed $self, array $arguments): string
    {
        $missing = $this->integer($arguments[0] ?? null) - Strings::length($this->text($self));
        $filler = ($arguments[1] ?? null) === null ? ' ' : $this->string($arguments[1]);
        if ($missing <= 0 || $filler === '') {
            return '';
        }
        if ($missing > self::MAX_LENGTH) {
            $this->fail('RangeError', 'Invalid string length');
        }

        return Strings::slice(str_repeat($filler, (int) ceil($missing / Strings::length($filler))), 0, $missing);
    }

    private function installPatterns(JsObject $prototype): void
    {
        $this->pattern($prototype, 'split', JsSymbol::SPLIT, fn(string $text, mixed $separator, mixed $limit) => $this->split($text, $separator, $limit === null ? PHP_INT_MAX : Conversions::toUint32($this->number($limit))), 2);
        $this->pattern($prototype, 'replace', JsSymbol::REPLACE, fn(string $text, mixed $search, mixed $replacement) => $this->replace($text, $search, $replacement, false), 2);
        $this->pattern($prototype, 'replaceAll', JsSymbol::REPLACE, fn(string $text, mixed $search, mixed $replacement) => $this->replace($text, $search, $replacement, true), 2);
        $this->pattern($prototype, 'match', JsSymbol::MATCH, function (string $text, mixed $pattern): mixed {
            $regexp = $this->toRegExp($pattern);
            if (!$regexp->hasFlag('g')) {
                return RegExpBuiltins::execute($this->engine, $regexp, $text) ?? JsNull::Null;
            }
            $regexp->set('lastIndex', 0);
            $matches = array_map(static fn(array $groups) => $groups[0][0], iterator_to_array(RegExpBuiltins::matches($regexp, $text), false));
            return $matches === [] ? JsNull::Null : $this->engine->newArray($matches);
        });
        $this->pattern($prototype, 'matchAll', JsSymbol::MATCH_ALL, function (string $text, mixed $pattern): JsIterator {
            if ($pattern instanceof JsRegExp && !$pattern->hasFlag('g')) {
                $this->fail('TypeError', 'String.prototype.matchAll called with a non-global RegExp argument');
            }
            return $this->iterator($this->matchAll($this->toRegExp($pattern), $text));
        });
        $this->pattern($prototype, 'search', JsSymbol::SEARCH, function (string $text, mixed $pattern): int {
            $groups = $this->toRegExp($pattern)->match($text, 0);
            return $groups === null ? -1 : Strings::toUnitOffset($text, $groups[0][1]);
        });
    }

    private function pattern(JsObject $prototype, string $name, string $symbol, Closure $body, int $arity = 1): void
    {
        $this->method($prototype, $name, $arity, function (mixed $self, array $arguments) use ($symbol, $body): mixed {
            [$pattern, $extra] = $arguments + [null, null];
            $custom = $pattern instanceof JsObject && !$pattern instanceof JsRegExp ? $pattern->get($symbol) : null;

            return $custom instanceof JsFunction ? $custom->call($pattern, [$self, ...array_slice($arguments, 1)]) : $body($this->text($self), $pattern, $extra);
        });
    }

    private function toRegExp(mixed $pattern): JsRegExp
    {
        return $pattern instanceof JsRegExp ? $pattern : $this->engine->runtime->newRegExp($pattern === null ? '(?:)' : $this->string($pattern), '');
    }

    private function matchAll(JsRegExp $regexp, string $text): Generator
    {
        foreach (RegExpBuiltins::matches($regexp, $text) as $groups) {
            yield RegExpBuiltins::toMatchArray($this->engine, $text, $groups, $regexp->hasFlag('d'));
        }
    }

    private function split(string $text, mixed $separator, int $limit): JsArray
    {
        if ($separator === null) {
            return $this->engine->newArray([$text]);
        }
        $parts = $separator instanceof JsRegExp ? $this->splitByRegExp($text, $separator) : $this->splitByString($text, $this->string($separator));

        return $this->engine->newArray($limit < count($parts) ? array_slice($parts, 0, max(0, $limit)) : $parts);
    }

    /** @return list<string> */
    private function splitByString(string $text, string $separator): array
    {
        if ($separator !== '') {
            return explode($separator, $text);
        }
        if (Strings::isAscii($text)) {
            return Strings::characters($text);
        }

        return array_map(static fn(int $index) => Strings::at($text, $index), range(0, Strings::length($text) - 1));
    }

    /** @return list<?string> */
    private function splitByRegExp(string $text, JsRegExp $separator): array
    {
        if ($text === '') {
            return $separator->match('', 0) === null ? [''] : [];
        }
        $parts = [];
        $last = 0;
        foreach (RegExpBuiltins::matches($separator, $text) as $groups) {
            [$matched, $offset] = $groups[0];
            if ($matched === '' && ($offset === $last || $offset >= strlen($text))) {
                continue;
            }
            $parts[] = substr($text, $last, $offset - $last);
            foreach (array_slice(array_filter($groups, is_int(...), ARRAY_FILTER_USE_KEY), 1) as $group) {
                $parts[] = $group[0];
            }
            $last = $offset + strlen($matched);
        }
        $parts[] = substr($text, $last);

        return $parts;
    }

    private function replace(string $text, mixed $search, mixed $replacement, bool $all): string
    {
        $replacer = $replacement instanceof JsFunction ? $replacement : $this->string($replacement);
        if ($search instanceof JsRegExp) {
            if ($all && !$search->hasFlag('g')) {
                $this->fail('TypeError', 'replaceAll must be called with a global RegExp');
            }
            $matches = $this->regExpMatches($search, $text);
        } else {
            $matches = $this->occurrences($text, $this->string($search), $all);
        }
        $result = '';
        $last = 0;
        foreach ($matches as $groups) {
            [$matched, $offset] = $groups[0];
            $result .= substr($text, $last, $offset - $last) . $this->expand($replacer, $text, $groups);
            $last = $offset + strlen($matched);
        }

        return $result . substr($text, $last);
    }

    /** @return iterable<array<int|string,array{?string,int}>> */
    private function regExpMatches(JsRegExp $search, string $text): iterable
    {
        if ($search->hasFlag('g')) {
            $search->set('lastIndex', 0);
            return RegExpBuiltins::matches($search, $text);
        }
        if (!$search->hasFlag('y')) {
            return array_filter([$search->match($text, 0)]);
        }
        $groups = $search->match($text, Strings::toByteOffset($text, $this->integer($search->get('lastIndex'))));
        $search->set('lastIndex', $groups === null ? 0 : Strings::toUnitOffset($text, $groups[0][1] + strlen($groups[0][0])));

        return array_filter([$groups]);
    }

    private function occurrences(string $text, string $search, bool $all): Generator
    {
        $offset = 0;
        while ($offset <= strlen($text) && ($found = strpos($text, $search, $offset)) !== false) {
            yield [[$search, $found]];
            if (!$all) {
                return;
            }
            $offset = $found + max(1, strlen($search));
        }
    }

    private function expand(JsFunction|string $replacer, string $text, array $groups): string
    {
        [$matched, $offset] = $groups[0];
        if ($replacer instanceof JsFunction) {
            $captures = array_column(array_filter($groups, is_int(...), ARRAY_FILTER_USE_KEY), 0);
            $named = array_filter($groups, is_string(...), ARRAY_FILTER_USE_KEY);
            $arguments = [...$captures, Strings::toUnitOffset($text, $offset), $text];
            if ($named !== []) {
                $arguments[] = $this->engine->newObject(array_map(static fn(array $group) => $group[0], $named));
            }
            return $this->string($replacer->call(null, $arguments));
        }
        if (!str_contains($replacer, '$')) {
            return $replacer;
        }

        return preg_replace_callback('/\$(?:(\$)|(&)|(`)|(\')|(\d{1,2})|<([^>]+)>)/', static fn(array $token) => match (true) {
            $token[0] === '$$' => '$',
            $token[0] === '$&' => $matched,
            $token[0] === '$`' => substr($text, 0, $offset),
            $token[0] === "$'" => substr($text, $offset + strlen($matched)),
            isset($token[6]) => $groups[$token[6]][0] ?? '',
            array_key_exists((int) $token[5], $groups) && (int) $token[5] > 0 => $groups[(int) $token[5]][0] ?? '',
            default => $token[0],
        }, $replacer);
    }
}
