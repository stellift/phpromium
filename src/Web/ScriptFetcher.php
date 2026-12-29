<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Js\Runtime\JsObject;
use Phpromium\Net\Request;
use Phpromium\Net\Url;
use RuntimeException;

final class ScriptFetcher
{
    private const TIMEOUT = 10;
    private const FORBIDDEN_HEADERS = '/^(?:host|cookie2?|origin|referer|connection|content-length|transfer-encoding|te|trailer|upgrade|via|date|expect|keep-alive|accept-encoding|user-agent|proxy-.*|sec-.*)$/i';
    private const SIMPLE_METHODS = ['GET', 'HEAD', 'POST'];
    private const SIMPLE_HEADERS = ['accept', 'accept-language', 'content-language'];
    private const SIMPLE_CONTENT_TYPES = '~^(?:application/x-www-form-urlencoded|multipart/form-data|text/plain)\b~i';

    public function __construct(private readonly ScriptHost $host) {}

    public function request(mixed $self, array $arguments): JsObject
    {
        [$url, $method, $headers, $body] = $arguments + [null, 'GET', null, ''];
        try {
            $response = $this->host->page->client->fetch($this->createRequest(
                Url::resolve($this->host->page->baseUrl, (string) $url),
                strtoupper((string) $method),
                $headers instanceof JsObject ? array_map(strval(...), $headers->properties) : [],
                (string) $body,
            ));
        } catch (RuntimeException $error) {
            return $this->host->engine->newObject(['error' => $error->getMessage()]);
        }

        return $this->host->engine->newObject([
            'url' => $response->url,
            'status' => $response->status,
            'statusText' => $response->statusText,
            'headers' => $this->host->engine->newObject($response->headers),
            'body' => \Phpromium\Html\Text::toUtf8($response->body),
        ]);
    }

    /** @param array<string,string> $headers */
    private function createRequest(string $url, string $method, array $headers, string $body): Request
    {
        $origin = Url::origin($this->host->page->url);
        if (!Url::isHttp($url) && stripos($url, 'data:') !== 0) {
            throw new RuntimeException("Blocked scheme: $url");
        }
        if (!preg_match('/^[A-Z]+$/', $method)) {
            throw new RuntimeException("Invalid method: $method");
        }
        $headers = array_filter($headers, static fn(string|int $name) => !preg_match(self::FORBIDDEN_HEADERS, (string) $name), ARRAY_FILTER_USE_KEY);
        $isCrossOrigin = Url::origin($url) !== $origin || $origin === 'null';
        if ($isCrossOrigin && !self::isSimple($method, $headers)) {
            throw new RuntimeException("Cross-origin request requires a preflight, which is unsupported: $url");
        }

        return new Request($url, $method, $headers + ($isCrossOrigin ? ['Origin' => $origin] : []), $body, timeout: self::TIMEOUT, requiredOrigin: $origin);
    }

    /** @param array<string,string> $headers */
    private static function isSimple(string $method, array $headers): bool
    {
        foreach ($headers as $name => $value) {
            $isSimpleType = strtolower((string) $name) === 'content-type' && preg_match(self::SIMPLE_CONTENT_TYPES, $value);
            if (!$isSimpleType && !in_array(strtolower((string) $name), self::SIMPLE_HEADERS, true)) {
                return false;
            }
        }

        return in_array($method, self::SIMPLE_METHODS, true);
    }
}
