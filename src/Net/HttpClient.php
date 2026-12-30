<?php

declare(strict_types=1);

namespace Phpromium\Net;

use Closure;

final class HttpClient
{
    private const MAX_REDIRECTS = 10;
    private const MAX_CONNECTIONS_PER_ORIGIN = 6;
    private const POLL_INTERVAL = 0.05;

    /** @var array<int,array{Transfer,Exchange}> */
    private array $active = [];
    /** @var array<string,list<Socket>> */
    private array $idle = [];

    /** @var array<int,array{resource,Closure(): void}> */
    private array $watched = [];

    /** @var ?Closure(): void */
    public ?Closure $onWait = null;

    public function __construct(public readonly CookieJar $cookies = new CookieJar(), private readonly bool $isService = false) {}

    public function fetch(Request $request): Response
    {
        return $this->wait($this->start($request));
    }

    public function wait(Transfer $transfer): Response
    {
        $this->finish($transfer);

        return $transfer->result();
    }

    public function finish(Transfer $transfer): void
    {
        while (!$transfer->isDone()) {
            $this->onWait === null || ($this->onWait)();
            $this->poll(self::POLL_INTERVAL);
        }
    }

    public function start(Request $request): Transfer
    {
        $transfer = new Transfer($request);
        try {
            $local = self::loadLocally($request->url);
            match (true) {
                $local !== null => $transfer->succeed($local),
                !$this->isService && NetworkProcess::shared()?->fetch($transfer, $this) === true => null,
                default => $this->exchange($transfer),
            };
        } catch (NetworkException $error) {
            $transfer->fail($error);
        }

        return $transfer;
    }

    public function restart(Transfer $transfer): void
    {
        try {
            $this->exchange($transfer);
        } catch (NetworkException $error) {
            $transfer->fail($error);
        }
    }

    /**
     * @param resource $stream
     * @param Closure(): void $listener runs while the client polls and the stream has something to read
     */
    public function watch($stream, Closure $listener): void
    {
        $this->watched[(int) $stream] = [$stream, $listener];
    }

    /** @param resource $stream */
    public function unwatch($stream): void
    {
        unset($this->watched[(int) $stream]);
    }

    private function exchange(Transfer $transfer): void
    {
        $this->active[spl_object_id($transfer)] = [$transfer, new Exchange($transfer->request, $this->cookies)];
        $this->openWaiting();
    }

    public function cancel(Transfer $transfer): void
    {
        $entry = $this->active[spl_object_id($transfer)] ?? null;
        unset($this->active[spl_object_id($transfer)]);
        $entry === null ? NetworkProcess::shared()?->forget($transfer) : $this->recycle($entry[1]);
    }

    public function isActive(): bool
    {
        return $this->active !== [] || $this->watched !== [];
    }

    public function isExchanging(): bool
    {
        return $this->active !== [];
    }

    private function openWaiting(): void
    {
        $counts = [];
        foreach ($this->active as [, $exchange]) {
            $counts[$exchange->origin] = ($counts[$exchange->origin] ?? 0) + ($exchange->hasStarted() ? 1 : 0);
        }
        foreach ($this->active as $id => [$transfer, $exchange]) {
            if ($exchange->hasStarted() || $counts[$exchange->origin] >= self::MAX_CONNECTIONS_PER_ORIGIN) {
                continue;
            }
            $counts[$exchange->origin]++;
            try {
                $exchange->open($this->takeIdle($exchange->origin));
            } catch (NetworkException $error) {
                unset($this->active[$id]);
                $transfer->fail($error);
            }
        }
    }

    private function takeIdle(string $origin): ?Socket
    {
        while (($this->idle[$origin] ?? []) !== []) {
            $socket = array_pop($this->idle[$origin]);
            if (!$socket->isClosed()) {
                return $socket;
            }
            $socket->close();
        }

        return null;
    }

