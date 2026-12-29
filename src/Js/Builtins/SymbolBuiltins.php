<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPrimitiveWrapper;
use Phpromium\Js\Runtime\JsSymbol;

final class SymbolBuiltins extends BuiltinSet
{
    private const WELL_KNOWN = [
        'iterator' => JsSymbol::ITERATOR, 'asyncIterator' => JsSymbol::ASYNC_ITERATOR, 'hasInstance' => JsSymbol::HAS_INSTANCE,
        'toPrimitive' => JsSymbol::TO_PRIMITIVE, 'toStringTag' => JsSymbol::TO_STRING_TAG, 'unscopables' => JsSymbol::UNSCOPABLES,
        'species' => JsSymbol::SPECIES, 'isConcatSpreadable' => JsSymbol::IS_CONCAT_SPREADABLE, 'match' => JsSymbol::MATCH,
        'matchAll' => JsSymbol::MATCH_ALL, 'replace' => JsSymbol::REPLACE, 'search' => JsSymbol::SEARCH, 'split' => JsSymbol::SPLIT,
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
        $this->method($prototype, 'toString', 0, static fn(mixed $self) => self::unwrap($self)->describe());
        $this->method($prototype, 'valueOf', 0, self::unwrap(...));
        $this->method($prototype, '[Symbol.toPrimitive]', 1, self::unwrap(...), JsSymbol::TO_PRIMITIVE);
        $prototype->define(JsSymbol::TO_STRING_TAG, 'Symbol', JsObject::HIDDEN | JsObject::READ_ONLY);
        $this->getter($prototype, 'description', static fn(mixed $self) => self::unwrap($self)->description);
        $this->method($symbol, 'keyFor', 1, static fn(mixed $self, array $arguments) => $arguments[0]->registeredName());
    }

    private static function unwrap(mixed $self): JsSymbol
    {
        return $self instanceof JsPrimitiveWrapper ? $self->value : $self;
    }
}
