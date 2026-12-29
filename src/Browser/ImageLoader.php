<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Closure;
use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Graphics\ImageDecoder;
use Phpromium\Layout\ImageSource;
use Phpromium\Layout\LayoutEngine;
use Phpromium\Net\Transfer;
use Phpromium\Paint\BackgroundImages;
use Phpromium\Svg\Document;
use RuntimeException;
use WeakMap;

final class ImageLoader
{
    private const TIMEOUT = 10;
    private const MAX_PARALLEL = 8;
    private const MAX_ALTERNATIVES = 3;

    /** @var array<string,array> */
    public array $images = [];
    /** @var ?Closure(Node,bool):void */
    public ?Closure $onSettled = null;
    /** @var array<string,ImageRequest> */
    private array $requests = [];
    /** @var array<string,Transfer> */
    private array $transfers = [];
    /** @var array<string,true> */
    private array $active = [];
    /** @var array<string,true> */
    private array $backgrounds = [];
    /** @var array<string,float> */
    private array $queue = [];
    /** @var array<string,true> */
    private array $undecoded = [];
    /** @var array<string,list<string>> */
    private array $alternatives = [];
    /** @var array<string,array{int,int}> */
    private array $declaredSizes = [];
    /** @var WeakMap<Node,string> */
    private WeakMap $watched;
    /** @var WeakMap<Node,string> */
    private WeakMap $notified;
    private readonly ImageFitter $fitter;
    private ?LayoutEngine $scannedLayout = null;
    private float $scannedScroll = -1;
    private bool $hasNewImages = false;

    public function __construct(private readonly ResourceLoader $resources)
    {
        $this->fitter = new ImageFitter();
        $this->watched = new WeakMap();
        $this->notified = new WeakMap();
    }

    public function advance(Node $document, LayoutEngine $layout, string $baseUrl, float $scroll, float $wait = 0.02): bool
    {
        if ($this->scannedLayout !== $layout || $this->scannedScroll !== $scroll) {
            $this->scan($document, $layout, $scroll);
            $this->scannedLayout = $layout;
            $this->scannedScroll = $scroll;
        }
        $this->startQueued($baseUrl);
        if ($this->active !== []) {
            $this->resources->poll($this->undecoded === [] ? $wait : 0);
        }
        $this->collectFinished();
        $this->decodeNext($baseUrl);
        $this->notify();

        return $this->queue !== [] || $this->undecoded !== [] || $this->active !== [];
    }

    /** @param array{w:int,h:int,rows:list<string>,alpha:bool} $image */
    public function provide(string $reference, array $image): void
    {
        $this->images[$reference] = $image;
        $this->requests[$reference] = ImageRequest::Loaded;
    }

    public function hasArrived(): bool
    {
        return $this->undecoded !== [];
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
        $response = ($this->transfers[$reference] ?? null)?->response;

        return $response === null ? null : $this->declareSize($reference, ImageDecoder::decode($response->body, $width, $height));
    }

    private function scan(Node $document, LayoutEngine $layout, float $scroll): void
    {
        $positions = $this->fitter->measure($layout->items);
        $nodes = $document->composedDescendants();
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
            if (count($this->active) >= self::MAX_PARALLEL) {
                return;
            }
            $reference = (string) $reference;
            unset($this->queue[$reference]);
            $this->requests[$reference] = ImageRequest::Active;
            $this->active[$reference] = true;
            $this->transfers[$reference] = $this->resources->start($baseUrl, $reference, self::TIMEOUT);
        }
    }

    private function collectFinished(): void
    {
        foreach ($this->active as $reference => $_) {
            $transfer = $this->transfers[$reference];
            if (!$transfer->isDone()) {
                continue;
            }
            unset($this->active[$reference]);
            if ($transfer->hasSucceeded()) {
                $this->undecoded[$reference] = true;
            } else {
                $this->requests[$reference] = ImageRequest::Failed;
            }
        }
    }

    private function decodeNext(string $baseUrl): void
    {
        $reference = array_key_first($this->undecoded);
        if ($reference === null) {
            return;
        }
        unset($this->undecoded[$reference]);
        try {
            $this->images[$reference] = $this->declareSize((string) $reference, $this->decode((string) $reference, $this->transfers[$reference]->result()->body));
            $this->requests[$reference] = ImageRequest::Loaded;
            $this->hasNewImages = true;
        } catch (RuntimeException) {
            $this->startAlternative($baseUrl, (string) $reference);
        }
    }

    private function startAlternative(string $baseUrl, string $reference): void
    {
        $this->alternatives[$reference] ??= array_slice($this->alternativesTo($reference), 0, self::MAX_ALTERNATIVES);
        $alternative = array_shift($this->alternatives[$reference]);
        if ($alternative === null) {
            $this->requests[$reference] = ImageRequest::Failed;
            return;
        }
        $size = UndecodableImage::size($this->transfers[$reference]->result()->body);
        if ($size !== null) {
            $this->declaredSizes[$reference] ??= $size;
        }
        $this->active[$reference] = true;
        $this->transfers[$reference] = $this->resources->start($baseUrl, $alternative, self::TIMEOUT);
    }

    /** @return list<string> */
    private function alternativesTo(string $reference): array
    {
        foreach ($this->watched as $image => $watched) {
            if ($watched === $reference) {
                return ImageSource::alternatives($image);
            }
        }

        return [];
    }

    /**
     * @param array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth?:int,naturalHeight?:int,svg?:Node} $image
     * @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth?:int,naturalHeight?:int,svg?:Node}
     */
    private function declareSize(string $reference, array $image): array
    {
        [$width, $height] = $this->declaredSizes[$reference] ?? [null, null];

        return $width === null ? $image : ['naturalWidth' => $width, 'naturalHeight' => $height] + $image;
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
