<?php

declare(strict_types=1);

namespace Phpromium\Web\Network;

use Closure;
use Phpromium\Net\Request;
use Phpromium\Net\Response;
use Phpromium\Net\Transfer;
use Phpromium\Net\Url;
use Phpromium\Web\ScriptHost;

final class ScriptFetcher
{
    private const TIMEOUT = 30;

    public readonly ObjectUrls $objects;
    /** @var array<string,true> */
    private array $approvedPreflights = [];

    public function __construct(private readonly ScriptHost $host)
    {
        $this->objects = new ObjectUrls();
    }

    /**
     * @param Closure(?string, ?Response): void $finish
     * @return Closure(): void cancels the request
     */
    public function start(FetchSettings $settings, Closure $finish): Closure
    {
        $isCancelled = false;
        $active = null;
        $local = $this->objects->find($settings->url);
        $error = $local === null ? $this->rejection($settings) : null;
        if ($local !== null || $error !== null) {
            $this->host->tasks->schedule(static function () use (&$isCancelled, $finish, $error, $local): void {
                $isCancelled || $finish($error, $local);
            }, 0);
        } else {
            $this->send($settings, $finish, $active, $isCancelled);
        }

        return function () use (&$isCancelled, &$active): void {
            $isCancelled = true;
            $active === null || $this->host->page->client->cancel($active);
        };
    }

    private function send(FetchSettings $settings, Closure $finish, ?Transfer &$active, bool &$isCancelled): void
    {
        $start = $this->host->now();
        $perform = function () use ($settings, $finish, $start, &$active, &$isCancelled): void {
            $active = $this->host->page->client->start($this->toRequest($settings));
            $active->whenDone(fn(Transfer $transfer) => $this->host->tasks->schedule(function () use ($settings, $transfer, $finish, $start, &$isCancelled): void {
                if (!$isCancelled) {
                    $this->host->timings->addResource($settings->url, $settings->initiator, $start, strlen($transfer->response->body ?? ''), $transfer->response->status ?? 0);
                    $finish($transfer->error?->getMessage(), $transfer->response);
                }
            }, 0));
        };
        if (!$this->needsPreflight($settings)) {
            $perform();
            return;
        }
        $active = $this->host->page->client->start($this->preflight($settings));
        $active->whenDone(function (Transfer $transfer) use ($settings, $perform, $finish, &$isCancelled): void {
            $error = $transfer->error?->getMessage() ?? self::preflightError($settings, $transfer->response);
            if ($error === null) {
                $this->approvedPreflights[self::preflightKey($settings)] = true;
                $isCancelled || $perform();
            } else {
                $this->host->tasks->schedule(static function () use (&$isCancelled, $finish, $error): void {
                    $isCancelled || $finish($error, null);
                }, 0);
            }
        });
    }

    /** @return array{?string,?Response} */
    public function fetchSynchronously(FetchSettings $settings): array
    {
        $local = $this->objects->find($settings->url);
        $error = $local === null ? $this->rejection($settings) : null;
        if ($local !== null || $error !== null) {
            return [$error, $local];
        }
        $client = $this->host->page->client;
        if ($this->needsPreflight($settings)) {
            $transfer = $client->start($this->preflight($settings));
            $client->finish($transfer);
            $error = $transfer->error?->getMessage() ?? self::preflightError($settings, $transfer->response);
            if ($error !== null) {
                return [$error, null];
            }
        }
        $transfer = $client->start($this->toRequest($settings));
        $client->finish($transfer);

        return [$transfer->error?->getMessage(), $transfer->response];
    }

    private function rejection(FetchSettings $settings): ?string
    {
        return match (true) {
            !Url::isHttp($settings->url) && stripos($settings->url, 'data:') !== 0 => "Blocked scheme: {$settings->url}",
            preg_match('/^[A-Za-z]+$/', $settings->method) !== 1 => "Invalid method: {$settings->method}",
            $settings->mode === 'same-origin' && $this->isCrossOrigin($settings) => "Blocked by same-origin mode: {$settings->url}",
            default => null,
        };
    }

    public function isCrossOrigin(FetchSettings $settings): bool
    {
        $origin = Url::origin($this->host->page->url);

        return Url::isHttp($settings->url) && (Url::origin($settings->url) !== $origin || $origin === 'null');
    }

    private function toRequest(FetchSettings $settings): Request
    {
        $origin = Url::origin($this->host->page->url);
        $isCrossOrigin = $this->isCrossOrigin($settings);
        $sendsOrigin = $isCrossOrigin ? $settings->mode !== 'no-cors' : !in_array($settings->method, ['GET', 'HEAD'], true);

        return new Request(
            $settings->url,
            $settings->method,
            $settings->headers + ($sendsOrigin ? ['Origin' => $origin] : []),
            $settings->body,
            timeout: self::TIMEOUT,
            requiredOrigin: $settings->mode === 'no-cors' ? null : $origin,
            sendsCredentials: $settings->credentials === 'include' || ($settings->credentials === 'same-origin' && !$isCrossOrigin),
            referrer: $this->host->page->url,
        );
    }

    private static function preflightKey(FetchSettings $settings): string
    {
        return "{$settings->method} {$settings->url} " . implode(',', $settings->unsafeHeaders());
    }

    private function needsPreflight(FetchSettings $settings): bool
    {
        return $settings->mode !== 'no-cors' && $this->isCrossOrigin($settings) && $settings->needsPreflight() && !isset($this->approvedPreflights[self::preflightKey($settings)]);
    }

    private function preflight(FetchSettings $settings): Request
    {
        $origin = Url::origin($this->host->page->url);
        $names = implode(',', $settings->unsafeHeaders());
        $headers = ['Origin' => $origin, 'Access-Control-Request-Method' => $settings->method] + ($names === '' ? [] : ['Access-Control-Request-Headers' => $names]);

        return new Request($settings->url, 'OPTIONS', $headers, timeout: self::TIMEOUT, requiredOrigin: $origin, sendsCredentials: false, referrer: $this->host->page->url);
    }

    private static function preflightError(FetchSettings $settings, Response $response): ?string
    {
        $list = static fn(string $name) => array_map(trim(...), explode(',', strtolower($response->headers[$name] ?? '')));
        $methods = $list('access-control-allow-methods');
        $names = $list('access-control-allow-headers');
        $allowsWildcard = $settings->credentials !== 'include';
        $allowsMethod = in_array($settings->method, ['GET', 'HEAD', 'POST'], true) || in_array(strtolower($settings->method), $methods, true) || ($allowsWildcard && in_array('*', $methods, true));
        $missing = $allowsWildcard && in_array('*', $names, true) ? array_intersect(['authorization'], array_diff($settings->unsafeHeaders(), $names)) : array_diff($settings->unsafeHeaders(), $names);
        $isAccepted = $response->status >= 200 && $response->status < 300 && $allowsMethod && $missing === [];

        return $isAccepted ? null : "Blocked by CORS preflight: {$settings->url}";
    }
}
