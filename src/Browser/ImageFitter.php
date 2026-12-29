<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Graphics\ImageResampler;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\ImageItem;
use Phpromium\Layout\ImageSource;
use WeakMap;

final class ImageFitter
{
    private const MAX_ENLARGED_PIXELS = 400_000;

    /** @var array<string,array{int,int}> */
    private array $targets = [];

    /**
     * @param list<DisplayItem> $items
     * @return WeakMap<Node,float>
     */
    public function measure(array $items): WeakMap
    {
        $positions = new WeakMap();
        $this->targets = [];
        foreach ($items as $item) {
            $node = $item->node;
            if ($node->tag !== 'img') {
                continue;
            }
            $positions[$node] = $item->y;
            if ($item->width <= 0 || $item->height <= 0) {
                continue;
            }
            $reference = ImageSource::of($node)->reference;
            $width = BoxMetrics::length($node, 'width', $item->width) === null ? 0 : (int) ceil($item->width);
            $height = BoxMetrics::length($node, 'height', $item->height) === null ? 0 : (int) ceil($item->height);
            [$widest, $highest] = $this->targets[$reference] ?? [0, 0];
            $this->targets[$reference] = [max($widest, $width), max($highest, $height)];
        }

        return $positions;
    }

    /** @return array{int,int} */
    public function targetSize(string $reference): array
    {
        return $this->targets[$reference] ?? [0, 0];
    }

    /**
     * @param array<string,array> $images
     * @param list<DisplayItem> $items
     * @param Closure(string,int,int):?array $decodeAgain
     * @return array<string,array>
     */
    public function fit(array $images, array $items, Closure $decodeAgain): array
    {
        $sizes = [];
        foreach ($items as $item) {
            if ($item instanceof ImageItem && $item->width >= 1 && $item->height >= 1) {
                [$width, $height] = $sizes[$item->source] ?? [0, 0];
                $sizes[$item->source] = [max($width, (int) round($item->width)), max($height, (int) round($item->height))];
            }
        }
        foreach ($sizes as $reference => [$width, $height]) {
            $image = $images[$reference];
            if (($image['w'] === $width && $image['h'] === $height) || self::isTooLargeToEnlarge($image, $width, $height)) {
                continue;
            }
            if ($width > $image['w'] && $image['w'] < ($image['naturalWidth'] ?? $image['w'])) {
                $image = $decodeAgain((string) $reference, $width, $height) ?? $image;
            }
            $images[$reference] = ImageResampler::resize($image, $width, $height);
        }

        return $images;
    }

    /** @param array{w:int,h:int} $image */
    private static function isTooLargeToEnlarge(array $image, int $width, int $height): bool
    {
        return $width * $height > self::MAX_ENLARGED_PIXELS && $width > $image['w'];
    }
}
