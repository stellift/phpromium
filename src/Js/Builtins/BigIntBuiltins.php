<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsBigInt;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPrimitiveWrapper;
use Phpromium\Js\Runtime\JsSymbol;

final class BigIntBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->bigIntPrototype;
        $bigInt = $this->constructor($global, 'BigInt', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget): JsBigInt {
            if ($newTarget !== null) {
                $this->fail('TypeError', 'BigInt is not a constructor');
            }
            return $this->convert($arguments[0] ?? null);
        });
        $this->method($bigInt, 'asIntN', 2, fn(mixed $self, array $arguments) => $this->engine->conversions->toBigInt($arguments[1] ?? null)->asSigned($this->integer($arguments[0] ?? null)));
        $this->method($bigInt, 'asUintN', 2, fn(mixed $self, array $arguments) => $this->engine->conversions->toBigInt($arguments[1] ?? null)->asUnsigned($this->integer($arguments[0] ?? null)));
        $this->method($prototype, 'toString', 0, fn(mixed $self, array $arguments) => self::unwrap($self)->toString($this->integer($arguments[0] ?? null, 10)));
        $this->method($prototype, 'valueOf', 0, self::unwrap(...));
        $prototype->define(JsSymbol::TO_STRING_TAG, 'BigInt', JsObject::HIDDEN | JsObject::READ_ONLY);
    }

    private function convert(mixed $value): JsBigInt
    {
        $primitive = $this->engine->conversions->toPrimitive($value, 'number');
        if (is_int($primitive)) {
            return JsBigInt::fromInteger($primitive);
        }
        if (!is_float($primitive)) {
            return $this->engine->conversions->toBigInt($primitive);
        }
        if (!is_finite($primitive) || $primitive !== floor($primitive)) {
            $this->fail('RangeError', 'The number ' . Conversions::floatToString($primitive) . ' cannot be converted to a BigInt because it is not an integer');
        }

        return JsBigInt::fromFloat($primitive);
    }

    private static function unwrap(mixed $self): JsBigInt
    {
        return $self instanceof JsPrimitiveWrapper ? $self->value : $self;
    }
}
