<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Net\Url as Address;
use Phpromium\Web\Bindings;
use Uri\WhatWg\Url;

final class LocationBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $this->installLocation($global);
        $this->installHistory($global);
    }

    private function go(mixed $reference, bool $isReplacing = false): void
    {
        $this->host->navigate(Address::resolve($this->host->page->baseUrl, $this->string($reference)), $isReplacing);
    }

    private function installLocation(JsObject $global): void
    {
        $page = $this->host->page;
        $prototype = $this->interface('Location');
        $location = $this->engine->newObject([], $prototype);
        $this->getter($global, 'location', static fn() => $location, fn(mixed $self, mixed $value) => $this->go($value));
        foreach ([...UrlParts::NAMES, 'origin'] as $part) {
            $this->getter($prototype, $part, static function () use ($page, $part): string {
                $url = Url::parse($page->url);
                return $url === null ? '' : UrlParts::read($url, $part);
            }, function (mixed $self, mixed $value) use ($page, $part): void {
                $url = $part === 'href' ? null : UrlParts::with(Url::parse($page->url), $part, $this->string($value));
                match (true) {
                    $part === 'href' => $this->go($value),
                    $url !== null && $url->toAsciiString() !== $page->url => $this->go($url->toAsciiString()),
                    default => null,
                };
            });
        }
        $this->method($prototype, 'assign', 1, fn(mixed $self, array $arguments) => $this->go($arguments[0] ?? null));
        $this->method($prototype, 'replace', 1, fn(mixed $self, array $arguments) => $this->go($arguments[0] ?? null, true));
        $this->method($prototype, 'reload', 0, fn() => $this->host->navigate(0));
        $this->method($prototype, 'toString', 0, static fn() => $location->get('href'));
        $location->define('ancestorOrigins', $this->engine->newArray());
    }

    private function installHistory(JsObject $global): void
    {
        $prototype = $this->interface('History');
        $history = $this->engine->newObject([], $prototype);
        $this->getter($global, 'history', static fn() => $history);
        $this->getter($prototype, 'length', fn() => $this->host->history->length());
        $this->getter($prototype, 'state', fn() => $this->host->history->state() ?? JsNull::Null);
        $restoration = 'auto';
        $this->getter($prototype, 'scrollRestoration', static function () use (&$restoration): string {
            return $restoration;
        }, function (mixed $self, mixed $value) use (&$restoration): void {
            $restoration = $this->string($value) === 'manual' ? 'manual' : 'auto';
        });
        foreach (['pushState' => false, 'replaceState' => true] as $name => $isReplacing) {
            $this->method($prototype, $name, 2, fn(mixed $self, array $arguments) => $this->changeState($arguments, $isReplacing));
        }
        $this->method($prototype, 'back', 0, fn() => $this->host->navigate(-1));
        $this->method($prototype, 'forward', 0, fn() => $this->host->navigate(1));
        $this->method($prototype, 'go', 0, fn(mixed $self, array $arguments) => $this->host->navigate($this->integer($arguments[0] ?? 0)));
    }

    private static function filePath(string $url): string
    {
        return explode('?', Address::withoutFragment($url), 2)[0];
    }

    private function changeState(array $arguments, bool $isReplacing): void
    {
        $page = $this->host->page;
        $reference = $arguments[2] ?? null;
        $url = $reference === null || $reference === JsNull::Null ? $page->url : Address::resolve($page->baseUrl, $this->string($reference));
        $canRewrite = match (true) {
            Address::isHttp($url) => Address::origin($url) === Address::origin($page->url),
            Address::isLocalFile($url) => self::filePath($url) === self::filePath($page->url),
            default => Address::withoutFragment($url) === Address::withoutFragment($page->url),
        };
        if (!$canRewrite) {
            $this->host->exceptions->throw('SecurityError', "A history state object with URL '$url' cannot be created in a document with origin '" . Address::origin($page->url) . "'.");
        }
        $state = $arguments[0] ?? JsNull::Null;
        $state = $state instanceof JsObject ? $this->engine->realm->global->get('structuredClone')->call(null, [$state]) : $state;
        $page->url = $url;
        $isReplacing ? $this->host->history->replace($url, $page, $state) : $this->host->history->push($url, $page, $state);
        $this->host->markAddressChanged();
    }
}
