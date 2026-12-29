<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsFunctionProxy;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsProxy;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Js\Runtime\ProxyObject;

final class ReflectBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $this->installReflect($global);
        $this->installProxy($global);
    }

    private function installReflect(JsObject $global): void
    {
        $engine = $this->engine;
        $reflect = $engine->newObject();
        $global->define('Reflect', $reflect, JsObject::HIDDEN);
        $reflect->define(JsSymbol::TO_STRING_TAG, 'Reflect', JsObject::HIDDEN | JsObject::READ_ONLY);
        $key = static fn(array $arguments) => $engine->conversions->toPropertyKey($arguments[1] ?? null);
        $this->operation($reflect, 'get', 2, static fn(JsObject $target, array $arguments) => $target->get($key($arguments), $arguments[2] ?? $target));
        $this->operation($reflect, 'set', 3, static fn(JsObject $target, array $arguments) => ($arguments[3] ?? $target) === $target
            ? $target->set($key($arguments), $arguments[2] ?? null)
            : $target->setFor($key($arguments), $arguments[2] ?? null, $arguments[3]));
        $this->operation($reflect, 'has', 2, static fn(JsObject $target, array $arguments) => $target->has($key($arguments)));
        $this->operation($reflect, 'deleteProperty', 2, static fn(JsObject $target, array $arguments) => $target->delete($key($arguments)));
        $this->operation($reflect, 'ownKeys', 1, static fn(JsObject $target) => $engine->newArray([...ObjectBuiltins::ownNames($target), ...ObjectBuiltins::ownSymbols($target)]));
        $this->operation($reflect, 'getPrototypeOf', 1, static fn(JsObject $target) => $target->getPrototype() ?? JsNull::Null);
        $this->operation($reflect, 'setPrototypeOf', 2, static fn(JsObject $target, array $arguments) => $target->setPrototype($arguments[1] instanceof JsObject ? $arguments[1] : null));
        $this->operation($reflect, 'isExtensible', 1, static fn(JsObject $target) => $target->isExtensible());
        $this->operation($reflect, 'preventExtensions', 1, static fn(JsObject $target) => $target->preventExtensions());
        $this->operation($reflect, 'getOwnPropertyDescriptor', 2, static fn(JsObject $target, array $arguments) => $engine->descriptors->describe($target, $key($arguments)));
        $this->operation($reflect, 'defineProperty', 3, static fn(JsObject $target, array $arguments) => $engine->descriptors->define($target, $key($arguments), $arguments[2]));
        $this->method($reflect, 'apply', 3, fn(mixed $self, array $arguments) => $this->requireFunction($arguments[0] ?? null)->call($arguments[1] ?? null, ArrayBuiltins::listFrom($engine, $arguments[2] ?? null)));
        $this->method($reflect, 'construct', 2, function (mixed $self, array $arguments) use ($engine): JsObject {
            [$target, $newTarget] = [$arguments[0] ?? null, $arguments[2] ?? $arguments[0] ?? null];
            foreach ([$target, $newTarget] as $constructor) {
                if (!$constructor instanceof JsFunction || !$constructor->isConstructor()) {
                    $this->fail('TypeError', Inspector::summary($constructor) . ' is not a constructor');
                }
            }
            return $target->construct(ArrayBuiltins::listFrom($engine, $arguments[1] ?? null), $newTarget);
        });
    }

    private function operation(JsObject $reflect, string $name, int $arity, callable $body): void
    {
        $this->method($reflect, $name, $arity, function (mixed $self, array $arguments) use ($name, $body): mixed {
            if (!($arguments[0] ?? null) instanceof JsObject) {
                $this->fail('TypeError', "Reflect.$name called on non-object");
            }
            return $body($arguments[0], $arguments);
        });
    }

    private function installProxy(JsObject $global): void
    {
        $proxy = new NativeFunction($this->engine, 'Proxy', 2, function (mixed $self, array $arguments, ?JsObject $newTarget): JsObject {
            $this->requireNew($newTarget, 'Proxy');
            return $this->createProxy($arguments);
        }, true);
        $global->define('Proxy', $proxy, JsObject::HIDDEN);
        $this->method($proxy, 'revocable', 2, function (mixed $self, array $arguments): JsObject {
            $created = $this->createProxy($arguments);
            return $this->engine->newObject(['proxy' => $created, 'revoke' => $this->engine->nativeFunction('', 0, static fn() => $created->revoke())]);
        });
    }

    private function createProxy(array $arguments): JsObject&ProxyObject
    {
        [$target, $handler] = $arguments + [null, null];
        if (!$target instanceof JsObject || !$handler instanceof JsObject) {
            $this->fail('TypeError', 'Cannot create proxy with a non-object as target or handler');
        }

        return $target instanceof JsFunction ? new JsFunctionProxy($this->engine, $target, $handler) : new JsProxy($this->engine, $target, $handler);
    }
}
