<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Net\HttpClient;
use Phpromium\Net\NetworkException;
use Phpromium\Net\Request;
use Phpromium\Net\Response;
use Phpromium\Net\Url;

final class ResourceLoader
{
    /** @var array<string,Response> */
    private array $cache = [];

    public function __construct(private readonly HttpClient $client, private readonly string $pageUrl) {}

    public function load(string $baseUrl, string $reference, float $timeout): Response
    {
        $request = $this->request($baseUrl, $reference, $timeout);

        return $this->accept($request->url, $this->cache[$request->url] ?? $this->client->fetch($request));
    }

    public function request(string $baseUrl, string $reference, float $timeout): Request
    {
        $url = Url::resolve($baseUrl, $reference);
        if (Url::isLocalFile($url) && !Url::isLocalFile($this->pageUrl)) {
            throw new NetworkException('Access to local file blocked');
        }

        return new Request($url, timeout: $timeout);
    }

    public function cached(string $url): ?Response
    {
        return $this->cache[$url] ?? null;
    }

    public function accept(string $url, Response $response): Response
    {
        $this->cache[$url] = $response;
        if ($response->status >= 400) {
            throw new NetworkException("HTTP {$response->status} at $url");
        }

        return $response;
    }
}
