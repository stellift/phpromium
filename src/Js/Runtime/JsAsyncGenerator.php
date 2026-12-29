<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Closure;
use Fiber;
use Phpromium\Js\Engine;

final class JsAsyncGenerator extends JsObject
{
    private ?Fiber $fiber;
    /** @var list<array{string,mixed,JsPromise}> */
    private array $requests = [];
    private bool $isRunning = false;

    /** @param Closure(): mixed $body */
    public function __construct(private readonly Engine $engine, ?JsObject $prototype, Closure $body)
    {
        parent::__construct($prototype);
        $this->fiber = new Fiber($body);
    }

    public function className(): string
    {
        return 'AsyncGenerator';
    }

    public function request(string $mode, mixed $value): JsPromise
    {
        $promise = new JsPromise($this->engine);
        $this->requests[] = [$mode, $value, $promise];
        $this->run();

        return $promise;
    }

    private function run(): void
    {
        while (!$this->isRunning && $this->requests !== []) {
            [$mode, $value] = $this->requests[0];
            if ($this->fiber !== null && !$this->fiber->isStarted() && $mode !== JsGenerator::NEXT) {
                $this->fiber = null;
            }
            $this->isRunning = true;
            if ($this->fiber === null) {
                $this->answerCompleted($mode, $value);
            } else {
                $this->step($this->fiber, static fn(Fiber $fiber) => $fiber->isStarted() ? $fiber->resume([$mode, $value]) : $fiber->start());
            }
        }
    }

    private function answerCompleted(string $mode, mixed $value): void
    {
        if ($mode === JsGenerator::RETURN) {
            JsPromise::resolved($this->engine, $value)->subscribe(
                fn(mixed $result) => $this->finish(static fn(JsPromise $promise, Engine $engine) => $promise->resolve($engine->iteration->result($result, true))),
                fn(mixed $reason) => $this->finish(static fn(JsPromise $promise) => $promise->reject($reason)),
            );
            return;
        }
        $this->settle($mode === JsGenerator::THROW
            ? static fn(JsPromise $promise) => $promise->reject($value)
            : static fn(JsPromise $promise, Engine $engine) => $promise->resolve($engine->iteration->result(null, true)));
    }

    /** @param Closure(Fiber): mixed $advance */
    private function step(Fiber $fiber, Closure $advance): void
    {
        $depth = $this->engine->depth;
        try {
            $suspended = $advance($fiber);
        } catch (JsThrow $thrown) {
            $this->complete(static fn(JsPromise $promise) => $promise->reject($thrown->value));
            return;
        } catch (GeneratorReturn $return) {
            $this->complete(static fn(JsPromise $promise, Engine $engine) => $promise->resolve($engine->iteration->result($return->value, true)));
            return;
        } finally {
            $this->engine->depth = $depth;
        }
        if ($fiber->isTerminated()) {
            $this->complete(static fn(JsPromise $promise, Engine $engine) => $promise->resolve($engine->iteration->result($fiber->getReturn(), true)));
        } elseif ($suspended instanceof AsyncYield) {
            $this->settle(static fn(JsPromise $promise, Engine $engine) => $promise->resolve($engine->iteration->result($suspended->value, false)));
        } else {
            JsPromise::resolved($this->engine, $suspended)->subscribe(
                fn(mixed $value) => $this->continue($fiber, JsGenerator::NEXT, $value),
                fn(mixed $reason) => $this->continue($fiber, JsGenerator::THROW, $reason),
            );
        }
    }

    private function continue(Fiber $fiber, string $mode, mixed $value): void
    {
        $this->step($fiber, static fn(Fiber $fiber) => $fiber->resume([$mode, $value]));
        $this->run();
    }

    private function complete(Closure $answer): void
    {
        $this->fiber = null;
        $this->settle($answer);
    }

    private function finish(Closure $answer): void
    {
        $this->settle($answer);
        $this->run();
    }

    private function settle(Closure $answer): void
    {
        [, , $promise] = array_shift($this->requests);
        $this->isRunning = false;
        $answer($promise, $this->engine);
    }
}
