<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Generator;
use Phpromium\Js\Runtime\JsCollection;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;

final class CollectionBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        foreach (['Map' => true, 'WeakMap' => true, 'Set' => false, 'WeakSet' => false] as $name => $isMap) {
            $prototype = $this->engine->newObject();
            $this->constructor($global, $name, 0, $prototype, fn(mixed $self, array $arguments, ?JsObject $newTarget) => $this->create($name, $isMap, $prototype, $arguments[0] ?? null, $this->requireNew($newTarget, $name)));
            $this->installCommon($prototype, $name);
            $isMap ? $this->installMap($prototype) : $this->installSet($prototype);
        }
        $prototype = $this->engine->newObject();
        $this->constructor($global, 'WeakRef', 1, $prototype, fn(mixed $self, array $arguments) => $this->engine->newObject(["\0#target" => $arguments[0] ?? null], $prototype));
        $this->method($prototype, 'deref', 0, static fn(JsObject $self) => $self->get("\0#target"));
    }

    private function create(string $name, bool $isMap, JsObject $prototype, mixed $source, JsObject $newTarget): JsCollection
    {
        $collection = new JsCollection($this->engine->prototypeFor($newTarget, $prototype), $name);
        if ($source === null || $source === JsNull::Null) {
            return $collection;
        }
        foreach ($this->engine->iteration->toList($source) as $item) {
            $isMap ? $collection->put($item->get(0), $item->get(1)) : $collection->put($item, $item);
        }

        return $collection;
    }

    private function installCommon(JsObject $prototype, string $name): void
    {
        $prototype->define(JsSymbol::TO_STRING_TAG, $name, JsObject::HIDDEN);
        $this->getter($prototype, 'size', static fn(JsCollection $self) => count($self->entries));
        $this->method($prototype, 'has', 1, static fn(JsCollection $self, array $arguments) => $self->contains($arguments[0] ?? null));
        $this->method($prototype, 'delete', 1, static fn(JsCollection $self, array $arguments) => $self->remove($arguments[0] ?? null));
        $this->method($prototype, 'clear', 0, static function (JsCollection $self): void {
            $self->entries = [];
        });
        $this->method($prototype, 'forEach', 1, function (JsCollection $self, array $arguments): void {
            $callback = $this->requireFunction($arguments[0] ?? null);
            foreach ($self->entries as [$key, $value]) {
                $callback->call($arguments[1] ?? null, [$value, $key, $self]);
            }
        });
    }

    private function installMap(JsObject $prototype): void
    {
        $this->method($prototype, 'get', 1, static fn(JsCollection $self, array $arguments) => $self->lookup($arguments[0] ?? null));
        $this->method($prototype, 'set', 2, static function (JsCollection $self, array $arguments): JsCollection {
            $self->put($arguments[0] ?? null, $arguments[1] ?? null);
            return $self;
        });
        $pair = fn(array $entry) => $this->engine->newArray($entry);
        $this->iteratorMethod($prototype, 'keys', static fn(array $entry) => $entry[0]);
        $this->iteratorMethod($prototype, 'values', static fn(array $entry) => $entry[1]);
        $this->iteratorMethod($prototype, 'entries', $pair);
        $prototype->define(JsSymbol::ITERATOR, $prototype->get('entries'), JsObject::HIDDEN);
    }

    private function installSet(JsObject $prototype): void
    {
        $this->method($prototype, 'add', 1, static function (JsCollection $self, array $arguments): JsCollection {
            $self->put($arguments[0] ?? null, $arguments[0] ?? null);
            return $self;
        });
        $this->iteratorMethod($prototype, 'keys', static fn(array $entry) => $entry[0]);
        $this->iteratorMethod($prototype, 'values', static fn(array $entry) => $entry[0]);
        $this->iteratorMethod($prototype, 'entries', fn(array $entry) => $this->engine->newArray($entry));
        $prototype->define(JsSymbol::ITERATOR, $prototype->get('values'), JsObject::HIDDEN);
    }

    private function iteratorMethod(JsObject $prototype, string $name, callable $project): void
    {
        $this->method($prototype, $name, 0, fn(JsCollection $self) => $this->iterator(self::iterate($self, $project)));
    }

    private static function iterate(JsCollection $collection, callable $project): Generator
    {
        foreach ($collection->entries as $entry) {
            yield $project($entry);
        }
    }
}
