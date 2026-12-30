<?php

declare(strict_types=1);

namespace Phpromium\Net;

use Closure;

final class Transfer
{
    public ?Response $response = null;
    public ?NetworkException $error = null;
    public int $redirects = 0;
    public ?string $preparation = null;
    /** @var list<Closure(Transfer): void> */
    private array $listeners = [];

    public function __construct(public readonly Request $request) {}

    public function isDone(): bool
    {
        return $this->response !== null || $this->error !== null;
    }

    public function hasSucceeded(): bool
    {
        return $this->response !== null && $this->response->status < 400;
    }

    /** @param Closure(Transfer): void $listener */
    public function whenDone(Closure $listener): void
    {
        if ($this->isDone()) {
            $listener($this);
        } else {
            $this->listeners[] = $listener;
        }
    }

    public function succeed(Response $response): void
    {
        $this->response = $response;
        $this->notify();
    }

    public function fail(NetworkException $error): void
    {
        $this->error = $error;
        $this->notify();
    }

    private function notify(): void
    {
        [$listeners, $this->listeners] = [$this->listeners, []];
        foreach ($listeners as $listener) {
            $listener($this);
        }
    }

    public function result(): Response
    {
        return $this->response ?? throw $this->error ?? new NetworkException('Request is still in progress');
    }
}
