<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Dom\Node;
use Phpromium\Layout\ImageSource;
use Phpromium\Net\Transfer;
use Phpromium\Web\ScriptHost;
use WeakMap;

final class ResourceElements
{
    private const FETCHED_RELATIONS = ['stylesheet', 'preload', 'modulepreload'];

    public int $pending = 0;
    /** @var WeakMap<Node,Transfer> */
    private WeakMap $transfers;
    /** @var WeakMap<Node,true> */
    private WeakMap $deferred;
    /** @var WeakMap<Node,Transfer> */
    private WeakMap $finished;

    public function __construct(private readonly ScriptHost $host)
    {
        $this->transfers = new WeakMap();
        $this->deferred = new WeakMap();
        $this->finished = new WeakMap();
        $host->page->imageLoader->onSettled = $this->settleDeferred(...);
    }

    public function start(Node $node): void
    {
        match ($node->tag) {
            'img' => $this->startImage($node),
            'source' => $this->restartPicture($node),
            'link' => $this->startLink($node),
            'iframe' => $this->host->scheduleEvent($node, 'load'),
            default => null,
        };
    }

    public function attributeChanged(Node $node, string $name): void
    {
        if (($node->tag === 'img' && in_array($name, ['src', 'srcset', 'loading'], true)) || ($node->tag === 'source' && $name === 'srcset')) {
            $this->start($node);
        } elseif ($node->tag === 'script' && $name === 'src') {
            $this->host->scripts->scheduleInserted($node);
        } elseif ($this->host->isConnected($node) && (($node->tag === 'iframe' && $name === 'src') || ($node->tag === 'link' && in_array($name, ['href', 'rel'], true)))) {
            $this->start($node);
        }
    }

    private function startImage(Node $image): void
    {
        $reference = ImageSource::of($image)->reference;
        if ($reference !== '' && strtolower($image->attribute('loading') ?? '') === 'lazy') {
            unset($this->transfers[$image]);
            $this->deferred[$image] = true;
            return;
        }
        unset($this->deferred[$image]);
        $this->fetch($image, $reference, false);
    }

    private function restartPicture(Node $source): void
    {
        $image = $source->parent?->tag === 'picture' ? array_find($source->parent->children, static fn(Node $child) => $child->tag === 'img') : null;
        $image === null || $this->startImage($image);
    }

    private function settleDeferred(Node $image): void
    {
        if (isset($this->deferred[$image])) {
            unset($this->deferred[$image]);
            $this->fetch($image, ImageSource::of($image)->reference, false);
        }
    }

    private function startLink(Node $link): void
    {
        $relations = preg_split('/\s+/', strtolower($link->attribute('rel') ?? ''));
        if (array_intersect($relations, self::FETCHED_RELATIONS) !== []) {
            $this->fetch($link, $link->attribute('href'), in_array('stylesheet', $relations, true));
        }
    }

    private function fetch(Node $node, ?string $reference, bool $affectsLayout): void
    {
        if ($reference === null || $reference === '') {
            unset($this->transfers[$node]);
            return;
        }
        $kind = $node->tag === 'link' ? self::scriptKind($node) : null;
        $transfer = $this->host->fetchResource($reference, $node->tag, $kind);
        $kind === null || $transfer->whenDone(static fn(Transfer $transfer) => ScriptCompilation::start($transfer, $kind));
        $this->transfers[$node] = $transfer;
        $this->pending++;
        $transfer->whenDone(fn() => $this->host->tasks->schedule(fn() => $this->finish($node, $transfer, $affectsLayout), 0));
    }

    private static function scriptKind(Node $link): ?string
    {
        return match (true) {
            preg_match('~\bmodulepreload\b~i', $link->attribute('rel') ?? '') === 1 => ScriptCompilation::MODULE,
            strtolower($link->attribute('as') ?? '') === 'script' => ScriptCompilation::SCRIPT,
            default => null,
        };
    }

    private function finish(Node $node, Transfer $transfer, bool $affectsLayout): void
    {
        $this->pending--;
        if (($this->transfers[$node] ?? null) !== $transfer) {
            return;
        }
        $this->finished[$node] = $transfer;
        if ($affectsLayout && $this->host->isConnected($node)) {
            $this->host->markChanged();
        }
        $isLoaded = $transfer->hasSucceeded() && ($node->tag !== 'img' || $this->imageSize($node) !== null);
        $this->host->fire($node, $isLoaded ? 'load' : 'error');
    }

    public function isComplete(Node $image): bool
    {
        return !isset($this->deferred[$image]) && (!isset($this->transfers[$image]) || ($this->finished[$image] ?? null) === $this->transfers[$image]);
    }

    /** @return ?array{int,int} */
    public function imageSize(Node $image): ?array
    {
        $transfer = $this->transfers[$image] ?? null;
        if ($transfer === null || !$transfer->hasSucceeded()) {
            return null;
        }
        if (str_contains($transfer->response->type(), 'svg')) {
            return [0, 0];
        }
        $size = @getimagesizefromstring($transfer->response->body);

        return $size === false ? null : [$size[0], $size[1]];
    }

    public function currentSource(Node $image): string
    {
        return isset($this->transfers[$image]) ? $this->transfers[$image]->request->url : '';
    }
}
