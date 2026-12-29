<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\JsWeakCollection;
use Phpromium\Js\Runtime\JsWeakRef;

final class WeakBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $this->installCollection($global, 'WeakMap', function (JsObject $prototype): void {
            $this->method($prototype, 'get', 1, fn(JsWeakCollection $self, array $arguments) => $this->contains($self, $arguments[0] ?? null) ? $self->entries[$arguments[0]][0] : null);
            $this->method($prototype, 'set', 2, function (JsWeakCollection $self, array $arguments): JsWeakCollection {
                $self->entries[$this->requireKey($arguments[0] ?? null, 'weak map key')] = [$arguments[1] ?? null];
                return $self;
            });
        });
        $this->installCollection($global, 'WeakSet', function (JsObject $prototype): void {
            $this->method($prototype, 'add', 1, function (JsWeakCollection $self, array $arguments): JsWeakCollection {
                $self->entries[$this->requireKey($arguments[0] ?? null, 'weak set value')] = [true];
                return $self;
            });
        });
        $this->installReference($global);
        $this->installRegistry($global);
    }

    private function installCollection(JsObject $global, string $name, callable $extend): void
    {
        $prototype = $this->engine->newObject();
        $this->constructor($global, $name, 0, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($name, $prototype): JsWeakCollection {
            $collection = new JsWeakCollection($this->engine->prototypeFor($this->requireNew($newTarget, $name), $prototype), $name);
            $source = $arguments[0] ?? null;
            foreach ($source === null || $source === JsNull::Null ? [] : $this->engine->iteration->toList($source) as $item) {
                $name === 'WeakMap' ? $collection->get('set')->call($collection, [$item->get(0), $item->get(1)]) : $collection->get('add')->call($collection, [$item]);
            }
            return $collection;
        });
        $prototype->define(JsSymbol::TO_STRING_TAG, $name, JsObject::HIDDEN | JsObject::READ_ONLY);
        $this->method($prototype, 'has', 1, fn(JsWeakCollection $self, array $arguments) => $this->contains($self, $arguments[0] ?? null));
        $this->method($prototype, 'delete', 1, function (JsWeakCollection $self, array $arguments): bool {
            $existed = $this->contains($self, $arguments[0] ?? null);
            if ($existed) {
                unset($self->entries[$arguments[0]]);
            }
            return $existed;
        });
        $extend($prototype);
    }

    private function contains(JsWeakCollection $collection, mixed $key): bool
    {
        return is_object($key) && isset($collection->entries[$key]);
    }

    private function requireKey(mixed $value, string $role): object
    {
        return $value instanceof JsObject || $value instanceof JsSymbol ? $value : $this->fail('TypeError', "Invalid value used as $role: " . Inspector::summary($value));
    }

    private function installReference(JsObject $global): void
    {
        $prototype = $this->engine->newObject();
        $this->constructor($global, 'WeakRef', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): JsWeakRef {
            $target = $this->requireKey($arguments[0] ?? null, 'WeakRef target');
            $this->engine->enqueueMicrotask(static fn() => $target);
            return new JsWeakRef($this->engine->prototypeFor($this->requireNew($newTarget, 'WeakRef'), $prototype), $target);
        });
        $this->method($prototype, 'deref', 0, static fn(JsWeakRef $self) => $self->target());
        $prototype->define(JsSymbol::TO_STRING_TAG, 'WeakRef', JsObject::HIDDEN | JsObject::READ_ONLY);
    }

    private function installRegistry(JsObject $global): void
    {
        $prototype = $this->engine->newObject();
        $this->constructor($global, 'FinalizationRegistry', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): JsObject {
            $this->requireFunction($arguments[0] ?? null);
            return $this->engine->newObject([], $this->engine->prototypeFor($this->requireNew($newTarget, 'FinalizationRegistry'), $prototype));
        });
        $this->method($prototype, 'register', 2, fn(mixed $self, array $arguments) => $this->requireKey($arguments[0] ?? null, 'FinalizationRegistry target') === null ? null : null);
        $this->method($prototype, 'unregister', 1, static fn() => false);
        $prototype->define(JsSymbol::TO_STRING_TAG, 'FinalizationRegistry', JsObject::HIDDEN | JsObject::READ_ONLY);
    }
}
