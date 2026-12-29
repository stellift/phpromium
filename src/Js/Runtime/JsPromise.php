<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Closure;
use Phpromium\Js\Engine;

final class JsPromise extends JsObject
{
    private const PENDING = 'pending';
    private const FULFILLED = 'fulfilled';
    private const REJECTED = 'rejected';

    private string $state = self::PENDING;
    private mixed $result = null;
    private bool $isHandled = false;
    /** @var list<array{Closure,Closure}> */
    private array $reactions = [];

    public function __construct(private readonly Engine $engine, ?JsObject $prototype = null)
    {
        parent::__construct($prototype ?? $engine->realm->promisePrototype);
    }

    public static function resolved(Engine $engine, mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }
        $promise = new self($engine);
        $promise->resolve($value);

        return $promise;
    }

    public function className(): string
    {
        return 'Promise';
    }

    public function resolve(mixed $value): void
    {
        if ($this->state !== self::PENDING) {
            return;
        }
        if ($value === $this) {
            $this->reject($this->engine->newError('TypeError', 'Chaining cycle detected for promise'));
        } elseif ($value instanceof self) {
            $value->subscribe($this->resolve(...), $this->reject(...));
        } elseif ($value instanceof JsObject && !$this->followThenable($value)) {
            $this->settle(self::FULFILLED, $value);
        } elseif (!$value instanceof JsObject) {
            $this->settle(self::FULFILLED, $value);
        }
    }

    public function reject(mixed $reason): void
    {
        if ($this->state !== self::PENDING) {
            return;
        }
        $this->settle(self::REJECTED, $reason);
        $this->engine->enqueueMicrotask(function () use ($reason): void {
            if (!$this->isHandled) {
                $this->engine->reportUnhandled($reason);
            }
        });
    }

    public function subscribe(Closure $onFulfilled, Closure $onRejected): void
    {
        $this->isHandled = true;
        $this->reactions[] = [$onFulfilled, $onRejected];
        if ($this->state !== self::PENDING) {
            $this->flush();
        }
    }

    public function then(mixed $onFulfilled, mixed $onRejected): self
    {
        $next = new self($this->engine, $this->prototype);
        $this->subscribe(
            $this->reaction($next, $onFulfilled, $next->resolve(...)),
            $this->reaction($next, $onRejected, $next->reject(...)),
        );

        return $next;
    }

    private function reaction(self $next, mixed $handler, Closure $fallback): Closure
    {
        if (!$handler instanceof JsFunction) {
            return $fallback;
        }

        return static function (mixed $value) use ($next, $handler): void {
            try {
                $next->resolve($handler->call(null, [$value]));
            } catch (JsThrow $thrown) {
                $next->reject($thrown->value);
            }
        };
    }

    private function followThenable(JsObject $value): bool
    {
        try {
            $then = $value->get('then');
        } catch (JsThrow $thrown) {
            $this->reject($thrown->value);
            return true;
        }
        if (!$then instanceof JsFunction) {
            return false;
        }
        $this->engine->enqueueMicrotask(function () use ($value, $then): void {
            $resolve = $this->engine->nativeFunction('resolve', 1, fn(mixed $self, array $arguments) => $this->resolve($arguments[0] ?? null));
            $reject = $this->engine->nativeFunction('reject', 1, fn(mixed $self, array $arguments) => $this->reject($arguments[0] ?? null));
            try {
                $then->call($value, [$resolve, $reject]);
            } catch (JsThrow $thrown) {
                $this->reject($thrown->value);
            }
        });

        return true;
    }

    private function settle(string $state, mixed $result): void
    {
        $this->state = $state;
        $this->result = $result;
        $this->flush();
    }

    private function flush(): void
    {
        $reactions = $this->reactions;
        $this->reactions = [];
        foreach ($reactions as [$onFulfilled, $onRejected]) {
            $reaction = $this->state === self::FULFILLED ? $onFulfilled : $onRejected;
            $this->engine->enqueueMicrotask(fn() => $reaction($this->result));
        }
    }

    public function describe(): string
    {
        return $this->state === self::PENDING ? '<pending>' : ($this->state === self::REJECTED ? '<rejected> ' : '') . Inspector::format($this->result);
    }
}
