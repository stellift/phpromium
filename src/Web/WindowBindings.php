<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Css\MediaQuery;
use Phpromium\Css\Viewport;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Net\Url;
use RuntimeException;

final class WindowBindings extends Bindings
{
    private const FRAME_INTERVAL = 0.016;

    public function install(JsObject $global): void
    {
        foreach (['window', 'self', 'top', 'parent', 'frames'] as $name) {
            $global->define($name, $global);
        }
        $this->installTimers($global);
        $this->installLocation($global);
        $this->installViewport($global);
        $this->installPrelude($global);
    }

    private function installTimers(JsObject $global): void
    {
        foreach (['setTimeout' => false, 'setInterval' => true] as $name => $isRepeating) {
            $this->method($global, $name, 2, function (mixed $self, array $arguments) use ($isRepeating): int {
                $callback = $arguments[0] ?? null;
                $function = $callback instanceof JsFunction ? $callback : $this->engine->createFunction([], $this->string($callback));
                $delay = $this->number($arguments[1] ?? 0);
                $parameters = array_slice($arguments, 2);
                return $this->host->tasks->schedule(static fn() => $function->call(null, $parameters), is_finite($delay) ? $delay / 1000 : 0, $isRepeating);
            });
        }
        $this->method($global, 'requestAnimationFrame', 1, function (mixed $self, array $arguments): int {
            $callback = $this->requireFunction($arguments[0] ?? null);
            return $this->host->tasks->schedule(fn() => $callback->call(null, [$this->engine->realm->global->get('performance')->get('now')->call(null, [])]), self::FRAME_INTERVAL);
        });
        $this->method($global, 'requestIdleCallback', 1, function (mixed $self, array $arguments): int {
            $callback = $this->requireFunction($arguments[0] ?? null);
            $deadline = $this->engine->newObject(['didTimeout' => false, 'timeRemaining' => $this->engine->nativeFunction('timeRemaining', 0, static fn() => 50)]);
            return $this->host->tasks->schedule(static fn() => $callback->call(null, [$deadline]), 0);
        });
        foreach (['clearTimeout', 'clearInterval', 'cancelAnimationFrame', 'cancelIdleCallback'] as $name) {
            $this->method($global, $name, 1, fn(mixed $self, array $arguments) => $this->host->tasks->cancel($this->integer($arguments[0] ?? null)));
        }
    }

    private function installLocation(JsObject $global): void
    {
        $location = $this->engine->newObject();
        $page = $this->host->page;
        $navigate = fn(mixed $value) => $this->host->navigate(Url::resolve($page->baseUrl, $this->string($value)));
        $this->getter($global, 'location', static fn() => $location, static fn(mixed $self, mixed $value) => $navigate($value));
        $this->getter($location, 'href', static fn() => $page->url, static fn(mixed $self, mixed $value) => $navigate($value));
        $this->getter($location, 'origin', static fn() => Url::origin($page->url));
        $this->getter($location, 'protocol', static fn() => parse_url($page->url, PHP_URL_SCHEME) . ':');
        $this->getter($location, 'hostname', static fn() => (string) parse_url($page->url, PHP_URL_HOST));
        $this->getter($location, 'port', static fn() => (string) parse_url($page->url, PHP_URL_PORT));
        $this->getter($location, 'host', static fn() => preg_replace('~^\w+://~', '', Url::origin($page->url)));
        $this->getter($location, 'pathname', static fn() => parse_url($page->url, PHP_URL_PATH) ?: '/');
        $this->getter($location, 'search', static fn() => ($query = (string) parse_url($page->url, PHP_URL_QUERY)) === '' ? '' : "?$query");
        $this->getter($location, 'hash', static fn() => ($fragment = Url::fragment($page->url)) === '' ? '' : "#$fragment", static fn(mixed $self, mixed $value) => $navigate('#' . ltrim((string) $value, '#')));
        $this->method($location, 'assign', 1, static fn(mixed $self, array $arguments) => $navigate($arguments[0] ?? null));
        $this->method($location, 'replace', 1, static fn(mixed $self, array $arguments) => $navigate($arguments[0] ?? null));
        $this->method($location, 'reload', 0, fn() => $this->host->navigate(0));
        $this->method($location, 'toString', 0, static fn() => $page->url);
    }

    private function installViewport(JsObject $global): void
    {
        foreach (['innerWidth', 'outerWidth'] as $name) {
            $this->getter($global, $name, static fn() => (int) Viewport::$width);
        }
        foreach (['innerHeight', 'outerHeight'] as $name) {
            $this->getter($global, $name, static fn() => (int) Viewport::$height);
        }
        foreach (['scrollY', 'pageYOffset'] as $name) {
            $this->getter($global, $name, fn() => Conversions::normalize($this->host->scroll));
        }
        $this->constants($global, ['scrollX' => 0, 'pageXOffset' => 0, 'devicePixelRatio' => 1]);
        foreach (['scrollTo' => false, 'scroll' => false, 'scrollBy' => true] as $name => $isRelative) {
            $this->method($global, $name, 2, function (mixed $self, array $arguments) use ($isRelative): void {
                $first = $arguments[0] ?? null;
                $position = $this->number($first instanceof JsObject ? $first->get('top') ?? 0 : $arguments[1] ?? 0);
                $this->host->requestScroll($position + ($isRelative ? $this->host->scroll : 0));
            });
        }
        foreach (['alert', 'confirm', 'prompt'] as $name) {
            $this->method($global, $name, 1, fn(mixed $self, array $arguments) => $this->engine->log($name, $this->string($arguments[0] ?? '')));
        }
    }

    private function installPrelude(JsObject $global): void
    {
        $fetcher = new ScriptFetcher($this->host);
        $native = $this->engine->newObject();
        $this->method($native, 'request', 1, $fetcher->request(...));
        $this->method($native, 'matchesMedia', 1, fn(mixed $self, array $arguments) => MediaQuery::matches($this->string($arguments[0] ?? null)));
        $this->method($native, 'resolveUrl', 2, fn(mixed $self, array $arguments) => Url::resolve(($arguments[1] ?? null) === null ? $this->host->page->baseUrl : $this->string($arguments[1]), $this->string($arguments[0] ?? null)));
        $this->method($native, 'pushState', 2, $this->pushState(...));
        $this->method($native, 'travel', 1, fn(mixed $self, array $arguments) => $this->host->navigate($this->integer($arguments[0] ?? null)));
        $source = file_get_contents(__DIR__ . '/prelude.js');
        if ($source === false) {
            throw new RuntimeException('prelude.js not found');
        }
        $this->engine->createFunction(['native', 'window'], $source)->call(null, [$native, $global]);
    }

    private function pushState(mixed $self, array $arguments): void
    {
        $page = $this->host->page;
        $url = Url::resolve($page->baseUrl, $this->string($arguments[0] ?? ''));
        if (Url::origin($url) !== Url::origin($page->url) || (!Url::isHttp($url) && Url::withoutFragment($url) !== Url::withoutFragment($page->url))) {
            $this->fail('Error', 'A history state object with a different origin cannot be created');
        }
        $page->url = $url;
        ($arguments[1] ?? false) === true ? $this->host->history->replace($url) : $this->host->history->push($url);
        $this->host->markChanged();
    }
}
