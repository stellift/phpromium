<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\ElementType;
use Phpromium\Js\Runtime\JsArrayBuffer;
use Phpromium\Js\Runtime\JsDataView;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\JsTypedArray;

final class BufferBuiltins extends BuiltinSet
{
    private const MAX_LENGTH = 200_000_000;

    public function install(JsObject $global): void
    {
        $this->installBuffer($global);
        $this->installView($global);
    }

    private function installBuffer(JsObject $global): void
    {
        $prototype = $this->engine->realm->arrayBufferPrototype;
        $buffer = $this->constructor($global, 'ArrayBuffer', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): JsArrayBuffer {
            $length = $this->integer($arguments[0] ?? null);
            if ($length < 0 || $length > self::MAX_LENGTH) {
                $this->fail('RangeError', 'Array buffer allocation failed');
            }
            return new JsArrayBuffer($this->engine->prototypeFor($this->requireNew($newTarget, 'ArrayBuffer'), $prototype), str_repeat("\0", $length));
        });
        $this->species($buffer);
        $this->method($buffer, 'isView', 1, static fn(mixed $self, array $arguments) => ($arguments[0] ?? null) instanceof JsTypedArray || ($arguments[0] ?? null) instanceof JsDataView);
        $this->getter($prototype, 'byteLength', static fn(JsArrayBuffer $self) => strlen($self->bytes));
        $this->method($prototype, 'slice', 2, function (JsArrayBuffer $self, array $arguments) use ($prototype): JsArrayBuffer {
            $length = strlen($self->bytes);
            $start = $this->relativeIndex($arguments[0] ?? null, $length, 0);
            return new JsArrayBuffer($prototype, substr($self->bytes, $start, max(0, $this->relativeIndex($arguments[1] ?? null, $length, $length) - $start)));
        });
        $prototype->define(JsSymbol::TO_STRING_TAG, 'ArrayBuffer', JsObject::HIDDEN | JsObject::READ_ONLY);
    }

    private function installView(JsObject $global): void
    {
        $prototype = $this->engine->newObject();
        $this->constructor($global, 'DataView', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): JsDataView {
            $buffer = $arguments[0] ?? null;
            if (!$buffer instanceof JsArrayBuffer) {
                $this->fail('TypeError', 'First argument to DataView constructor must be an ArrayBuffer');
            }
            $offset = $this->integer($arguments[1] ?? null);
            $length = $this->integer($arguments[2] ?? null, strlen($buffer->bytes) - $offset);
            if ($offset < 0 || $length < 0 || $offset + $length > strlen($buffer->bytes)) {
                $this->fail('RangeError', "Start offset $offset is outside the bounds of the buffer");
            }
            return new JsDataView($this->engine->prototypeFor($this->requireNew($newTarget, 'DataView'), $prototype), $buffer, $offset, $length);
        });
        foreach (['buffer', 'byteOffset', 'byteLength'] as $name) {
            $this->getter($prototype, $name, static fn(JsDataView $self) => $self->$name);
        }
        foreach (ElementType::cases() as $type) {
            if ($type !== ElementType::Uint8Clamped) {
                $this->installAccess($prototype, $type);
            }
        }
        $prototype->define(JsSymbol::TO_STRING_TAG, 'DataView', JsObject::HIDDEN | JsObject::READ_ONLY);
    }

    private function installAccess(JsObject $prototype, ElementType $type): void
    {
        $this->method($prototype, "get{$type->value}", 1, function (JsDataView $self, array $arguments) use ($type): mixed {
            $bytes = substr($self->buffer->bytes, $this->position($self, $type, $arguments[0] ?? null), $type->size());
            return $type->read(Conversions::truthy($arguments[1] ?? null) ? $bytes : strrev($bytes), 0);
        });
        $this->method($prototype, "set{$type->value}", 2, function (JsDataView $self, array $arguments) use ($type): void {
            $position = $this->position($self, $type, $arguments[0] ?? null);
            $value = $arguments[1] ?? null;
            $bytes = $type->pack($type->isBigInt() ? $this->engine->conversions->toBigInt($value) : $this->number($value));
            $self->buffer->bytes = substr_replace($self->buffer->bytes, Conversions::truthy($arguments[2] ?? null) ? $bytes : strrev($bytes), $position, $type->size());
        });
    }

    private function position(JsDataView $view, ElementType $type, mixed $offset): int
    {
        $index = $this->integer($offset);
        if ($index < 0 || $index + $type->size() > $view->byteLength) {
            $this->fail('RangeError', 'Offset is outside the bounds of the DataView');
        }

        return $view->byteOffset + $index;
    }
}
