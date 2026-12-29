<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Closure;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;
use Uri\WhatWg\Url;

final class UrlBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $this->installSearchParams();
        $this->installUrl();
        $this->installLinks();
    }

    private function installUrl(): void
    {
        $prototype = $this->interface('URL', null, fn(mixed $self, array $arguments, ?JsObject $newTarget) => new JsUrl(
            $this->engine->prototypeFor($newTarget, $this->prototype('URL')),
            $this->parse($arguments) ?? $this->fail('TypeError', "Failed to construct 'URL': Invalid URL"),
        ), 1);
        foreach (UrlParts::NAMES as $part) {
            $this->getter($prototype, $part, static fn(JsUrl $self) => UrlParts::read($self->url, $part), function (JsUrl $self, mixed $value) use ($part): void {
                $self->change($part, $this->string($value)) || $part !== 'href' || $this->fail('TypeError', 'Invalid URL');
            });
        }
        $this->getter($prototype, 'origin', static fn(JsUrl $self) => UrlParts::read($self->url, 'origin'));
        $this->getter($prototype, 'searchParams', fn(JsUrl $self) => $self->parameters ??= new JsSearchParams($this->prototype('URLSearchParams'), JsSearchParams::parse($self->url->getQuery() ?? ''), $self));
        foreach (['toString', 'toJSON'] as $name) {
            $this->method($prototype, $name, 0, static fn(JsUrl $self) => $self->url->toAsciiString());
        }
        $constructor = $this->host->interfaces->constructor('URL');
        $this->method($constructor, 'canParse', 1, fn(mixed $self, array $arguments) => $this->parse($arguments) !== null);
        $this->method($constructor, 'parse', 1, function (mixed $self, array $arguments) use ($prototype): JsUrl|JsNull {
            $url = $this->parse($arguments);
            return $url === null ? JsNull::Null : new JsUrl($prototype, $url);
        });
        $create = $this->engine->nativeFunction('createObjectURL', 1, fn(mixed $self, array $arguments) => $this->host->modules->internal('files', 'createObjectURL')->call(null, $arguments));
        $constructor->define('createObjectURL', $create, JsObject::HIDDEN);
        $this->method($constructor, 'revokeObjectURL', 1, fn(mixed $self, array $arguments) => $this->host->fetcher->objects->revoke($this->string($arguments[0] ?? null)));
    }

    private function parse(array $arguments): ?Url
    {
        $base = ($arguments[1] ?? null) === null ? null : Url::parse($this->string($arguments[1]));

        return ($arguments[1] ?? null) !== null && $base === null ? null : Url::parse($this->string($arguments[0] ?? null), $base);
    }

    private function installLinks(): void
    {
        foreach (['HTMLAnchorElement', 'HTMLAreaElement'] as $interface) {
            $prototype = $this->prototype($interface);
            foreach ([...UrlParts::NAMES, 'origin'] as $part) {
                $this->getter($prototype, $part, fn(JsNode $self) => $this->readLink($self, $part), function (JsNode $self, mixed $value) use ($part): void {
                    $url = Url::parse($this->readLink($self, 'href'));
                    $changed = $part === 'href' ? $this->string($value) : ($url === null ? null : UrlParts::with($url, $part, $this->string($value))?->toAsciiString());
                    $changed === null || $this->host->tree->setAttribute($self->node, 'href', $changed);
                });
            }
            $this->method($prototype, 'toString', 0, fn(JsNode $self) => $this->readLink($self, 'href'));
        }
    }

    private function readLink(JsNode $link, string $part): string
    {
        $reference = $link->node->attribute('href');
        if ($reference === null) {
            return $part === 'protocol' ? ':' : '';
        }
        $url = Url::parse($reference, Url::parse($this->host->page->baseUrl));

        return match (true) {
            $url !== null => UrlParts::read($url, $part),
            $part === 'href' => $reference,
            default => '',
        };
    }

    private function installSearchParams(): void
    {
        $prototype = $this->interface('URLSearchParams', null, fn(mixed $self, array $arguments, ?JsObject $newTarget) => new JsSearchParams(
            $this->engine->prototypeFor($newTarget, $this->prototype('URLSearchParams')),
            $this->toEntries($arguments[0] ?? null),
        ));
        $text = fn(array $arguments, int $index = 0) => $this->string($arguments[$index] ?? null);
        $matching = static fn(JsSearchParams $self, string $name) => array_values(array_filter($self->entries, static fn(array $entry) => $entry[0] === $name));
        $this->method($prototype, 'get', 1, static fn(JsSearchParams $self, array $arguments) => self::nullable($matching($self, $text($arguments))[0][1] ?? null));
        $this->method($prototype, 'getAll', 1, fn(JsSearchParams $self, array $arguments) => $this->engine->newArray(array_column($matching($self, $text($arguments)), 1)));
        $this->method($prototype, 'has', 1, static fn(JsSearchParams $self, array $arguments) => $matching($self, $text($arguments)) !== []);
        $this->method($prototype, 'append', 2, static fn(JsSearchParams $self, array $arguments) => $self->update([...$self->entries, [$text($arguments), $text($arguments, 1)]]));
        $this->method($prototype, 'delete', 1, static function (JsSearchParams $self, array $arguments) use ($text): void {
            $name = $text($arguments);
            $self->update(array_filter($self->entries, static fn(array $entry) => $entry[0] !== $name));
        });
        $this->method($prototype, 'set', 2, static function (JsSearchParams $self, array $arguments) use ($text): void {
            $name = $text($arguments);
            $first = array_find_key($self->entries, static fn(array $entry) => $entry[0] === $name) ?? count($self->entries);
            $entries = array_filter($self->entries, static fn(array $entry, int $index) => $entry[0] !== $name || $index === $first, ARRAY_FILTER_USE_BOTH);
            $entries[$first] = [$name, $text($arguments, 1)];
            $self->update($entries);
        });
        $this->method($prototype, 'sort', 0, static function (JsSearchParams $self): void {
            $entries = $self->entries;
            usort($entries, static fn(array $left, array $right) => strcmp($left[0], $right[0]));
            $self->update($entries);
        });
        $this->method($prototype, 'toString', 0, static fn(JsSearchParams $self) => $self->text());
        $this->getter($prototype, 'size', static fn(JsSearchParams $self) => count($self->entries));
        $this->method($prototype, 'forEach', 1, function (JsSearchParams $self, array $arguments): void {
            $callback = $this->requireFunction($arguments[0] ?? null);
            foreach ($self->entries as [$name, $value]) {
                $callback->call($arguments[1] ?? null, [$value, $name, $self]);
            }
        });
        $this->installIterators($prototype);
    }

    private function installIterators(JsObject $prototype): void
    {
        $iterate = fn(Closure $select) => fn(JsSearchParams $self) => $this->iterator(new \ArrayIterator(array_map($select, $self->entries)));
        $pairs = $iterate(fn(array $entry) => $this->engine->newArray($entry));
        $this->method($prototype, 'entries', 0, $pairs);
        $this->method($prototype, 'keys', 0, $iterate(static fn(array $entry) => $entry[0]));
        $this->method($prototype, 'values', 0, $iterate(static fn(array $entry) => $entry[1]));
        $prototype->define(JsSymbol::ITERATOR, $prototype->get('entries'), JsObject::HIDDEN);
    }

    /** @return list<array{string,string}> */
    private function toEntries(mixed $source): array
    {
        if ($source instanceof JsSearchParams) {
            return $source->entries;
        }
        if (!$source instanceof JsObject) {
            return JsSearchParams::parse($source === null ? '' : preg_replace('/^\?/', '', $this->string($source)));
        }
        $entries = [];
        if (Conversions::truthy($source->get(JsSymbol::ITERATOR))) {
            foreach ($this->engine->iteration->toList($source) as $pair) {
                [$name, $value] = $this->engine->iteration->toList($pair) + [null, null];
                $entries[] = [$this->string($name), $this->string($value)];
            }
            return $entries;
        }
        foreach ($source->enumerableKeys() as $key) {
            $entries[] = [(string) $key, $this->string($source->get($key))];
        }

        return $entries;
    }
}
