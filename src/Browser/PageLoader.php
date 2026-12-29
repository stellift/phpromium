<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Html\Text;
use Phpromium\Net\HttpClient;
use Phpromium\Net\Request;
use Phpromium\Net\Response;
use Phpromium\Net\Url;
use Phpromium\Shell\InternalPages;
use Phpromium\Shell\Typeface;
use RuntimeException;

final class PageLoader
{
    public const HOME_URL = 'about:phpromium';

    public function __construct(private readonly HttpClient $client, private readonly bool $isScripting, private readonly InternalPages $internalPages) {}

    public function load(Request $request, int $width, string $referrer = ''): Page
    {
        $startTime = microtime(true);
        $requested = $request->url;
        $request->referrer ??= $referrer;
        try {
            [$url, $markup, $isInternal] = $this->fetchMarkup($request);
        } catch (RuntimeException $error) {
            $url = $requested;
            $markup = $this->internalPages->error($error->getMessage(), $url);
            $isInternal = true;
        }
        $fragment = Url::fragment($requested);
        if ($fragment !== '' && !str_contains($url, '#')) {
            $url .= "#$fragment";
        }

        $page = new Page($this->client, $url, $markup, $width, $this->isScripting, $referrer, $startTime, microtime(true));
        $page->isInternal = $isInternal;
        if ($isInternal) {
            $this->internalPages->provideImages($page);
            Typeface::lendToPage();
            $this->isScripting || $page->relayout();
        }

        return $page;
    }

    /** @return array{string,string,bool} */
    private function fetchMarkup(Request $request): array
    {
        $internal = $this->internalPages->find(Url::withoutFragment($request->url));
        if ($internal !== null) {
            return [$request->url, $internal, true];
        }
        $response = $this->client->fetch($request);

        return [$response->url, self::toMarkup($response), false];
    }

    private static function toMarkup(Response $response): string
    {
        if (str_starts_with($response->type(), 'image/')) {
            return '<body><img src="' . htmlspecialchars($response->url) . '">';
        }
        $body = Text::toUtf8($response->body);
        $isMarkup = $response->type() === '' || preg_match('/html|xml/i', $response->type());

        return $isMarkup ? $body : '<body><pre>' . htmlspecialchars($body) . '</pre>';
    }
}
