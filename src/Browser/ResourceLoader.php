<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Net\HttpClient;
use Phpromium\Net\NetworkException;
use Phpromium\Net\Request;
use Phpromium\Net\Response;
use Phpromium\Net\Transfer;
use Phpromium\Net\Url;
use Phpromium\Web\Scripts\ScriptCompilation;

final class ResourceLoader
{
    private const TIMEOUT = 20;

    /** @var array<string,Transfer> */
    private array $transfers = [];

    public function __construct(private readonly HttpClient $client, private readonly string $pageUrl) {}

    public function start(string $baseUrl, string $reference, float $timeout = self::TIMEOUT, ?string $scriptKind = null): Transfer
    {
        $url = Url::withoutFragment(Url::resolve($baseUrl, $reference));

        return $this->transfers[$url] ??= Url::isLocalFile($url) && !Url::isLocalFile($this->pageUrl)
            ? self::reject($url)
            : $this->client->start(new Request($url, timeout: $timeout, referrer: $this->pageUrl, scriptKind: $scriptKind));
    }

    private static function reject(string $url): Transfer
    {
        $transfer = new Transfer(new Request($url));
        $transfer->fail(new NetworkException('Access to local file blocked'));

        return $transfer;
    }

    public function isPending(string $url): bool
    {
        return !$this->start($url, $url)->isDone();
    }

    public function load(string $baseUrl, string $reference, float $timeout): Response
    {
        $response = $this->client->wait($this->start($baseUrl, $reference, $timeout));
        if ($response->status >= 400) {
            throw new NetworkException("HTTP {$response->status} at {$response->url}");
        }

        return $response;
    }

    public function poll(float $timeout): void
    {
        $this->client->poll($timeout);
    }

    public function prefetch(string $baseUrl, string $markup): void
    {
        preg_match_all('~<(?:script\b[^>]*?\ssrc|link\b(?=[^>]*?\srel\s*=\s*["\']?(?:stylesheet|preload|modulepreload)\b)[^>]*?\shref)\s*=\s*(?:"([^"]+)"|\'([^\']+)\'|([^\s>"\']+))[^>]*~i', $markup, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $match) {
            $kind = self::scriptKind($match[0]);
            $transfer = $this->start($baseUrl, html_entity_decode($match[1] ?? $match[2] ?? $match[3]), scriptKind: $kind);
            $kind === null || $transfer->whenDone(static fn(Transfer $transfer) => ScriptCompilation::start($transfer, $kind));
        }
    }

    private static function scriptKind(string $tag): ?string
    {
        $isScript = stripos($tag, '<script') === 0;

        return match (true) {
            preg_match($isScript ? '~\stype\s*=\s*["\']?module\b~i' : '~\srel\s*=\s*["\']?modulepreload\b~i', $tag) === 1 => ScriptCompilation::MODULE,
            $isScript, preg_match('~\sas\s*=\s*["\']?script\b~i', $tag) === 1 => ScriptCompilation::SCRIPT,
            default => null,
        };
    }
}
