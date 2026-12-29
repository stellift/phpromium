<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;

final class SymbolBuiltins extends BuiltinSet
{
    private const WELL_KNOWN = [
        'iterator' => JsSymbol::ITERATOR, 'asyncIterator' => JsSymbol::ASYNC_ITERATOR, 'hasInstance' => JsSymbol::HAS_INSTANCE,
        'toPrimitive' => JsSymbol::TO_PRIMITIVE, 'toStringTag' => JsSymbol::TO_STRING_TAG,
    ];

    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->symbolPrototype;
        $symbol = $this->constructor($global, 'Symbol', 0, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget): JsSymbol {
            if ($newTarget !== null) {
                $this->fail('TypeError', 'Symbol is not a constructor');
            }
            return JsSymbol::create(($arguments[0] ?? null) === null ? null : $this->string($arguments[0]));
        });
        $this->method($symbol, 'for', 1, fn(mixed $self, array $arguments) => JsSymbol::registered($this->string($arguments[0] ?? null)));
        $this->constants($symbol, array_map(JsSymbol::wellKnown(...), self::WELL_KNOWN));
        $this->method($prototype, 'toString', 0, static fn(JsSymbol $self) => $self->describe());
        $this->method($prototype, 'valueOf', 0, static fn(JsSymbol $self) => $self);
        $this->getter($prototype, 'description', static fn(JsSymbol $self) => $self->description);
    }
}
