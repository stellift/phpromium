<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Phpromium\Css\Viewport;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\FallbackObject;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Net\Url;
use Phpromium\Web\Bindings;

final class WindowBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $global->prototype = $window = $this->interface('Window', 'EventTarget');
        $window->prototype = new FallbackObject($window->prototype, (new NamedElements($this->host))->find(...));
        foreach (['window', 'self', 'top', 'parent', 'frames'] as $name) {
            $this->getter($global, $name, static fn() => $global, static fn(mixed $self, mixed $value) => $global->define($name, $value));
        }
        $this->installState($global);
        $this->installViewport($global);
        $this->installDialogs($global);
    }

    private function installState(JsObject $global): void
    {
        self::defineAll($global, [
            'name' => '', 'closed' => false, 'length' => 0, 'opener' => JsNull::Null, 'frameElement' => JsNull::Null, 'status' => '',
            'crossOriginIsolated' => false, 'isSecureContext' => !str_starts_with($this->host->page->url, 'http:'), 'devicePixelRatio' => 1,
            'external' => $this->engine->newObject(),
        ]);
        $this->getter($global, 'origin', fn() => Url::origin($this->host->page->url));
        $this->getter($global, 'event', fn() => $this->host->events->current);
        foreach (['locationbar', 'menubar', 'personalbar', 'scrollbars', 'statusbar', 'toolbar'] as $name) {
            $global->define($name, $this->engine->newObject(['visible' => true]));
        }
    }

    /** @param array<string,mixed> $values */
    private static function defineAll(JsObject $target, array $values): void
    {
        foreach ($values as $name => $value) {
            $target->define($name, $value);
        }
    }

    private function installViewport(JsObject $global): void
    {
        $values = [
            'innerWidth' => static fn() => (int) Viewport::$width, 'outerWidth' => static fn() => (int) Viewport::$width,
            'innerHeight' => static fn() => (int) Viewport::$height, 'outerHeight' => static fn() => (int) Viewport::$height,
            'scrollY' => fn() => Conversions::normalize($this->host->scroll), 'pageYOffset' => fn() => Conversions::normalize($this->host->scroll),
            'scrollX' => static fn() => 0, 'pageXOffset' => static fn() => 0,
            'screenX' => static fn() => 0, 'screenY' => static fn() => 0, 'screenLeft' => static fn() => 0, 'screenTop' => static fn() => 0,
        ];
        foreach ($values as $name => $read) {
            $this->getter($global, $name, $read, static fn(mixed $self, mixed $value) => $global->define($name, $value));
        }
        foreach (['scrollTo' => false, 'scroll' => false, 'scrollBy' => true] as $name => $isRelative) {
            $this->method($global, $name, 2, fn(mixed $self, array $arguments) => $this->host->scrollWindow($arguments, $isRelative));
        }
    }

    private function installDialogs(JsObject $global): void
    {
        foreach (['alert' => null, 'confirm' => false, 'prompt' => JsNull::Null] as $name => $result) {
            $this->method($global, $name, 1, function (mixed $self, array $arguments) use ($name, $result): mixed {
                $this->engine->log($name, $this->string($arguments[0] ?? ''));
                return $result;
            });
        }
        $this->method($global, 'open', 0, function (mixed $self, array $arguments): JsNull {
            if (($arguments[0] ?? null) !== null && $this->host->hasUserActivation) {
                $this->host->navigate(Url::resolve($this->host->page->baseUrl, $this->string($arguments[0])));
            }
            return JsNull::Null;
        });
        foreach (['focus', 'blur', 'print', 'stop', 'close', 'moveTo', 'moveBy', 'resizeTo', 'resizeBy', 'captureEvents', 'releaseEvents'] as $name) {
            $global->define($name, new NativeFunction($this->engine, $name, 0, static fn() => null));
        }
    }
}
