<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsArrayBuffer;
use Phpromium\Js\Runtime\JsCollection;
use Phpromium\Js\Runtime\JsDataView;
use Phpromium\Js\Runtime\JsDate;
use Phpromium\Js\Runtime\JsError;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPrimitiveWrapper;
use Phpromium\Js\Runtime\JsRegExp;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\JsTypedArray;
use Phpromium\Js\Runtime\ProxyObject;
use SplObjectStorage;

final class StructuredCloneBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $this->method($global, 'structuredClone', 1, fn(mixed $self, array $arguments) => $this->copy($arguments[0] ?? null, new SplObjectStorage()));
    }

    /** @param SplObjectStorage<JsObject,JsObject> $copies */
    private function copy(mixed $value, SplObjectStorage $copies): mixed
    {
        if ($value instanceof JsSymbol) {
            $this->reject($value);
        }
        if (!$value instanceof JsObject) {
            return $value;
        }
        if (isset($copies[$value])) {
            return $copies[$value];
        }
        $copy = $copies[$value] = $this->createLike($value, $copies);
        if ($value instanceof JsCollection) {
            $entries = iterator_to_array($value->visit(), false);
            foreach ($entries as [$key, $item]) {
                $copy->put($this->copy($key, $copies), $this->copy($item, $copies));
            }
        } elseif ($value instanceof JsArray) {
            $copy->replaceElements(array_map(fn(mixed $item) => $item === Hole::Absent ? $item : $this->copy($item, $copies), $value->elements()));
        } elseif ($value instanceof JsError) {
            $this->copyError($value, $copy, $copies);
        } elseif (get_class($value) === JsObject::class) {
            foreach ($value->enumerableKeys() as $key) {
                $copy->define($key, $this->copy($value->get($key), $copies));
            }
        }

        return $copy;
    }

    /** @param SplObjectStorage<JsObject,JsObject> $copies */
    private function createLike(JsObject $value, SplObjectStorage $copies): JsObject
    {
        $realm = $this->engine->realm;

        return match (true) {
            $value instanceof JsFunction, $value instanceof ProxyObject => $this->reject($value),
            $value instanceof JsArray => $this->engine->newArray(),
            $value instanceof JsCollection => new JsCollection($realm->global->get($value->className())->get('prototype'), $value->className()),
            $value instanceof JsDate => new JsDate($realm->datePrototype, $value->time),
            $value instanceof JsRegExp => new JsRegExp($realm->regExpPrototype, $value->original, $value->switches),
            $value instanceof JsPrimitiveWrapper => new JsPrimitiveWrapper($this->engine->properties->prototypeOf($value->value), $value->value),
            $value instanceof JsArrayBuffer => new JsArrayBuffer($realm->arrayBufferPrototype, $value->bytes),
            $value instanceof JsTypedArray => new JsTypedArray(
                $realm->typedArrayPrototypes[$value->type->value],
                $this->engine->conversions,
                $value->type,
                $this->copy($value->buffer, $copies),
                $value->byteOffset,
                $value->length,
            ),
            $value instanceof JsDataView => new JsDataView($realm->global->get('DataView')->get('prototype'), $this->copy($value->buffer, $copies), $value->byteOffset, $value->byteLength),
            $value instanceof JsError => new JsError($realm->errorPrototypes[$value->get('name')] ?? $realm->errorPrototypes['Error']),
            get_class($value) === JsObject::class => $this->engine->newObject(),
            default => $this->reject($value),
        };
    }

    /** @param SplObjectStorage<JsObject,JsObject> $copies */
    private function copyError(JsError $error, JsObject $copy, SplObjectStorage $copies): void
    {
        foreach (['message', 'stack', 'cause'] as $name) {
            if ($error->hasOwn($name)) {
                $copy->define($name, $this->copy($error->get($name), $copies), JsObject::HIDDEN);
            }
        }
    }

    private function reject(mixed $value): never
    {
        $error = $this->engine->newError('Error', Inspector::summary($value) . ' could not be cloned.');
        $error->define('name', 'DataCloneError', JsObject::HIDDEN);
        $error->define('code', 25, JsObject::HIDDEN);

        throw new JsThrow($error);
    }
}
