<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Closure;
use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Graphics\ImageDecoder;
use Phpromium\Layout\ImageSource;
use Phpromium\Layout\LayoutEngine;
use Phpromium\Net\ParallelFetcher;
use Phpromium\Net\Response;
use Phpromium\Paint\BackgroundImages;
use Phpromium\Svg\Document;
use RuntimeException;
use WeakMap;

final class ImageLoader
{
    private const TIMEOUT = 10;
    private const MAX_PARALLEL = 8;
    private const POLL_INTERVAL = 0.02;

    /** @var array<string,array> */
    public array $images = [];
    /** @var ?Closure(Node,bool):void */
    public ?Closure $onSettled = null;
    /** @var array<string,ImageRequest> */
    private array $requests = [];
    /** @var array<string,string> */
    private array $urls = [];
    /** @var array<string,true> */
    private array $backgrounds = [];
    /** @var array<string,float> */
    private array $queue = [];
    /** @var array<string,Response> */
    private array $undecoded = [];
    /** @var WeakMap<Node,string> */
    private WeakMap $watched;
    /** @var WeakMap<Node,string> */
    private WeakMap $notified;
    private readonly ParallelFetcher $fetcher;
    private readonly ImageFitter $fitter;
    private ?LayoutEngine $scannedLayout = null;
    private float $scannedScroll = -1;
    private bool $hasNewImages = false;

    public function __construct(private readonly ResourceLoader $resources, ParallelFetcher $fetcher)
    {
        $this->fetcher = $fetcher;
        $this->fitter = new ImageFitter();
        $this->watched = new WeakMap();
        $this->notified = new WeakMap();
    }

    public function advance(Node $document, LayoutEngine $layout, string $baseUrl, float $scroll): bool
    {
        if ($this->scannedLayout !== $layout || $this->scannedScroll !== $scroll) {
            $this->scan($document, $layout, $scroll);
            $this->scannedLayout = $layout;
            $this->scannedScroll = $scroll;
        }
        $this->startQueued($baseUrl);
        $isIdle = $this->undecoded === [];
        foreach ($this->fetcher->poll($isIdle ? self::POLL_INTERVAL : 0) as $reference => $result) {
            $this->receive((string) $reference, $result);
        }
        $this->decodeNext();
        $this->notify();

        return $this->queue !== [] || $this->undecoded !== [] || $this->fetcher->activeCount() > 0;
    }

    public function takeNewImages(): bool
    {
        $hasNewImages = $this->hasNewImages;
        $this->hasNewImages = false;

        return $hasNewImages;
    }

    public function request(Node $image): void
    {
        $reference = ImageSource::of($image)->reference;
        if ($reference !== '') {
            $this->watched[$image] = $reference;
            $this->enqueue($reference, 0.0);
        }
    }

    public function isSettled(Node $image): bool
    {
        $reference = ImageSource::of($image)->reference;

        return $reference === '' || ($this->requests[$reference] ?? null)?->isSettled() === true;
    }

    /** @return ?array{int,int} */
    public function naturalSize(Node $image): ?array
    {
        $decoded = $this->images[ImageSource::of($image)->reference] ?? null;

        return $decoded === null ? null : [$decoded['naturalWidth'] ?? $decoded['w'], $decoded['naturalHeight'] ?? $decoded['h']];
    }

    public function fit(LayoutEngine $layout): void
    {
        $this->images = $this->fitter->fit($this->images, $layout->items, $this->decodeAgain(...));
    }

    private function decodeAgain(string $reference, int $width, int $height): ?array
    {
        $response = $this->resources->cached($this->urls[$reference] ?? '');

        return $response === null ? null : ImageDecoder::decode($response->body, $width, $height);
    }

