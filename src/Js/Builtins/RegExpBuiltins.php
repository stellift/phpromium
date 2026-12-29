<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Generator;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsRegExp;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\Strings;

final class RegExpBuiltins extends BuiltinSet
{
    private const FLAGS = [
        'hasIndices' => 'd', 'global' => 'g', 'ignoreCase' => 'i', 'multiline' => 'm', 'dotAll' => 's', 'unicode' => 'u', 'unicodeSets' => 'v', 'sticky' => 'y',
    ];
    private const STRING_METHODS = [
        'match' => JsSymbol::MATCH, 'matchAll' => JsSymbol::MATCH_ALL, 'replace' => JsSymbol::REPLACE, 'search' => JsSymbol::SEARCH, 'split' => JsSymbol::SPLIT,
    ];

    public function install(JsObject $global): void
    {
        $engine = $this->engine;
        $prototype = $engine->realm->regExpPrototype;
        $regexp = $this->constructor($global, 'RegExp', 2, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($engine, $prototype): JsRegExp {
            [$source, $flags] = $arguments + [null, null];
            if ($newTarget === null && $source instanceof JsRegExp && $flags === null) {
                return $source;
            }
            $created = $engine->runtime->newRegExp(...$this->sourceAndFlags($source, $flags));
            $created->prototype = $engine->prototypeFor($newTarget, $prototype);
            return $created;
        });
        $this->species($regexp);
        $this->installLastMatch($regexp);
        $this->method($prototype, 'compile', 2, function (JsRegExp $self, array $arguments) use ($engine): JsRegExp {
            $other = $engine->runtime->newRegExp(...$this->sourceAndFlags($arguments[0] ?? null, $arguments[1] ?? null));
            $self->compile($other->original, $other->switches);
            $self->set('lastIndex', 0);
            return $self;
        });
        $this->method($prototype, 'exec', 1, fn(JsRegExp $self, array $arguments) => self::execute($engine, $self, $this->string($arguments[0] ?? null)) ?? JsNull::Null);
        $this->method($prototype, 'test', 1, fn(JsObject $self, array $arguments) => $self instanceof JsRegExp && $self->get('exec') === $prototype->properties['exec']
            ? self::advance($engine, $self, $this->string($arguments[0] ?? null)) !== null
            : $engine->call($self->get('exec'), $self, [$this->string($arguments[0] ?? null)], 'exec') !== JsNull::Null);
        $this->method($prototype, 'toString', 0, static fn(JsRegExp $self) => $self->source());
        $this->getter($prototype, 'source', static fn(JsObject $self) => $self instanceof JsRegExp ? substr($self->source(), 1, -1 - strlen($self->switches)) : '(?:)');
        $this->getter($prototype, 'flags', static fn(JsObject $self) => $self instanceof JsRegExp ? $self->switches : '');
        foreach (self::FLAGS as $name => $flag) {
            $this->getter($prototype, $name, static fn(JsObject $self) => $self instanceof JsRegExp ? $self->hasFlag($flag) : null);
        }
        foreach (self::STRING_METHODS as $name => $key) {
            $this->method($prototype, "[Symbol.$name]", $name === 'replace' || $name === 'split' ? 2 : 1, static fn(JsRegExp $self, array $arguments) => $engine->realm->stringPrototype->get($name)->call(
                $arguments[0] ?? null,
                [$self, ...array_slice($arguments, 1)],
            ), $key);
        }
    }

    /** @return array{string,string} */
    private function sourceAndFlags(mixed $source, mixed $flags): array
    {
        $isRegExp = $source instanceof JsRegExp;

        return [
            $isRegExp ? $source->original : ($source === null ? '' : $this->string($source)),
            $flags === null ? ($isRegExp ? $source->switches : '') : $this->string($flags),
        ];
    }

    private function installLastMatch(JsObject $regexp): void
    {
        for ($index = 1; $index <= 9; $index++) {
            $this->getter($regexp, "$$index", static fn() => JsRegExp::$lastGroups[$index][0] ?? '');
        }
        $this->getter($regexp, 'lastMatch', static fn() => JsRegExp::$lastGroups[0][0] ?? '');
    }

    /** @return ?array<int|string,array{?string,int}> */
    private static function advance(Engine $engine, JsRegExp $regexp, string $text): ?array
    {
        $isStateful = $regexp->hasFlag('g') || $regexp->hasFlag('y');
        $start = $isStateful ? $engine->conversions->toInteger($regexp->get('lastIndex')) : 0;
        $groups = $start > Strings::length($text) ? null : $regexp->match($text, Strings::toByteOffset($text, $start));
        if ($isStateful) {
            $regexp->set('lastIndex', $groups === null ? 0 : Strings::toUnitOffset($text, $groups[0][1] + strlen($groups[0][0])));
        }

        return $groups;
    }

    public static function execute(Engine $engine, JsRegExp $regexp, string $text): ?JsArray
    {
        $groups = self::advance($engine, $regexp, $text);

        return $groups === null ? null : self::toMatchArray($engine, $text, $groups, $regexp->hasFlag('d'));
    }

    /** @param array<int|string,array{?string,int}> $groups */
    public static function toMatchArray(Engine $engine, string $text, array $groups, bool $hasIndices = false): JsArray
    {
        $match = self::capturesArray($engine, array_map(static fn(array $group) => $group[0], $groups));
        $match->properties = ['index' => Strings::toUnitOffset($text, $groups[0][1]), 'input' => $text] + $match->properties;
        if ($hasIndices) {
            $match->properties['indices'] = self::capturesArray($engine, array_map(static fn(array $group) => $group[0] === null ? null : $engine->newArray([
                Strings::toUnitOffset($text, $group[1]),
                Strings::toUnitOffset($text, $group[1] + strlen($group[0])),
            ]), $groups));
        }

        return $match;
    }

    /** @param array<int|string,mixed> $captures */
    private static function capturesArray(Engine $engine, array $captures): JsArray
    {
        $named = array_filter($captures, is_string(...), ARRAY_FILTER_USE_KEY);
        $array = $engine->newArray(array_values(array_diff_key($captures, $named)));
        $groups = null;
        if ($named !== []) {
            $groups = new JsObject(null);
            $groups->properties = $named;
        }
        $array->properties = ['groups' => $groups];

        return $array;
    }

    /** @return Generator<int,array<int|string,array{?string,int}>> */
    public static function matches(JsRegExp $regexp, string $text): Generator
    {
        $offset = 0;
        while (($groups = $regexp->match($text, $offset)) !== null) {
            yield $groups;
            [$matched, $start] = $groups[0];
            $offset = $start + strlen($matched);
            if ($matched === '') {
                $offset++;
                while ($offset < strlen($text) && (ord($text[$offset]) & 0xC0) === 0x80) {
                    $offset++;
                }
            }
        }
    }
}
