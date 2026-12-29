<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class HttpClient
{
    private const MAX_REDIRECTS = 10;

    public function __construct(private readonly CookieJar $cookies = new CookieJar(), private readonly bool $isCooperative = false) {}

    public function cooperative(): self
    {
        return new self($this->cookies, true);
    }

    public function fetch(Request $request): Response
    {
        for ($redirects = 0; $redirects < self::MAX_REDIRECTS; $redirects++) {
            if (Url::isLocalFile($request->url)) {
                return self::readFile($request->url);
            }
            if (stripos($request->url, 'data:') === 0) {
                return self::decodeDataUrl($request->url);
            }
            $response = (new HttpConnection($request, $this->cookies, $this->isCooperative))->exchange();
            self::checkCrossOrigin($request, $response);
            if (!$response->isRedirect()) {
                return $response;
            }
            $next = Url::resolve($request->url, $response->headers['location']);
            if (!Url::isHttp($next)) {
                throw new NetworkException('Redirect blocked');
            }
            $request->redirectedTo($next, $response->status);
        }
        throw new NetworkException('Too many redirects');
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
        $origin = $request->requiredOrigin;
        if ($origin === null || Url::origin($request->url) === $origin) {
            return;
        }
        $allowed = $response->headers['access-control-allow-origin'] ?? '';
        if ($allowed !== '*' && $allowed !== $origin) {
            throw new NetworkException("Blocked by CORS: {$request->url}");
        }
    }
}
