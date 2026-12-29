<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsBigInt;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPrimitiveWrapper;
use Phpromium\Js\Runtime\JsSymbol;
use stdClass;

final class JsonBuiltins extends BuiltinSet
{
    private const STRING_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_INVALID_UTF8_SUBSTITUTE;

    /** @var array<int,true> */
    private array $ancestors = [];
    private ?JsFunction $replacer = null;
    /** @var ?list<string> */
    private ?array $allowedKeys = null;
    private string $gap = '';

    public function install(JsObject $global): void
    {
        $json = $this->engine->newObject();
        $global->define('JSON', $json, JsObject::HIDDEN);
        $this->method($json, 'parse', 2, $this->parse(...));
        $this->method($json, 'stringify', 3, $this->stringify(...));
        $json->define(JsSymbol::TO_STRING_TAG, 'JSON', JsObject::HIDDEN);
    }

    private function parse(mixed $self, array $arguments): mixed
    {
        $text = $this->string($arguments[0] ?? null);
        $decoded = json_decode($text);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->fail('SyntaxError', 'Invalid JSON: ' . json_last_error_msg());
        }
        $value = $this->import($decoded);

        return ($arguments[1] ?? null) instanceof JsFunction ? $this->revive($this->engine->newObject(['' => $value]), '', $arguments[1]) : $value;
    }

    private function import(mixed $value): mixed
    {
        return match (true) {
            $value === null => JsNull::Null,
            is_array($value) => $this->engine->newArray(array_map($this->import(...), $value)),
            $value instanceof stdClass => $this->engine->newObject(array_map($this->import(...), (array) $value)),
            is_int($value), is_float($value) => Conversions::normalize($value),
            default => $value,
        };
    }

    private function revive(JsObject $holder, string $key, JsFunction $reviver): mixed
    {
        $value = $holder->get($key);
        if ($value instanceof JsObject) {
            foreach ($value->enumerableKeys() as $child) {
                $revived = $this->revive($value, $child, $reviver);
                $revived === null ? $value->delete($child) : $value->set($child, $revived);
            }
        }

        return $reviver->call($holder, [$key, $value]);
    }

    private function stringify(mixed $self, array $arguments): ?string
    {
        $replacer = $arguments[1] ?? null;
        $space = $arguments[2] ?? null;
        $this->ancestors = [];
        $this->replacer = $replacer instanceof JsFunction ? $replacer : null;
        $this->allowedKeys = ArrayBuiltins::isArray($replacer) ? array_map($this->string(...), ArrayBuiltins::listFrom($this->engine, $replacer)) : null;
        $this->gap = is_string($space) ? substr($space, 0, 10) : str_repeat(' ', max(0, min(10, $this->integer($space))));

        return $this->serialize($this->engine->newObject(['' => $arguments[0] ?? null]), '', $arguments[0] ?? null, '');
    }

    private function serialize(JsObject $holder, string $key, mixed $value, string $indent): ?string
    {
        $toJson = $value instanceof JsObject || $value instanceof JsBigInt ? $this->engine->properties->getNamed($value, 'toJSON') : null;
        if ($toJson instanceof JsFunction) {
            $value = $toJson->call($value, [$key]);
        }
        if ($this->replacer !== null) {
            $value = $this->replacer->call($holder, [$key, $value]);
        }
        if ($value instanceof JsPrimitiveWrapper) {
            $value = $value->value;
        }

        return match (true) {
            $value === null, $value instanceof JsFunction, $value instanceof JsSymbol => null,
            $value instanceof JsBigInt => $this->fail('TypeError', 'Do not know how to serialize a BigInt'),
            $value === JsNull::Null => 'null',
            is_string($value) => json_encode($value, self::STRING_FLAGS),
            is_float($value) => is_finite($value) ? $this->string($value) : 'null',
            $value instanceof JsObject => $this->serializeObject($value, $indent),
            default => $this->string($value),
        };
    }

    private function serializeObject(JsObject $object, string $indent): string
    {
        $identity = spl_object_id($object);
        if (isset($this->ancestors[$identity])) {
            $this->fail('TypeError', 'Converting circular structure to JSON');
        }
        $this->ancestors[$identity] = true;
        $inner = $indent . $this->gap;
        $parts = [];
        $isArray = ArrayBuiltins::isArray($object);
        if ($isArray) {
            foreach (ArrayBuiltins::listFrom($this->engine, $object) as $index => $item) {
                $parts[] = $this->serialize($object, (string) $index, $item, $inner) ?? 'null';
            }
        } else {
            foreach ($this->allowedKeys ?? $object->enumerableKeys() as $key) {
                $text = $this->serialize($object, $key, $object->get($key), $inner);
                if ($text !== null) {
                    $parts[] = json_encode((string) $key, self::STRING_FLAGS) . ($this->gap === '' ? ':' : ': ') . $text;
                }
            }
        }
        unset($this->ancestors[$identity]);
        [$open, $close] = $isArray ? ['[', ']'] : ['{', '}'];
        if ($parts === [] || $this->gap === '') {
            return $open . implode(',', $parts) . $close;
        }

        return "$open\n$inner" . implode(",\n$inner", $parts) . "\n$indent$close";
    }
}
