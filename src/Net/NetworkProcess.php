<?php

declare(strict_types=1);

namespace Phpromium\Net;

use Closure;

final class NetworkProcess
{
    private static ?self $shared = null;

    private int $lastId = 0;
    /** @var array<int,array{Transfer,HttpClient}> */
    private array $pending = [];

    private function __construct(private readonly MessageChannel $channel, private readonly string $directory) {}

    /** @param Closure(Request, Response): ?string $prepare runs in the process when a response has arrived */
    public static function start(string $directory, Closure $prepare): void
    {
        $pair = self::$shared === null ? stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0) : false;
        $process = $pair === false ? -1 : @pcntl_fork();
        if ($process === 0) {
            fclose($pair[0]);
            pcntl_signal(SIGINT, SIG_IGN);
            pcntl_signal(SIGTERM, SIG_IGN);
            (new NetworkService(new MessageChannel($pair[1]), $directory, $prepare))->run();
            exit(0);
        }
        if ($process > 0) {
            fclose($pair[1]);
            self::$shared = new self(new MessageChannel($pair[0]), $directory);
        }
    }

    public static function shared(): ?self
    {
        return self::$shared;
    }

    public static function bodyFile(string $directory, int $id): string
    {
        return "$directory/$id.body";
    }

    public function fetch(Transfer $transfer, HttpClient $client): bool
    {
        if (!$this->channel->send([++$this->lastId, $transfer->request, $client->cookies])) {
            $this->stop();
            return false;
        }
        $this->pending[$this->lastId] = [$transfer, $client];
        $client->watch($this->channel->stream, $this->receiveResponses(...));

        return true;
    }

    public function forget(Transfer $transfer): void
    {
        foreach ($this->pending as $id => [$other]) {
            $other === $transfer && $this->release($id);
        }
    }

    private function release(int $id): void
    {
        $client = $this->pending[$id][1];
        unset($this->pending[$id]);
        if (!in_array($client, array_column($this->pending, 1), true)) {
            $client->unwatch($this->channel->stream);
        }
    }

    private function receiveResponses(): void
    {
        foreach ($this->channel->receive() as [$id, $url, $head, $error, $preparation, $cookies]) {
            $response = $head === null ? null : $this->toResponse($id, ...$head);
            if (!isset($this->pending[$id])) {
                continue;
            }
            [$transfer, $client] = $this->pending[$id];
            $this->release($id);
            $client->cookies->apply(...$cookies);
            $transfer->request->url = $url;
            $transfer->preparation = $preparation;
            $response === null ? $transfer->fail(new NetworkException((string) $error)) : $transfer->succeed($response);
        }
        $this->channel->isClosed() && $this->stop();
    }

    /** @param array<string,string> $headers */
    private function toResponse(int $id, string $url, int $status, array $headers, ?string $body, string $statusText): Response
    {
        if ($body === null) {
            $path = self::bodyFile($this->directory, $id);
            $body = (string) @file_get_contents($path);
            @unlink($path);
        }

        return new Response($url, $status, $headers, $body, $statusText);
    }

    private function stop(): void
    {
        self::$shared = null;
        foreach ($this->pending as $id => [$transfer, $client]) {
            $this->release($id);
            $client->restart($transfer);
        }
        $this->channel->close();
    }
}
