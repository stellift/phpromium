<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Phpromium\Js\Runtime\JsArrayBuffer;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Js\Runtime\JsTypedArray;
use Phpromium\Web\Bindings;
use Phpromium\Web\Network\ObjectUrls;

final class CryptoBindings extends Bindings
{
    private const MAX_RANDOM_BYTES = 65536;
    private const DIGESTS = ['SHA-1' => 'sha1', 'SHA-256' => 'sha256', 'SHA-384' => 'sha384', 'SHA-512' => 'sha512'];

    public function install(JsObject $global): void
    {
        $prototype = $this->interface('Crypto');
        $subtle = $this->interface('SubtleCrypto');
        $crypto = $this->engine->newObject([], $prototype);
        $this->getter($global, 'crypto', static fn() => $crypto);
        $this->method($prototype, 'getRandomValues', 1, function (mixed $self, array $arguments): JsTypedArray {
            $array = $arguments[0] ?? null;
            if (!$array instanceof JsTypedArray) {
                $this->fail('TypeError', 'parameter 1 is not of type ArrayBufferView');
            }
            if ($array->byteLength() > self::MAX_RANDOM_BYTES) {
                $this->host->exceptions->throw('QuotaExceededError', 'The requested length exceeds 65536 bytes');
            }
            $array->length === 0 || $array->writeBytes(random_bytes($array->byteLength()));
            return $array;
        });
        $this->method($prototype, 'randomUUID', 0, static fn() => ObjectUrls::uuid());
        $functions = $this->engine->newObject([], $subtle);
        $this->getter($prototype, 'subtle', static fn() => $functions);
        $this->method($subtle, 'digest', 2, $this->digest(...));
        foreach (['encrypt', 'decrypt', 'sign', 'verify', 'generateKey', 'deriveKey', 'deriveBits', 'importKey', 'exportKey', 'wrapKey', 'unwrapKey'] as $name) {
            $this->method($subtle, $name, 2, fn() => $this->rejection('The operation is not supported.'));
        }
    }

    private function digest(mixed $self, array $arguments): JsPromise
    {
        [$algorithm, $data] = $arguments + [null, null];
        $name = strtoupper($this->string($algorithm instanceof JsObject ? $algorithm->get('name') : $algorithm));
        if (!isset(self::DIGESTS[$name])) {
            return $this->rejection("Unrecognized digest algorithm: $name");
        }
        $bytes = match (true) {
            $data instanceof JsArrayBuffer => $data->bytes,
            $data instanceof JsTypedArray => $data->bytes(),
            default => $this->fail('TypeError', 'The data is not a BufferSource'),
        };

        return JsPromise::resolved($this->engine, new JsArrayBuffer($this->engine->realm->arrayBufferPrototype, hash(self::DIGESTS[$name], $bytes, true)));
    }

    private function rejection(string $message): JsPromise
    {
        $promise = new JsPromise($this->engine);
        $promise->reject($this->host->exceptions->create('NotSupportedError', $message));

        return $promise;
    }
}