    public function poll(float $wait): void
    {
        $read = $write = [];
        foreach ($this->active as $id => [, $exchange]) {
            if (!$exchange->hasStarted()) {
                continue;
            }
            if ($exchange->awaitsWrite()) {
                $write[$id] = $exchange->stream();
            } else {
                $read[$id] = $exchange->stream();
            }
        }
        foreach ($this->watched as $number => [$stream]) {
            $read["watched $number"] = $stream;
        }
        if ($read === [] && $write === []) {
            return;
        }
        $except = null;
        $ready = @stream_select($read, $write, $except, (int) $wait, (int) (fmod($wait, 1) * 1e6));
        foreach ($ready === 0 ? $this->active : array_intersect_key($this->active, $read + $write) as $id => [$transfer, $exchange]) {
            isset($this->active[$id]) && $exchange->hasStarted() && $this->advance($id, $transfer, $exchange, $ready !== 0);
        }
        foreach ($this->watched as $number => [, $listener]) {
            isset($read["watched $number"]) && $listener();
        }
        $this->openWaiting();
    }

    private function advance(int $id, Transfer $transfer, Exchange $exchange, bool $isReady): void
    {
        try {
            $exchange->measureWait();
            if (!$isReady || !$exchange->advance()) {
                return;
            }
            unset($this->active[$id]);
            $response = $exchange->finish();
            $this->recycle($exchange);
            $this->complete($transfer, $response);
        } catch (NetworkException $error) {
            unset($this->active[$id]);
            $this->recycle($exchange);
            $transfer->fail($error);
        }
    }

    private function recycle(Exchange $exchange): void
    {
        $socket = $exchange->release();
        if ($socket !== null) {
            $this->idle[$exchange->origin][] = $socket;
        }
    }

    private function complete(Transfer $transfer, Response $response): void
    {
        $request = $transfer->request;
        self::checkCrossOrigin($request, $response);
        if (!$response->isRedirect()) {
            $transfer->succeed($response);
            return;
        }
        $next = Url::resolve($request->url, $response->headers['location']);
        if (!Url::isHttp($next)) {
            throw new NetworkException('Redirect blocked');
        }
        if (++$transfer->redirects > self::MAX_REDIRECTS) {
            throw new NetworkException('Too many redirects');
        }
        $request->redirectedTo($next, $response->status);
        $this->exchange($transfer);
    }

    private static function loadLocally(string $url): ?Response
    {
        return match (true) {
            Url::isLocalFile($url) => self::readFile($url),
            stripos($url, 'data:') === 0 => self::decodeDataUrl($url),
            default => null,
        };
    }

    private static function readFile(string $url): Response
    {
        $path = rawurldecode(preg_replace('/[?#].*/', '', substr($url, strlen('file://'))));
        $body = @file_get_contents($path);
        if ($body === false) {
            throw new NetworkException('File not found');
        }

        return new Response($url, 200, [], $body);
    }

    private static function decodeDataUrl(string $url): Response
    {
        if (!preg_match('~^data:([^,;]*)([^,]*),(.*)$~si', $url, $match)) {
            throw new NetworkException('Invalid data: URL');
        }
        [, $type, $parameters, $encoded] = $match;
        $data = rawurldecode($encoded);

        return new Response($url, 200, ['content-type' => $type], str_contains($parameters, 'base64') ? (string) base64_decode($data) : $data);
    }

    private static function checkCrossOrigin(Request $request, Response $response): void
    {
        if (!$request->isCrossOrigin()) {
            return;
        }
        $allowed = $response->headers['access-control-allow-origin'] ?? '';
        $allowsCredentials = !$request->sendsCredentials || ($response->headers['access-control-allow-credentials'] ?? '') === 'true';
        if (!$allowsCredentials || ($allowed !== $request->requiredOrigin && ($allowed !== '*' || $request->sendsCredentials))) {
            throw new NetworkException("Blocked by CORS: {$request->url}");
        }
    }
}