    private function scan(Node $document, LayoutEngine $layout, float $scroll): void
    {
        $positions = $this->fitter->measure($layout->items);
        $nodes = $document->descendants();
        foreach ($nodes as $node) {
            if ($node->tag === 'img') {
                $this->scanImage($node, $positions[$node] ?? null, $scroll);
            }
        }
        $rendered = array_filter($nodes, static fn(Node $node) => ($node->style['display'] ?? 'none') !== 'none');
        foreach (BackgroundImages::urls($rendered) as $reference) {
            $this->backgrounds[$reference] = true;
            $this->enqueue($reference, 0.0);
        }
        asort($this->queue);
    }

    private function scanImage(Node $image, ?float $top, float $scroll): void
    {
        $reference = ImageSource::of($image)->reference;
        if ($reference === '') {
            return;
        }
        $this->watched[$image] = $reference;
        $distance = $top === null ? 2 * Viewport::$height : max(0, $scroll - $top, $top - $scroll - Viewport::$height);
        if ($distance <= Viewport::$height || strtolower($image->attribute('loading') ?? '') !== 'lazy') {
            $this->enqueue($reference, $distance);
        }
    }

    private function enqueue(string $reference, float $distance): void
    {
        $this->requests[$reference] ??= ImageRequest::Queued;
        if ($this->requests[$reference] === ImageRequest::Queued) {
            $this->queue[$reference] = $distance;
        }
    }

    private function startQueued(string $baseUrl): void
    {
        foreach ($this->queue as $reference => $_) {
            if ($this->fetcher->activeCount() >= self::MAX_PARALLEL) {
                return;
            }
            $reference = (string) $reference;
            unset($this->queue[$reference]);
            $this->requests[$reference] = ImageRequest::Active;
            try {
                $request = $this->resources->request($baseUrl, $reference, self::TIMEOUT);
                $this->urls[$reference] = $request->url;
                $cached = $this->resources->cached($request->url);
                if ($cached === null) {
                    $this->fetcher->start($reference, $request);
                } else {
                    $this->undecoded[$reference] = $cached;
                }
            } catch (RuntimeException) {
                $this->requests[$reference] = ImageRequest::Failed;
            }
        }
    }

    private function receive(string $reference, Response|RuntimeException $result): void
    {
        try {
            $this->undecoded[$reference] = $result instanceof Response ? $this->resources->accept($this->urls[$reference], $result) : throw $result;
        } catch (RuntimeException) {
            $this->requests[$reference] = ImageRequest::Failed;
        }
    }

    private function decodeNext(): void
    {
        $reference = array_key_first($this->undecoded);
        if ($reference === null) {
            return;
        }
        $body = $this->undecoded[$reference]->body;
        unset($this->undecoded[$reference]);
        try {
            $this->images[$reference] = $this->decode((string) $reference, $body);
            $this->requests[$reference] = ImageRequest::Loaded;
            $this->hasNewImages = true;
        } catch (RuntimeException) {
            $this->requests[$reference] = ImageRequest::Failed;
        }
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth?:int,naturalHeight?:int,svg?:Node} */
    private function decode(string $reference, string $body): array
    {
        [$width, $height] = isset($this->backgrounds[$reference]) ? [0, 0] : $this->fitter->targetSize($reference);
        if (!Document::matches($body)) {
            return ImageDecoder::decode($body, $width, $height);
        }
        $document = Document::parse($body);
        [$naturalWidth, $naturalHeight] = array_map(static fn(float $length) => (int) round($length), $document->naturalSize());

        return ['svg' => $document->root, 'w' => $naturalWidth, 'h' => $naturalHeight, 'rows' => [], 'alpha' => true];
    }

    private function notify(): void
    {
        if ($this->onSettled === null) {
            return;
        }
        foreach ($this->watched as $node => $reference) {
            $request = $this->requests[$reference] ?? null;
            if ($request?->isSettled() && ($this->notified[$node] ?? null) !== $reference) {
                $this->notified[$node] = $reference;
                ($this->onSettled)($node, $request === ImageRequest::Loaded);
            }
        }
    }
}
