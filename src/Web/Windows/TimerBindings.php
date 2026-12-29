<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;

final class TimerBindings extends Bindings
{
    private const IDLE_PERIOD = 0.05;
    private const IDLE_DELAY = 0.002;

    public function install(JsObject $global): void
    {
        foreach (['setTimeout' => false, 'setInterval' => true] as $name => $isRepeating) {
            $this->method($global, $name, 1, function (mixed $self, array $arguments) use ($global, $isRepeating): int {
                $callback = $arguments[0] ?? null;
                $function = $callback instanceof JsFunction ? $callback : $this->engine->createFunction([], $this->string($callback));
                $delay = $this->number($arguments[1] ?? 0);
                $parameters = array_slice($arguments, 2);
                return $this->host->tasks->schedule(static fn() => $function->call($global, $parameters), is_finite($delay) ? $delay / 1000 : 0, $isRepeating);
            });
        }
        $this->method($global, 'requestAnimationFrame', 1, fn(mixed $self, array $arguments) => $this->host->frames->request($this->requireFunction($arguments[0] ?? null)));
        $this->method($global, 'cancelAnimationFrame', 1, fn(mixed $self, array $arguments) => $this->host->frames->cancel($this->integer($arguments[0] ?? null)));
        $this->method($global, 'requestIdleCallback', 1, function (mixed $self, array $arguments): int {
            $callback = $this->requireFunction($arguments[0] ?? null);
            return $this->host->tasks->schedule(fn() => $callback->call(null, [$this->idleDeadline()]), self::IDLE_DELAY);
        });
        foreach (['clearTimeout', 'clearInterval', 'cancelIdleCallback'] as $name) {
            $this->method($global, $name, 1, fn(mixed $self, array $arguments) => $this->host->tasks->cancel($this->integer($arguments[0] ?? null)));
        }
        $this->method($global, 'reportError', 1, fn(mixed $self, array $arguments) => $this->engine->reportUnhandled($arguments[0] ?? null));
    }

    private function idleDeadline(): JsObject
    {
        $end = microtime(true) + self::IDLE_PERIOD;

        return $this->engine->newObject([
            'didTimeout' => false,
            'timeRemaining' => $this->engine->nativeFunction('timeRemaining', 0, static fn() => Conversions::normalize(round(max(0, $end - microtime(true)) * 1000, 1))),
        ]);
    }
}
