<?php

declare(strict_types=1);

namespace Phpromium\Net;

use Closure;

final class NetworkService
{
    private const LONGEST_INLINE_BODY = 65_536;
    private const FLUSH_INTERVAL = 0.002;
    private const BUSY_POLL_INTERVAL = 0.25;
    private const IDLE_POLL_INTERVAL = 3600;

    private readonly HttpClient $client;
    /** @var array<string,Cookie> */
    private array $sentCookies = [];

    /** @param Closure(Request, Response): ?string $prepare */
    public function __construct(private readonly MessageChannel $channel, private readonly string $directory, private readonly Closure $prepare)
    {
        $this->client = new HttpClient(isService: true);
    }

    public function run(): void
    {
        stream_set_blocking($this->channel->stream, false);
        $this->client->watch($this->channel->stream, $this->receiveRequests(...));
        while (!$this->channel->isClosed()) {
            $this->client->poll(match (true) {
                !$this->channel->flush() => self::FLUSH_INTERVAL,
                $this->client->isExchanging() => self::BUSY_POLL_INTERVAL,
                default => self::IDLE_POLL_INTERVAL,
            });
        }
    }

    private function receiveRequests(): void
    {
        foreach ($this->channel->receive() as [$id, $request, $cookies]) {
            $this->client->cookies->replaceWith($cookies);
            $this->sentCookies = $cookies->all();
            $this->client->start($request)->whenDone(fn(Transfer $transfer) => $this->answer($id, $transfer));
        }
    }

    private function answer(int $id, Transfer $transfer): void
    {
        $response = $transfer->response;
        $preparation = $response !== null && $transfer->hasSucceeded() ? ($this->prepare)($transfer->request, $response) : null;
        $cookies = $this->client->cookies->changesSince($this->sentCookies);
        $this->sentCookies = $this->client->cookies->all();
        $isInline = $response === null || strlen($response->body) <= self::LONGEST_INLINE_BODY || !$this->store($id, $response->body);
        $head = $response === null ? null : [$response->url, $response->status, $response->headers, $isInline ? $response->body : null, $response->statusText];
        $this->channel->queue([$id, $transfer->request->url, $head, $transfer->error?->getMessage(), $preparation, $cookies]);
    }

    private function store(int $id, string $body): bool
    {
        return @file_put_contents(NetworkProcess::bodyFile($this->directory, $id), $body) === strlen($body);
    }
}
