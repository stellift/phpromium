<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\JsGenerator;
use Phpromium\Js\Runtime\JsIterator;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;

final class IteratorBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $realm = $this->engine->realm;
        $this->method($realm->iteratorPrototype, '[Symbol.iterator]', 0, static fn(mixed $self) => $self, JsSymbol::ITERATOR);
        $this->method($realm->iteratorPrototype, 'next', 0, function (JsIterator $self): JsObject {
            $exists = $self->advance();
            return $this->result($exists ? $self->current() : null, !$exists);
        });
        foreach ([JsGenerator::NEXT, JsGenerator::THROW, JsGenerator::RETURN] as $mode) {
            $this->method($realm->generatorPrototype, $mode, 1, fn(JsGenerator $self, array $arguments) => $this->result(...$self->resume($mode, $arguments[0] ?? null)));
        }
    }

    private function result(mixed $value, bool $done): JsObject
    {
        return $this->engine->newObject(['value' => $value, 'done' => $done]);
    }
}
