<?php

declare(strict_types=1);

namespace Phpromium\Web\Network;

use Phpromium\Dom\FormControl;
use Phpromium\Html\Text;
use Phpromium\Js\Runtime\JsArrayBuffer;
use Phpromium\Js\Runtime\JsDataView;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsTypedArray;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Js\Runtime\Strings;
use Phpromium\Net\Response;
use Phpromium\Net\Url;
use Phpromium\Web\Bindings;

final class NetworkBindings extends Bindings
{
    private const EXPOSED_HEADERS = ['cache-control', 'content-language', 'content-length', 'content-type', 'expires', 'last-modified', 'pragma'];

    public function install(JsObject $native): void
    {
        $this->method($native, 'request', 2, $this->request(...));
        $this->method($native, 'requestSync', 2, function (mixed $self, array $arguments): void {
            $settings = $this->toSettings($arguments[0], 'xmlhttprequest');
            $this->deliver($settings, $arguments[1], ...$this->host->fetcher->fetchSynchronously($settings));
        });
        $this->method($native, 'toBuffer', 1, fn(mixed $self, array $arguments) => $this->buffer($this->bytes($arguments[0] ?? null)));
        $this->method($native, 'concat', 1, fn(mixed $self, array $arguments) => $this->buffer(implode('', array_map($this->bytes(...), $this->engine->iteration->toList($arguments[0])))));
        $this->method($native, 'decode', 1, static fn(mixed $self, array $arguments) => Text::toUtf8($arguments[0]->bytes));
        $this->method($native, 'decodeLatin1', 1, static fn(mixed $self, array $arguments) => Strings::fromLatin1($arguments[0]->bytes));
        $this->method($native, 'encodeBase64', 1, static fn(mixed $self, array $arguments) => base64_encode($arguments[0]->bytes));
        $this->method($native, 'randomToken', 0, static fn() => bin2hex(random_bytes(12)));
        $this->method($native, 'formEntries', 2, fn(mixed $self, array $arguments) => $this->engine->newArray(array_map(
            $this->engine->newArray(...),
            FormControl::entries($this->requireNode($arguments[0]), $this->optionalNode($arguments[1])),
        )));
        $this->method($native, 'createObjectUrl', 2, fn(mixed $self, array $arguments) => $this->host->fetcher->objects->create(Url::origin($this->host->page->url), $arguments[0]->bytes, $this->string($arguments[1])));
    }

    private function buffer(string $bytes): JsArrayBuffer
    {
        return new JsArrayBuffer($this->engine->realm->arrayBufferPrototype, $bytes);
    }

    private function bytes(mixed $source): string
    {
        return match (true) {
            $source instanceof JsArrayBuffer => $source->bytes,
            $source instanceof JsTypedArray => $source->bytes(),
            $source instanceof JsDataView => substr($source->buffer->bytes, $source->byteOffset, $source->byteLength),
            default => Strings::toWellFormed($this->string($source)),
        };
    }

    private function request(mixed $self, array $arguments): NativeFunction
    {
        $settings = $this->toSettings($arguments[0], 'fetch');
        $cancel = $this->host->fetcher->start($settings, fn(?string $error, ?Response $response) => $this->deliver($settings, $arguments[1], $error, $response));

        return $this->engine->nativeFunction('cancel', 0, static fn() => $cancel());
    }

    private function toSettings(JsObject $source, string $initiator): FetchSettings
    {
        $headers = [];
        foreach ($this->engine->iteration->toList($source->get('headers')) as $pair) {
            [$name, $value] = $this->engine->iteration->toList($pair);
            $headers[$this->string($name)] = $this->string($value);
        }
        $body = $source->get('body');

        return new FetchSettings(
            $this->string($source->get('url')),
            $this->string($source->get('method')),
            $headers,
            $body instanceof JsArrayBuffer ? $body->bytes : '',
            $this->string($source->get('credentials')),
            $this->string($source->get('mode')),
            $initiator,
        );
    }

    private function deliver(FetchSettings $settings, JsObject $callback, ?string $error, ?Response $response): void
    {
        $result = $response === null ? JsNull::Null : $this->engine->newObject([
            'url' => $response->url,
            'status' => $response->status,
            'statusText' => $response->statusText,
            'headers' => $this->engine->newArray($this->visibleHeaders($settings, $response)),
            'body' => $this->buffer($response->body),
            'isRedirected' => $response->url !== Url::withoutFragment($settings->url),
            'isOpaque' => $settings->mode === 'no-cors' && $this->host->fetcher->isCrossOrigin($settings),
        ]);
        $this->engine->call($callback, null, [$error ?? JsNull::Null, $result]);
    }

    /** @return list<JsObject> */
    private function visibleHeaders(FetchSettings $settings, Response $response): array
    {
        $exposed = array_map(trim(...), explode(',', strtolower($response->headers['access-control-expose-headers'] ?? '')));
        $isLimited = $this->host->fetcher->isCrossOrigin($settings) && !in_array('*', $exposed, true);
        $headers = [];
        foreach ($response->headers as $name => $value) {
            if ($name !== 'set-cookie' && (!$isLimited || in_array($name, self::EXPOSED_HEADERS, true) || in_array($name, $exposed, true))) {
                $headers[] = $this->engine->newArray([$name, $value]);
            }
        }

        return $headers;
    }
}
