<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\ElementType;
use Phpromium\Js\Runtime\JsArrayBuffer;
use Phpromium\Js\Runtime\JsDataView;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsTypedArray;
use Phpromium\Js\Runtime\Strings;

final class TextBuiltins extends BuiltinSet
{
    private const ENCODINGS = [
        'utf-8' => 'utf-8', 'utf8' => 'utf-8', 'unicode-1-1-utf-8' => 'utf-8', 'latin1' => 'windows-1252', 'iso-8859-1' => 'windows-1252',
        'windows-1252' => 'windows-1252', 'ascii' => 'windows-1252', 'us-ascii' => 'windows-1252', 'utf-16' => 'utf-16le', 'utf-16le' => 'utf-16le', 'utf-16be' => 'utf-16be',
    ];
    private const PENDING = "\0#pending";
    private const INCOMPLETE_UTF8 = '/(?:[\xC2-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF4][\x80-\xBF]{0,2})$/D';

    public function install(JsObject $global): void
    {
        $this->installEncoder($global);
        $this->installDecoder($global);
    }

    private function installEncoder(JsObject $global): void
    {
        $prototype = $this->engine->newObject();
        $this->constructor($global, 'TextEncoder', 0, $prototype, fn(mixed $self, array $arguments, ?JsObject $newTarget) => $this->engine->newObject([], $this->engine->prototypeFor($this->requireNew($newTarget, 'TextEncoder'), $prototype)));
        $this->getter($prototype, 'encoding', static fn() => 'utf-8');
        $this->method($prototype, 'encode', 0, function (mixed $self, array $arguments): JsTypedArray {
            $bytes = ($arguments[0] ?? null) === null ? '' : Strings::toWellFormed($this->string($arguments[0]));
            return new JsTypedArray(
                $this->engine->realm->typedArrayPrototypes[ElementType::Uint8->value],
                $this->engine->conversions,
                ElementType::Uint8,
                new JsArrayBuffer($this->engine->realm->arrayBufferPrototype, $bytes),
                0,
                strlen($bytes),
            );
        });
        $this->method($prototype, 'encodeInto', 2, function (mixed $self, array $arguments): JsObject {
            $text = Strings::toWellFormed($this->string($arguments[0] ?? null));
            $written = substr($text, 0, $arguments[1]->length);
            while ($written !== '' && strlen($written) < strlen($text) && (ord($text[strlen($written)]) & 0xC0) === 0x80) {
                $written = substr($written, 0, -1);
            }
            $arguments[1]->writeBytes($written);
            return $this->engine->newObject(['read' => Strings::length($written), 'written' => strlen($written)]);
        });
    }

    private function installDecoder(JsObject $global): void
    {
        $prototype = $this->engine->newObject();
        $this->constructor($global, 'TextDecoder', 0, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): JsObject {
            $label = strtolower(trim($this->string($arguments[0] ?? 'utf-8')));
            $encoding = self::ENCODINGS[$label] ?? $this->fail('RangeError', "The encoding label provided ('$label') is invalid");
            $decoder = $this->engine->newObject([], $this->engine->prototypeFor($this->requireNew($newTarget, 'TextDecoder'), $prototype));
            $decoder->define('encoding', $encoding, JsObject::HIDDEN | JsObject::READ_ONLY);
            foreach (['fatal', 'ignoreBOM'] as $option) {
                $decoder->define($option, ($arguments[1] ?? null) instanceof JsObject && Conversions::truthy($arguments[1]->get($option)), JsObject::HIDDEN | JsObject::READ_ONLY);
            }
            $decoder->define(self::PENDING, '', JsObject::HIDDEN);
            return $decoder;
        });
        $this->method($prototype, 'decode', 0, function (JsObject $self, array $arguments): string {
            $isStreaming = ($arguments[1] ?? null) instanceof JsObject && Conversions::truthy($arguments[1]->get('stream'));
            $bytes = $self->get(self::PENDING) . $this->bytesOf($arguments[0] ?? null);
            $self->set(self::PENDING, '');
            return $self->get('encoding') === 'utf-8' ? $this->decodeUtf8($self, $bytes, $isStreaming) : self::decodeWide($bytes, $self->get('encoding'));
        });
    }

    private function bytesOf(mixed $source): string
    {
        return match (true) {
            $source === null, $source === JsNull::Null => '',
            $source instanceof JsArrayBuffer => $source->bytes,
            $source instanceof JsTypedArray => $source->bytes(),
            $source instanceof JsDataView => substr($source->buffer->bytes, $source->byteOffset, $source->byteLength),
            default => $this->fail('TypeError', 'The provided value is not an ArrayBuffer or a view of one'),
        };
    }

    private function decodeUtf8(JsObject $decoder, string $bytes, bool $isStreaming): string
    {
        if ($isStreaming && preg_match(self::INCOMPLETE_UTF8, $bytes, $match) === 1) {
            $decoder->set(self::PENDING, $match[0]);
            $bytes = substr($bytes, 0, -strlen($match[0]));
        }
        if (str_starts_with($bytes, "\u{FEFF}") && !$decoder->get('ignoreBOM')) {
            $bytes = substr($bytes, 3);
        }
        if (preg_match('//u', $bytes) === 1) {
            return $bytes;
        }
        if ($decoder->get('fatal')) {
            $this->fail('TypeError', 'The encoded data was not valid for encoding utf-8');
        }

        return Strings::repair($bytes);
    }

    private static function decodeWide(string $bytes, string $encoding): string
    {
        if ($encoding === 'windows-1252') {
            return Strings::fromLatin1($bytes);
        }
        $bytes = substr($bytes, 0, strlen($bytes) & ~1);

        return Strings::fromUtf16($encoding === 'utf-16le' && $bytes !== '' ? pack('n*', ...unpack('v*', $bytes)) : $bytes);
    }
}
