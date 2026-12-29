<?php

declare(strict_types=1);

namespace Phpromium\Web\Storage;

use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Net\Url;
use Phpromium\Web\Bindings;

final class StorageBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $prototype = $this->interface('Storage');
        $this->getter($prototype, 'length', static fn(JsStorage $self) => count($self->area->items));
        $this->method($prototype, 'key', 1, fn(JsStorage $self, array $arguments) => self::keyAt($self->area, $this->integer($arguments[0] ?? 0)));
        $this->method($prototype, 'getItem', 1, fn(JsStorage $self, array $arguments) => self::nullable($self->area->items[$this->string($arguments[0] ?? null)] ?? null));
        $this->method($prototype, 'setItem', 2, fn(JsStorage $self, array $arguments) => $self->store($this->string($arguments[0] ?? null), $this->string($arguments[1] ?? null)));
        $this->method($prototype, 'removeItem', 1, fn(JsStorage $self, array $arguments) => $self->area->remove($this->string($arguments[0] ?? null)));
        $this->method($prototype, 'clear', 0, static fn(JsStorage $self) => $self->area->clear());
        $origin = Url::origin($this->host->page->url);
        foreach (['localStorage', 'sessionStorage'] as $name) {
            $storage = new JsStorage($prototype, $this->host->storage->open($name, $origin), $this->engine->conversions, $this->host->exceptions);
            $this->getter($global, $name, static fn() => $storage);
        }
    }

    private static function keyAt(StorageArea $area, int $index): string|JsNull
    {
        $key = array_keys($area->items)[$index] ?? null;

        return $key === null ? JsNull::Null : (string) $key;
    }
}
