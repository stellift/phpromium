<?php

declare(strict_types=1);

namespace Phpromium\Net;

use Fiber;
use RuntimeException;

final class ParallelFetcher
{
    private readonly HttpClient $client;
    /** @var array<string,Fiber> */
    private array $fibers = [];
    /** @var array<string,SocketWait> */
    private array $waits = [];
    /** @var array<string,Response|RuntimeException> */
    private array $results = [];

    public function __construct(HttpClient $client)
    {
        $this->client = $client->cooperative();
    }

    public function start(string $key, Request $request): void
    {
        $this->fibers[$key] = new Fiber(fn() => $this->client->fetch($request));
        $this->advance($key);
    }

    public function activeCount(): int
    {
        return count($this->fibers);
    }

    /** @return array<string,Response|RuntimeException> */
    public function poll(float $timeout): array
    {
        if ($this->results === [] && $this->waits !== []) {
            foreach ($this->readyKeys($timeout) as $key) {
                $this->advance($key);
            }
        }
        $results = $this->results;
        $this->results = [];

        return $results;
    }

    private function advance(string $key): void
    {
        $fiber = $this->fibers[$key];
        try {
            $wait = $fiber->isStarted() ? $fiber->resume() : $fiber->start();
            if (!$fiber->isTerminated()) {
                $this->waits[$key] = $wait;

                return;
            }
            $this->results[$key] = $fiber->getReturn();
        } catch (RuntimeException $error) {
            $this->results[$key] = $error;
        }
        unset($this->fibers[$key], $this->waits[$key]);
    }

    /** @return list<string> */
    private function readyKeys(float $timeout): array
    {
        $readable = $writable = [];
        foreach ($this->waits as $key => $wait) {
            if ($wait->isWriting) {
                $writable[$key] = $wait->socket;
            } else {
                $readable[$key] = $wait->socket;
            }
        }
        $except = null;
        if (@stream_select($readable, $writable, $except, (int) $timeout, (int) (fmod($timeout, 1) * 1e6)) === false) {
            $readable = $writable = [];
        }
        $now = microtime(true);
        $expired = array_filter($this->waits, static fn(SocketWait $wait) => $now >= $wait->deadline);

        return array_map(strval(...), array_keys($readable + $writable + $expired));
    }
}
