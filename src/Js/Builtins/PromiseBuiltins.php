<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\JsThrow;

final class PromiseBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->promisePrototype;
        $promise = $this->constructor($global, 'Promise', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): JsPromise {
            $created = new JsPromise($this->engine, $this->engine->prototypeFor($this->requireNew($newTarget, 'Promise'), $prototype));
            $this->start($created, $this->requireFunction($arguments[0] ?? null));
            return $created;
        });
        $this->method($prototype, 'then', 2, static fn(JsPromise $self, array $arguments) => $self->then($arguments[0] ?? null, $arguments[1] ?? null));
        $this->method($prototype, 'catch', 1, fn(JsObject $self, array $arguments) => $this->engine->call($self->get('then'), $self, [null, $arguments[0] ?? null], 'then'));
        $this->method($prototype, 'finally', 1, fn(JsPromise $self, array $arguments) => $this->finally($self, $this->requireFunction($arguments[0] ?? null)));
        $this->method($promise, 'resolve', 1, function (mixed $self, array $arguments): JsPromise {
            $value = $arguments[0] ?? null;
            if ($value instanceof JsPromise && $value->get('constructor') === $self) {
                return $value;
            }
            $resolved = $this->createFrom($self);
            $resolved->resolve($value);
            return $resolved;
        });
        $this->method($promise, 'try', 1, function (mixed $self, array $arguments): JsPromise {
            $created = $this->createFrom($self);
            try {
                $created->resolve($this->requireFunction(array_shift($arguments))->call(null, $arguments));
            } catch (JsThrow $thrown) {
                $created->reject($thrown->value);
            }
            return $created;
        });
        $this->method($promise, 'reject', 1, function (mixed $self, array $arguments): JsPromise {
            $rejected = $this->createFrom($self);
            $rejected->reject($arguments[0] ?? null);
            return $rejected;
        });
        $this->method($promise, 'withResolvers', 0, function (mixed $self): JsObject {
            $created = $this->createFrom($self);
            return $this->engine->newObject(['promise' => $created] + $this->capabilities($created));
        });
        $this->installCombinators($promise);
        $this->species($promise);
        $prototype->define(JsSymbol::TO_STRING_TAG, 'Promise', JsObject::HIDDEN | JsObject::READ_ONLY);
    }

    private function createFrom(mixed $constructor): JsPromise
    {
        return new JsPromise($this->engine, $this->engine->prototypeFor($constructor instanceof JsObject ? $constructor : null, $this->engine->realm->promisePrototype));
    }

    /** @return array{resolve:JsFunction,reject:JsFunction} */
    private function capabilities(JsPromise $promise): array
    {
        return [
            'resolve' => $this->engine->nativeFunction('resolve', 1, static fn(mixed $self, array $arguments) => $promise->resolve($arguments[0] ?? null)),
            'reject' => $this->engine->nativeFunction('reject', 1, static fn(mixed $self, array $arguments) => $promise->reject($arguments[0] ?? null)),
        ];
    }

    private function start(JsPromise $promise, JsFunction $executor): void
    {
        try {
            $executor->call(null, array_values($this->capabilities($promise)));
        } catch (JsThrow $thrown) {
            $promise->reject($thrown->value);
        }
    }

    private function finally(JsPromise $promise, JsFunction $callback): JsPromise
    {
        $next = new JsPromise($this->engine, $promise->prototype);
        $settle = function (callable $finish) use ($next, $callback): void {
            try {
                JsPromise::resolved($this->engine, $callback->call(null, []))->subscribe(static fn() => $finish(), $next->reject(...));
            } catch (JsThrow $thrown) {
                $next->reject($thrown->value);
            }
        };
        $promise->subscribe(
            static fn(mixed $value) => $settle(static fn() => $next->resolve($value)),
            static fn(mixed $reason) => $settle(static fn() => $next->reject($reason)),
        );

        return $next;
    }

    private function installCombinators(JsObject $promise): void
    {
        $engine = $this->engine;
        $this->method($promise, 'all', 1, fn(mixed $self, array $arguments) => $this->combine(
            $self,
            $arguments[0] ?? null,
            static fn(JsPromise $result, callable $collect) => [$collect, $result->reject(...)],
            static fn(JsPromise $result, array $values) => $result->resolve($engine->newArray($values)),
        ));
        $this->method($promise, 'allSettled', 1, fn(mixed $self, array $arguments) => $this->combine(
            $self,
            $arguments[0] ?? null,
            static fn(JsPromise $result, callable $collect) => [
                static fn(mixed $value) => $collect($engine->newObject(['status' => 'fulfilled', 'value' => $value])),
                static fn(mixed $reason) => $collect($engine->newObject(['status' => 'rejected', 'reason' => $reason])),
            ],
            static fn(JsPromise $result, array $values) => $result->resolve($engine->newArray($values)),
        ));
        $this->method($promise, 'any', 1, fn(mixed $self, array $arguments) => $this->combine(
            $self,
            $arguments[0] ?? null,
            static fn(JsPromise $result, callable $collect) => [$result->resolve(...), $collect],
            static function (JsPromise $result, array $reasons) use ($engine): void {
                $error = $engine->newError('AggregateError', 'All promises were rejected');
                $error->define('errors', $engine->newArray($reasons), JsObject::HIDDEN);
                $result->reject($error);
            },
        ));
        $this->method($promise, 'race', 1, fn(mixed $self, array $arguments) => $this->combine(
            $self,
            $arguments[0] ?? null,
            static fn(JsPromise $result) => [$result->resolve(...), $result->reject(...)],
            static fn() => null,
        ));
    }

    private function combine(mixed $constructor, mixed $iterable, callable $reactions, callable $finish): JsPromise
    {
        $result = $this->createFrom($constructor);
        $promises = $this->engine->iteration->toList($iterable);
        $collected = $promises === [] ? [] : array_fill(0, count($promises), null);
        $remaining = count($promises);
        if ($remaining === 0) {
            $finish($result, []);
        }
        foreach ($promises as $index => $item) {
            $collect = static function (mixed $value) use (&$collected, &$remaining, $index, $result, $finish): void {
                $collected[$index] = $value;
                if (--$remaining === 0) {
                    $finish($result, $collected);
                }
            };
            [$onFulfilled, $onRejected] = $reactions($result, $collect);
            JsPromise::resolved($this->engine, $item)->subscribe($onFulfilled(...), $onRejected(...));
        }

        return $result;
    }
}
