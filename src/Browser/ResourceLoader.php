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
        $url = Url::resolve($baseUrl, $reference);
        if (Url::isLocalFile($url) && !Url::isLocalFile($this->pageUrl)) {
            throw new NetworkException('Access to local file blocked');
        }
        $response = $this->cache[$url] ??= $this->client->fetch(new Request($url, timeout: $timeout));
        if ($response->status >= 400) {
            throw new NetworkException("HTTP {$response->status} at $url");
        }

        return $response;
    }
}
