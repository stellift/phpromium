<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Generator;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsRegExp;
use Phpromium\Js\Runtime\Strings;

final class RegExpBuiltins extends BuiltinSet
{
    private const FLAGS = ['global' => 'g', 'ignoreCase' => 'i', 'multiline' => 'm', 'sticky' => 'y', 'unicode' => 'u', 'dotAll' => 's'];

    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->regExpPrototype;
        $this->constructor($global, 'RegExp', 2, $prototype, function (mixed $self, array $arguments): JsRegExp {
            $source = $arguments[0] ?? '';
            $flags = $arguments[1] ?? ($source instanceof JsRegExp ? $source->switches : '');
            return $this->engine->runtime->newRegExp($source instanceof JsRegExp ? $source->original : $this->string($source), $this->string($flags));
        });
        $this->method($prototype, 'exec', 1, fn(JsRegExp $self, array $arguments) => self::execute($this->engine, $self, $this->string($arguments[0] ?? null)) ?? JsNull::Null);
        $this->method($prototype, 'test', 1, fn(JsRegExp $self, array $arguments) => self::execute($this->engine, $self, $this->string($arguments[0] ?? null)) !== null);
        $this->method($prototype, 'toString', 0, static fn(JsRegExp $self) => $self->source());
        $this->getter($prototype, 'source', static fn(JsRegExp $self) => $self->original);
        $this->getter($prototype, 'flags', static fn(JsRegExp $self) => $self->switches);
        foreach (self::FLAGS as $name => $flag) {
            $this->getter($prototype, $name, static fn(JsRegExp $self) => $self->hasFlag($flag));
        }
    }

    public static function execute(Engine $engine, JsRegExp $regexp, string $text): ?JsArray
    {
        $isStateful = $regexp->hasFlag('g') || $regexp->hasFlag('y');
        $start = $isStateful ? $engine->conversions->toInteger($regexp->get('lastIndex')) : 0;
        $groups = $start > Strings::length($text) ? null : $regexp->match($text, Strings::toByteOffset($text, $start));
        if ($isStateful) {
            $regexp->set('lastIndex', $groups === null ? 0 : Strings::toUnitOffset($text, $groups[0][1] + strlen($groups[0][0])));
        }

        return $groups === null ? null : self::toMatchArray($engine, $text, $groups);
    }

    /** @param array<int|string,array{?string,int}> $groups */
    public static function toMatchArray(Engine $engine, string $text, array $groups): JsArray
    {
        $captures = $named = [];
        foreach ($groups as $name => [$value]) {
            is_int($name) ? $captures[] = $value : $named[$name] = $value;
        }
        $match = $engine->newArray($captures);
        $match->properties = [
            'index' => Strings::toUnitOffset($text, $groups[0][1]),
            'input' => $text,
            'groups' => $named === [] ? null : $engine->newObject($named),
        ];

        return $match;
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
                $offset += max(1, strspn($text, "\x80..\xBF", $offset + 1) + 1);
            }
        }
    }
}
