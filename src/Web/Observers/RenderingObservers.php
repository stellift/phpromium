<?php

declare(strict_types=1);

namespace Phpromium\Web\Observers;

use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Web\ScriptHost;

final class RenderingObservers
{
    /** @var array<int,JsRenderingObserver> */
    private array $observers = [];

    public function __construct(private readonly ScriptHost $host) {}

    public function isActive(): bool
    {
        return $this->observers !== [];
    }

    public function observe(JsRenderingObserver $observer, Node $target): void
    {
        $this->observers[spl_object_id($observer)] = $observer;
        $observer->targets[spl_object_id($target)] ??= $target;
        $this->host->frames->schedule();
    }

    public function release(JsRenderingObserver $observer): void
    {
        if ($observer->targets === []) {
            unset($this->observers[spl_object_id($observer)]);
        }
    }

    public function update(): void
    {
        foreach ($this->observers as $observer) {
            foreach ($observer->targets as $id => $target) {
                $observer->kind === JsRenderingObserver::RESIZE ? $this->checkSize($observer, $id, $target) : $this->checkIntersection($observer, $id, $target);
            }
        }
        foreach ($this->observers as $observer) {
            $entries = $observer->takeEntries();
            $entries === [] || $this->notify($observer, $entries);
        }
    }

    /** @param list<JsObject> $entries */
    private function notify(JsRenderingObserver $observer, array $entries): void
    {
        try {
            $observer->callback->call($observer, [$this->host->engine->newArray($entries), $observer]);
        } catch (JsThrow $thrown) {
            $this->host->engine->reportUnhandled($thrown->value);
        }
    }

    private function checkSize(JsRenderingObserver $observer, int $id, Node $target): void
    {
        [, , $width, $height] = $this->host->isConnected($target) ? $this->host->bounds($target) : [0, 0, 0.0, 0.0];
        if (($observer->previous[$id] ?? [0.0, 0.0]) === [$width, $height]) {
            return;
        }
        $observer->previous[$id] = [$width, $height];
        $size = $this->host->engine->newArray([$this->host->engine->newObject(['inlineSize' => Conversions::normalize($width), 'blockSize' => Conversions::normalize($height)])]);
        $observer->entries[] = $this->host->engine->newObject([
            'target' => $this->host->wrappers->wrap($target), 'contentRect' => $this->rectangle([0, 0, $width, $height]),
            'borderBoxSize' => $size, 'contentBoxSize' => $size, 'devicePixelContentBoxSize' => $size,
        ], $this->host->interfaces->prototype('ResizeObserverEntry'));
    }

    private function checkIntersection(JsRenderingObserver $observer, int $id, Node $target): void
    {
        $bounds = $this->host->isConnected($target) ? $this->host->bounds($target) : [0.0, 0.0, 0.0, 0.0];
        $isRendered = $bounds !== [0.0, 0.0, 0.0, 0.0];
        $bounds[1] -= $isRendered ? $this->host->scroll : 0;
        $root = $this->rootBounds($observer);
        $left = max($bounds[0], $root[0]);
        $top = max($bounds[1], $root[1]);
        $width = min($bounds[0] + $bounds[2], $root[0] + $root[2]) - $left;
        $height = min($bounds[1] + $bounds[3], $root[1] + $root[3]) - $top;
        $isIntersecting = $isRendered && $width >= 0 && $height >= 0;
        $area = $bounds[2] * $bounds[3];
        $ratio = $isIntersecting ? ($area > 0 ? min(1.0, $width * $height / $area) : 1.0) : 0.0;
        $step = $isIntersecting ? count(array_filter($observer->thresholds, static fn(float $threshold) => $ratio >= $threshold)) : -1;
        if (($observer->previous[$id] ?? null) === $step) {
            return;
        }
        $observer->previous[$id] = $step;
        $observer->entries[] = $this->host->engine->newObject([
            'target' => $this->host->wrappers->wrap($target), 'isIntersecting' => $isIntersecting && $step > 0, 'intersectionRatio' => Conversions::normalize($ratio),
            'boundingClientRect' => $this->rectangle($bounds), 'intersectionRect' => $this->rectangle($isIntersecting ? [$left, $top, $width, $height] : [0, 0, 0, 0]),
            'rootBounds' => $observer->root === null ? $this->rectangle($root) : JsNull::Null, 'time' => $this->host->now(), 'isVisible' => false,
        ], $this->host->interfaces->prototype('IntersectionObserverEntry'));
    }

    /** @return array{float,float,float,float} */
    private function rootBounds(JsRenderingObserver $observer): array
    {
        [$x, $y, $width, $height] = [0.0, 0.0, Viewport::$width, Viewport::$height];
        if ($observer->root?->isElement()) {
            [$x, $y, $width, $height] = $this->host->bounds($observer->root);
            $y -= $this->host->scroll;
        }
        $margins = preg_split('/\s+/', trim($observer->margin)) ?: ['0px'];
        $resolve = static fn(string $margin, float $size) => str_ends_with($margin, '%') ? (float) $margin * $size / 100 : (float) $margin;
        $top = $resolve($margins[0], $height);
        $right = $resolve($margins[1] ?? $margins[0], $width);
        $bottom = $resolve($margins[2] ?? $margins[0], $height);
        $left = $resolve($margins[3] ?? $margins[1] ?? $margins[0], $width);

        return [$x - $left, $y - $top, $width + $left + $right, $height + $top + $bottom];
    }

    /** @param array<int,int|float> $edges */
    private function rectangle(array $edges): JsObject
    {
        [$x, $y, $width, $height] = $edges;
        $values = ['x' => $x, 'y' => $y, 'width' => $width, 'height' => $height, 'top' => $y, 'left' => $x, 'right' => $x + $width, 'bottom' => $y + $height];

        return $this->host->engine->newObject(array_map(Conversions::normalize(...), $values), $this->host->interfaces->prototype('DOMRect'));
    }
}
